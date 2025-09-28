<?php

declare(strict_types=1);
namespace Pixelee\SagaLite\Persistence;

interface SagaStateStore
{
    /**
     * @param array<string,mixed> $contextCkpt
     */
    public function create(string $id, string $name, array $contextCkpt): void;

    public function loadForUpdate(string $id): ?object;

    public function save(object $row): void;

    public function unlock(): void;

    /**
     * @return iterable<string> ids dues
     */
    public function findDue(\DateTimeImmutable $now, int $limit): iterable;
}
