<?php

declare(strict_types=1);
namespace Pixelee\SagaLite\Persistence;

use PDO;

final readonly class DbSagaJournal implements SagaJournal
{
    public function __construct(
        private PDO $pdo
    ) {
    }

    /**
     * @throws \JsonException
     */
    public function append(string $sagaId, string $kind, ?string $step, int $attempt, array $data): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO sagalite_journal(saga_id, ts, kind, step, attempt, data)
             VALUES(:id, :ts, :kind, :step, :att, :data)'
        );

        $stmt->execute([
            ':id'=>$sagaId,
            ':ts'=>(new \DateTimeImmutable())->format('Y-m-d H:i:s'),
            ':kind'=>$kind,
            ':step'=>$step,
            ':att'=>$attempt,
            ':data'=> json_encode(
                $data,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            ),
        ]);
    }
}
