<?php

declare(strict_types=1);
namespace Pixelee\SagaLite\Tests\Integration;

use PHPUnit\Framework\TestCase;
use Pixelee\SagaLite\Persistence\PdoSagaStateStore;
use ReturnTypeWillChange;

final class PdoSagaStateStoreTest extends TestCase
{
    private PdoSagaStateStore $store;
    private \PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = createTestDatabase();
        $this->store = new PdoSagaStateStore($this->pdo);
    }

    /**
     * @throws \JsonException
     */
    public function testCreateAndLoad(): void
    {
        $id = 'test_' . uniqid('', true);
        $name = 'test_saga';
        $context = ['key' => 'value'];

        $this->store->create($id, $name, $context);

        $row = $this->store->loadForUpdate($id);

        $this->assertNotNull($row);
        $this->assertEquals($id, $row->id);
        $this->assertEquals($name, $row->name);
        $this->assertEquals('PENDING', $row->status);
        $this->assertEquals($context, $row->contextCkpt);

        $this->store->unlock();
    }

    /**
     * @throws \JsonException
     */
    public function testOptimisticLocking(): void
    {
        $id = 'test_lock_' . uniqid('', true);
        $this->store->create($id, 'test', []);

        // Charger deux fois la même saga
        $row1 = $this->store->loadForUpdate($id);
        $this->store->unlock();

        $row2 = $this->store->loadForUpdate($id);

        // Modifier et sauver la première
        $row1->status = 'RUNNING';
        $this->store->loadForUpdate($id); // Recharger pour avoir une transaction active
        $this->store->save($row1);
        $this->store->unlock();

        // Essayer de sauver la seconde (doit échouer)
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Optimistic lock failed');

        $row2->status = 'COMPLETED';
        $this->store->loadForUpdate($id); // Nouvelle transaction pour row2
        $this->store->save($row2);
    }

    /**
     * @throws \JsonException
     */
    public function testFindDue(): void
    {
        $now = new \DateTimeImmutable();
        $past = $now->modify('-1 hour');
        $future = $now->modify('+1 hour');

        // Créer des sagas avec différents due_at
        $this->store->create('due_now_' . uniqid('', true), 'test', []);
        $this->store->create('due_past_' . uniqid('', true), 'test', []);
        $this->store->create('due_future_' . uniqid('', true), 'test', []);

        // Modifier due_at directement en DB pour le test
        $this->pdo->exec("UPDATE sagalite_saga SET due_at = '{$past->format('Y-m-d H:i:s')}' WHERE id LIKE 'due_past_%'");
        $this->pdo->exec("UPDATE sagalite_saga SET due_at = '{$future->format('Y-m-d H:i:s')}' WHERE id LIKE 'due_future_%'");

        $due = iterator_to_array($this->store->findDue($now, 10));

        $this->assertGreaterThanOrEqual(2, count($due)); // due_now + due_past

        // Vérifier qu'aucune saga future n'est incluse
        $futureFound = false;
        foreach ($due as $sagaId) {
            if (str_starts_with($sagaId, 'due_future_')) {
                $futureFound = true;
                break;
            }
        }

        $this->assertFalse($futureFound);
    }

    /**
     * @throws \JsonException
     */
    public function testLoadForUpdateUsesForUpdateClauseWhenDriverSupportsIt(): void
    {
        $row = [
            'id' => 'lockable_saga',
            'name' => 'test',
            'status' => 'PENDING',
            'step_index' => 0,
            'current_step' => null,
            'attempts' => 0,
            'due_at' => null,
            'error' => null,
            'context_ckpt' => json_encode(['foo' => 'bar'], JSON_THROW_ON_ERROR),
            'version' => 0,
            'updated_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ];

        $pdo = new FakeLockingPdo($row);
        $store = new PdoSagaStateStore($pdo);

        $loaded = $store->loadForUpdate($row['id']);

        $this->assertNotNull($loaded);
        $this->assertSame('SELECT * FROM sagalite_saga WHERE id = ? FOR UPDATE', $pdo->preparedQueries[0]);
        $this->assertSame($row['id'], $loaded->id);

        $store->unlock();
        $this->assertFalse($pdo->inTransaction());
    }
}

final class FakeLockingPdo extends \PDO
{
    public array $preparedQueries = [];
    private bool $inTransaction = false;

    public function __construct(
        private readonly array $row
    ) {
        parent::__construct('sqlite::memory:');
    }

    public function getAttribute($attribute): ?string
    {
        if ($attribute === \PDO::ATTR_DRIVER_NAME) {
            return 'mysql';
        }

        return null;
    }

    public function inTransaction(): bool
    {
        return $this->inTransaction;
    }

    public function beginTransaction(): bool
    {
        $this->inTransaction = true;

        return true;
    }

    public function rollBack(): bool
    {
        $this->inTransaction = false;

        return true;
    }

    public function commit(): bool
    {
        $this->inTransaction = false;

        return true;
    }

    #[ReturnTypeWillChange]
    public function prepare($query, $options = null): FakeLockingPdoStatement
    {
        $this->preparedQueries[] = $query;

        return new FakeLockingPdoStatement($this->row);
    }
}

final class FakeLockingPdoStatement
{
    private bool $fetched = false;

    public function __construct(
        private readonly array $row
    ) {
    }

    public function execute(): bool
    {
        return true;
    }

    public function fetch(): array|false
    {
        if ($this->fetched) {
            return false;
        }

        $this->fetched = true;

        return $this->row;
    }
}
