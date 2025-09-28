<?php

declare(strict_types=1);
namespace Pixelee\SagaLite\Execution;

use Pixelee\SagaLite\Core\Clock;
use Pixelee\SagaLite\Core\Context;
use Pixelee\SagaLite\Core\StepDefinition;
use Pixelee\SagaLite\Persistence\SagaJournal;
use Pixelee\SagaLite\Persistence\SagaStateStore;

final class LocalExecutor
{
    /**
     * Retour: 'NEXT' | 'RETRY' | 'FAIL_START_COMPENSATION'.
     */
    public function runStep(object $row, StepDefinition $def, SagaStateStore $store, SagaJournal $journal, Clock $clock): string
    {
        $journal->append($row->id, 'STEP_START', $def->name, $row->attempts + 1, [
            'mode' => 'handle',
        ]);

        try {
            $ctx = Context::fromJson($row->contextCkptJson);
            $newCtx = $def->handler->handle($ctx);

            $row->contextCkpt = $newCtx->all();
            $row->contextCkptJson = $newCtx->toJson();

            $journal->append($row->id, 'STEP_DONE', $def->name, $row->attempts + 1, []);

            return 'NEXT';
        } catch (\Throwable $e) {
            // retry ?
            $delay = $def->policy->retryBackoffSec[$row->attempts] ?? null;
            if ($delay !== null) {
                $row->attempts++;
                $row->error = $e->getMessage();
                $row->dueAt = $clock->now()->modify("+{$delay} seconds");
                $journal->append($row->id, 'STEP_FAIL', $def->name, $row->attempts, [
                    'err' => $e->getMessage(),
                    'retry_in_sec' => $delay,
                ]);

                return 'RETRY';
            }

            // Pas de retry -> compensation
            $row->error = $e->getMessage();
            $journal->append($row->id, 'STEP_FAIL', $def->name, $row->attempts + 1, [
                'err' => $e->getMessage(),
                'retry_in_sec' => null,
            ]);

            return 'FAIL_START_COMPENSATION';
        }
    }

    /**
     * Retour: 'COMPENSATED_NEXT' | 'COMP_RETRY' | 'COMP_FAILED_STOP'.
     */
    public function compensateStep(object $row, StepDefinition $def, SagaStateStore $store, SagaJournal $journal, Clock $clock): string
    {
        $journal->append($row->id, 'COMP_START', $def->name, $row->attempts + 1, []);

        try {
            $ctx = Context::fromJson($row->contextCkptJson);
            $newCtx = $def->handler->compensate($ctx);

            $row->contextCkpt = $newCtx->all();
            $row->contextCkptJson = $newCtx->toJson();

            $journal->append($row->id, 'COMP_DONE', $def->name, $row->attempts + 1, []);

            return 'COMPENSATED_NEXT';
        } catch (\Throwable $e) {
            $delay = $def->policy->compRetryBackoffSec[$row->attempts] ?? null;
            if ($delay !== null) {
                $row->attempts++;
                $row->error = $e->getMessage();
                $row->dueAt = $clock->now()->modify("+{$delay} seconds");
                $journal->append($row->id, 'COMP_FAIL', $def->name, $row->attempts, [
                    'err' => $e->getMessage(),
                    'retry_in_sec' => $delay,
                ]);

                return 'COMP_RETRY';
            }

            $row->error = $e->getMessage();
            $journal->append($row->id, 'COMP_FAIL', $def->name, $row->attempts + 1, [
                'err' => $e->getMessage(),
                'retry_in_sec' => null,
            ]);

            return 'COMP_FAILED_STOP';
        }
    }
}
