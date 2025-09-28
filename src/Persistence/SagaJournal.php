<?php

declare(strict_types=1);
namespace Pixelee\SagaLite\Persistence;

interface SagaJournal
{
    /**
     * @param array<string,mixed> $data
     */
    public function append(string $sagaId, string $kind, ?string $step, int $attempt, array $data): void;
}
