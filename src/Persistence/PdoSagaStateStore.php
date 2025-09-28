<?php

declare(strict_types=1);
namespace Pixelee\SagaLite\Persistence;

use PDO;
use Pixelee\SagaLite\Core\SagaStatus;

final readonly class PdoSagaStateStore implements SagaStateStore
{
    public function __construct(
        private PDO $pdo
    ) {
    }

    /**
     * @throws \JsonException
     */
    public function create(string $id, string $name, array $contextCkpt): void
    {
        $now = (new \DateTimeImmutable())->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare(
            'INSERT INTO sagalite_saga(id,name,status,step_index,current_step,attempts,due_at,error,context_ckpt,version,created_at,updated_at)
             VALUES(:id,:name,:status,0,NULL,0,:due,NULL,:ctx,0,:now,:now)'
        );

        $stmt->execute([
            ':id' => $id,
            ':name' => $name,
            ':status' => SagaStatus::PENDING->value,
            ':due' => $now,
            ':ctx' => json_encode(
                $contextCkpt,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            ),
            ':now' => $now,
        ]);
    }

    /**
     * @throws \JsonException
     * @throws \Exception
     */
    public function loadForUpdate(string $id): ?object
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }

        $this->pdo->beginTransaction();

        $driver = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $select = 'SELECT * FROM sagalite_saga WHERE id = ?';

        if ($this->supportsSelectForUpdate($driver)) {
            $select .= ' FOR UPDATE';
        }

        $stmt = $this->pdo->prepare($select);
        $stmt->execute([$id]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            $this->pdo->rollBack();

            return null;
        }

        return (object) [
            'id' => $row['id'],
            'name' => $row['name'],
            'status' => $row['status'],
            'stepIndex' => (int) $row['step_index'],
            'currentStep' => $row['current_step'],
            'attempts' => (int) $row['attempts'],
            'dueAt' => $row['due_at'] ? new \DateTimeImmutable($row['due_at']) : null,
            'error' => $row['error'],
            'contextCkpt' => json_decode($row['context_ckpt'], true, 512, JSON_THROW_ON_ERROR),
            'contextCkptJson' => $row['context_ckpt'],
            'version' => (int) $row['version'],
            'updatedAt' => new \DateTimeImmutable($row['updated_at']),
        ];
    }

    private function supportsSelectForUpdate(string|false $driver): bool
    {
        if ($driver === false) {
            return false;
        }

        return in_array(strtolower($driver), [
            'mysql', // MySQL & MariaDB
            'pgsql', // PostgreSQL
            'oci', // Oracle
            'sqlsrv', // Microsoft SQL Server
            'ibm', // IBM DB2
            'dblib', // FreeTDS / Sybase
        ], true);
    }

    public function save(object $row): void
    {
        $now = (new \DateTimeImmutable())->format('Y-m-d H:i:s');
        $due = $row->dueAt ? $row->dueAt->format('Y-m-d H:i:s') : null;
        $stmt = $this->pdo->prepare(
            'UPDATE sagalite_saga
             SET status=:status, step_index=:idx, current_step=:cur, attempts=:att,
                 due_at=:due, error=:err, context_ckpt=:ctx, version=version+1, updated_at=:now
             WHERE id=:id AND version=:ver'
        );

        $ok = $stmt->execute([
            ':status'=>$row->status, ':idx'=>$row->stepIndex, ':cur'=>$row->currentStep,
            ':att'=>$row->attempts, ':due'=>$due, ':err'=>$row->error,
            ':ctx'=>is_string($row->contextCkptJson) ? $row->contextCkptJson : json_encode($row->contextCkpt, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':now'=>$now, ':id'=>$row->id, ':ver'=>$row->version,
        ]);

        if (!$ok || $stmt->rowCount() === 0) {
            $this->pdo->rollBack();
            throw new \RuntimeException('Optimistic lock failed');
        }

        $row->version++;
    }

    public function unlock(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->commit();
        }
    }

    public function findDue(\DateTimeImmutable $now, int $limit): iterable
    {
        $stmt = $this->pdo->prepare(
            "SELECT id FROM sagalite_saga
             WHERE due_at IS NOT NULL AND due_at <= :now
               AND status IN ('PENDING','RUNNING','COMPENSATING')
             ORDER BY due_at ASC LIMIT :lim"
        );

        $stmt->bindValue(':now', $now->format('Y-m-d H:i:s'));
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();

        while ($id = $stmt->fetchColumn()) {
            yield (string) $id;
        }
    }
}
