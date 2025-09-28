<?php

declare(strict_types=1);
namespace Pixelee\SagaLite\Core;

use Pixelee\SagaLite\Execution\LocalExecutor;
use Pixelee\SagaLite\Persistence\SagaJournal;
use Pixelee\SagaLite\Persistence\SagaStateStore;
use Random\RandomException;

final readonly class SagaManager
{
    public function __construct(
        private SagaStateStore $store,
        private SagaJournal $journal,
        private LocalExecutor $exec,
        private Clock $clock = new SystemClock(),
    ) {
    }

    /**
     * @throws RandomException
     */
    public function start(SagaDefinition $def, Context $ctx): string
    {
        $id = Id::new();
        $now = $this->clock->now();
        $checkpoint = $this->checkpoint($ctx);
        $this->store->create($id, $def->name, $checkpoint);
        $this->journal->append($id, 'STATUS', null, 0, [
            'old' => null,
            'new' => SagaStatus::PENDING->value,
            'ts' => $now->format(\DateTimeInterface::ATOM),
        ]);

        return $id;
    }

    /**
     * Exécute N sagas dues.
     */
    public function runDue(int $limit = 100, ?\Closure $definitionLoader = null): int
    {
        $n = 0;
        $now = $this->clock->now();
        foreach ($this->store->findDue($now, $limit) as $id) {
            $this->resume($id, $definitionLoader);
            $n++;
        }

        return $n;
    }

    /**
     * Reprend une saga. $definitionLoader($name): SagaDefinition.
     */
    public function resume(string $sagaId, ?\Closure $definitionLoader = null): void
    {
        $row = $this->store->loadForUpdate($sagaId);
        if (!$row) {
            return;
        }

        try {
            if (!$definitionLoader) {
                throw new \RuntimeException('No SagaDefinition loader provided');
            }

            $def = $definitionLoader($row->name);
            if (!$def instanceof SagaDefinition) {
                return;
            }

            if ($this->isTerminalStatus($row->status)) {
                return;
            }

            $this->transitionFromPending($row);

            if ($row->status === SagaStatus::RUNNING->value) {
                $this->handleRunningStatus($row, $def);

                return;
            }

            if ($row->status === SagaStatus::COMPENSATING->value) {
                $this->handleCompensatingStatus($row, $def);

                return;
            }
        } finally {
            $this->store->unlock();
        }
    }

    private function isTerminalStatus(string $status): bool
    {
        return in_array($status, [
            SagaStatus::COMPLETED->value,
            SagaStatus::COMPENSATED->value,
            SagaStatus::FAILED->value,
            SagaStatus::CANCELLED->value,
        ], true);
    }

    private function transitionFromPending(object $row): void
    {
        if ($row->status === SagaStatus::PENDING->value) {
            $this->journal->append($row->id, 'STATUS', null, $row->attempts, [
                'old' => SagaStatus::PENDING->value,
                'new' => SagaStatus::RUNNING->value,
            ]);
            $row->status = SagaStatus::RUNNING->value;
        }
    }

    private function handleRunningStatus(object $row, SagaDefinition $def): void
    {
        $now = $this->clock->now();

        if ($row->stepIndex >= count($def->steps)) {
            $this->completeSaga($row);

            return;
        }

        $step = $def->steps[$row->stepIndex];
        $res = $this->exec->runStep($row, $step, $this->store, $this->journal, $this->clock);

        if ($res === 'NEXT') {
            $this->handleStepSuccess($row, $def, $now);
        } elseif ($res === 'RETRY') {
            $this->store->save($row);
        } elseif ($res === 'FAIL_START_COMPENSATION') {
            $this->startCompensation($row, $now);
        }
    }

    private function handleStepSuccess(object $row, SagaDefinition $def, \DateTimeImmutable $now): void
    {
        $row->error = null;
        $row->stepIndex++;
        $row->currentStep = $row->stepIndex < count($def->steps) ? $def->steps[$row->stepIndex]->name : null;
        $row->attempts = 0;
        $row->dueAt = $now;

        if ($row->stepIndex >= count($def->steps)) {
            $this->completeSaga($row);

            return;
        }

        $this->store->save($row);
    }

    private function completeSaga(object $row): void
    {
        $row->error = null;
        $row->status = SagaStatus::COMPLETED->value;
        $row->dueAt = null;
        $this->store->save($row);
        $this->journal->append($row->id, 'STATUS', null, 0, [
            'new' => SagaStatus::COMPLETED->value,
        ]);
    }

    private function startCompensation(object $row, \DateTimeImmutable $now): void
    {
        $row->status = SagaStatus::COMPENSATING->value;
        $row->dueAt = $now;
        $this->store->save($row);
        $this->journal->append($row->id, 'STATUS', null, 0, [
            'new' => SagaStatus::COMPENSATING->value,
        ]);
    }

    private function handleCompensatingStatus(object $row, SagaDefinition $def): void
    {
        $now = $this->clock->now();
        $prev = $row->stepIndex - 1;

        if ($prev < 0) {
            $this->compensateSaga($row);

            return;
        }

        $step = $def->steps[$prev];
        $res = $this->exec->compensateStep($row, $step, $this->store, $this->journal, $this->clock);

        if ($res === 'COMPENSATED_NEXT') {
            $this->handleCompensationSuccess($row, $def, $prev, $now);
        } elseif ($res === 'COMP_RETRY') {
            $this->store->save($row);
        } elseif ($res === 'COMP_FAILED_STOP') {
            $this->failSaga($row);
        }
    }

    private function handleCompensationSuccess(object $row, SagaDefinition $def, int $prev, \DateTimeImmutable $now): void
    {
        $row->stepIndex--;
        $row->currentStep = $prev - 1 >= 0 ? $def->steps[$prev - 1]->name : null;
        $row->attempts = 0;
        $row->dueAt = $now;

        if ($row->stepIndex <= 0) {
            $this->compensateSaga($row);

            return;
        }

        $this->store->save($row);
    }

    private function compensateSaga(object $row): void
    {
        $row->status = SagaStatus::COMPENSATED->value;
        $row->dueAt = null;
        $this->store->save($row);
        $this->journal->append($row->id, 'STATUS', null, 0, [
            'new' => SagaStatus::COMPENSATED->value,
        ]);
    }

    private function failSaga(object $row): void
    {
        $row->status = SagaStatus::FAILED->value;
        $row->dueAt = null;
        $this->store->save($row);
        $this->journal->append($row->id, 'STATUS', null, 0, [
            'new' => SagaStatus::FAILED->value,
        ]);
    }

    /**
     * Annule une saga en cours.
     */
    public function cancel(string $sagaId, string $reason = 'Cancelled by user'): bool
    {
        $row = $this->store->loadForUpdate($sagaId);
        if (!$row) {
            return false;
        }

        try {
            if ($this->isTerminalStatus($row->status)) {
                return false;
            }

            return $this->performCancellation($row, $reason);
        } finally {
            $this->store->unlock();
        }
    }

    private function performCancellation(object $row, string $reason): bool
    {
        $now = $this->clock->now();

        return match ($row->status) {
            SagaStatus::PENDING->value => $this->cancelPendingSaga($row, $reason),
            SagaStatus::RUNNING->value => $this->cancelRunningSaga($row, $reason, $now),
            SagaStatus::COMPENSATING->value => $this->cancelCompensatingSaga($row, $reason),
            default => false,
        };
    }

    private function cancelPendingSaga(object $row, string $reason): bool
    {
        $row->status = SagaStatus::CANCELLED->value;
        $row->error = $reason;
        $row->dueAt = null;
        $this->store->save($row);

        $this->journal->append($row->id, 'STATUS', null, 0, [
            'old' => SagaStatus::PENDING->value,
            'new' => SagaStatus::CANCELLED->value,
            'reason' => $reason,
        ]);

        return true;
    }

    private function cancelRunningSaga(object $row, string $reason, \DateTimeImmutable $now): bool
    {
        $row->status = SagaStatus::COMPENSATING->value;
        $row->error = $reason;
        $row->dueAt = $now;
        $this->store->save($row);

        $this->journal->append($row->id, 'STATUS', null, 0, [
            'old' => SagaStatus::RUNNING->value,
            'new' => SagaStatus::COMPENSATING->value,
            'reason' => $reason,
        ]);

        return true;
    }

    private function cancelCompensatingSaga(object $row, string $reason): bool
    {
        $row->status = SagaStatus::CANCELLED->value;
        $row->error = $reason;
        $row->dueAt = null;
        $this->store->save($row);

        $this->journal->append($row->id, 'STATUS', null, 0, [
            'old' => SagaStatus::COMPENSATING->value,
            'new' => SagaStatus::CANCELLED->value,
            'reason' => $reason,
        ]);

        return true;
    }

    /**
     * Extrait un snapshot léger du contexte pour reprise.
     */
    private function checkpoint(Context $context): array
    {
        return $context->all();
    }
}
