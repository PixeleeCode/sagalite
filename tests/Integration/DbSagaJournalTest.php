<?php

declare(strict_types=1);
namespace Pixelee\SagaLite\Tests\Integration;

use PHPUnit\Framework\TestCase;
use Pixelee\SagaLite\Persistence\DbSagaJournal;

final class DbSagaJournalTest extends TestCase
{
    private DbSagaJournal $journal;
    private \PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = createTestDatabase();
        $this->journal = new DbSagaJournal($this->pdo);
    }

    /**
     * @throws \JsonException
     */
    public function testAppendEntry(): void
    {
        $sagaId = 'test_saga_' . uniqid('', true);
        $data = ['key' => 'value', 'number' => 42];

        $this->journal->append($sagaId, 'STEP_START', 'step1', 1, $data);

        $stmt = $this->pdo->prepare('SELECT * FROM sagalite_journal WHERE saga_id = ?');
        $stmt->execute([$sagaId]);
        $entries = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $this->assertCount(1, $entries);
        $this->assertEquals($sagaId, $entries[0]['saga_id']);
        $this->assertEquals('STEP_START', $entries[0]['kind']);
        $this->assertEquals('step1', $entries[0]['step']);
        $this->assertEquals(1, $entries[0]['attempt']);
        $this->assertEquals(
            json_encode(
                $data,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            ),
            $entries[0]['data']
        );
    }

    /**
     * @throws \JsonException
     */
    public function testMultipleEntries(): void
    {
        $sagaId = 'test_saga_' . uniqid('', true);

        $this->journal->append($sagaId, 'STATUS', null, 0, ['status' => 'PENDING']);
        $this->journal->append($sagaId, 'STEP_START', 'step1', 1, []);
        $this->journal->append($sagaId, 'STEP_DONE', 'step1', 1, []);

        $stmt = $this->pdo->prepare('SELECT kind FROM sagalite_journal WHERE saga_id = ? ORDER BY ts');
        $stmt->execute([$sagaId]);
        $kinds = $stmt->fetchAll(\PDO::FETCH_COLUMN);

        $this->assertEquals(['STATUS', 'STEP_START', 'STEP_DONE'], $kinds);
    }
}
