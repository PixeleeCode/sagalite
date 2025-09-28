<?php

declare(strict_types=1);
namespace Pixelee\SagaLite\Tests\Integration;

use PHPUnit\Framework\TestCase;
use Pixelee\SagaLite\Core\Context;
use Pixelee\SagaLite\Core\SagaDefinition;
use Pixelee\SagaLite\Core\SagaManager;
use Pixelee\SagaLite\Core\StepDefinition;
use Pixelee\SagaLite\Core\StepHandler;
use Pixelee\SagaLite\Core\StepPolicy;
use Pixelee\SagaLite\Core\SystemClock;
use Pixelee\SagaLite\Execution\LocalExecutor;
use Pixelee\SagaLite\Persistence\DbSagaJournal;
use Pixelee\SagaLite\Persistence\PdoSagaStateStore;
use Pixelee\SagaLite\Tests\Helpers\MockStepHandler;
use Random\RandomException;

final class SagaManagerTest extends TestCase
{
    private SagaManager $manager;
    private \PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = createTestDatabase();
        $store = new PdoSagaStateStore($this->pdo);
        $journal = new DbSagaJournal($this->pdo);
        $executor = new LocalExecutor();
        $clock = new SystemClock();

        $this->manager = new SagaManager($store, $journal, $executor, $clock);
    }

    /**
     * @throws RandomException
     */
    public function testRetryMechanism(): void
    {
        $attempts = 0;
        $handler = new class ($attempts) implements StepHandler {
            public function __construct(
                private int &$attempts
            ) {
            }

            public function handle(Context $ctx): Context
            {
                $this->attempts++;
                if ($this->attempts < 3) {
                    throw new \RuntimeException('Retry test failure');
                }

                return $ctx->with('retried', true);
            }

            public function compensate(Context $ctx): Context
            {
                return $ctx;
            }
        };

        $def = new SagaDefinition('test_retry_' . uniqid('', true), [ // Nom unique
            new StepDefinition('retry_step', $handler, StepPolicy::retry([1, 2])),
        ]);

        $loader = fn ($name) => str_starts_with($name, 'test_retry_') ? $def : null;

        $id = $this->manager->start($def, new Context());

        $this->manager->resume($id, $loader); // fail, retry
        $this->manager->resume($id, $loader); // fail, retry
        $this->manager->resume($id, $loader); // success
        $this->manager->resume($id, $loader); // complete

        $row = $this->getSagaRow($id);
        $this->assertEquals('COMPLETED', $row['status']);
        $this->assertEquals(3, $attempts);
        $this->assertNull($row['error']);
    }

    /**
     * @throws RandomException
     */
    public function testSuccessfulSaga(): void
    {
        $handler = new MockStepHandler('success');

        $def = new SagaDefinition('test_success_' . uniqid('', true), [
            new StepDefinition('step1', $handler),
            new StepDefinition('step2', $handler),
        ]);

        $loader = fn ($name) => str_starts_with($name, 'test_success_') ? $def : null;

        $id = $this->manager->start($def, new Context(['email' => 'test@example.com']));

        $this->manager->resume($id, $loader); // step 1
        $this->manager->resume($id, $loader); // step 2
        $this->manager->resume($id, $loader); // complete

        $row = $this->getSagaRow($id);
        $this->assertEquals('COMPLETED', $row['status']);
        $this->assertEquals(2, $row['step_index']);
        $this->assertNull($row['due_at']);
    }

    /**
     * @throws RandomException
     */
    public function testFailedSagaWithCompensation(): void
    {
        $handler1 = new MockStepHandler('step1');
        $handler2 = (new MockStepHandler('step2'))->failOnHandle();

        $def = new SagaDefinition('test_fail_' . uniqid('', true), [
            new StepDefinition('step1', $handler1),
            new StepDefinition('step2', $handler2), // fail ici
        ]);

        $loader = fn ($name) => str_starts_with($name, 'test_fail_') ? $def : null;

        $id = $this->manager->start($def, new Context());

        $this->manager->resume($id, $loader); // step 1 success
        $this->manager->resume($id, $loader); // step 2 fail -> COMPENSATING
        $this->manager->resume($id, $loader); // compensate step 1
        $this->manager->resume($id, $loader); // complete compensation

        $row = $this->getSagaRow($id);
        $this->assertEquals('COMPENSATED', $row['status']);
    }

    /**
     * @throws RandomException
     */
    public function testCancelPendingSaga(): void
    {
        $handler = new MockStepHandler();
        $def = new SagaDefinition('test_cancel_pending_' . uniqid('', true), [
            new StepDefinition('step1', $handler),
        ]);

        $id = $this->manager->start($def, new Context());

        $cancelled = $this->manager->cancel($id, 'User cancelled');

        $this->assertTrue($cancelled);
        $row = $this->getSagaRow($id);
        $this->assertEquals('CANCELLED', $row['status']);
        $this->assertEquals('User cancelled', $row['error']);
    }

    /**
     * @throws RandomException
     */
    public function testCancelRunningSaga(): void
    {
        $handler = new MockStepHandler();
        $def = new SagaDefinition('test_cancel_running_' . uniqid('', true), [
            new StepDefinition('step1', $handler),
            new StepDefinition('step2', $handler),
        ]);

        $loader = fn ($name) => str_starts_with($name, 'test_cancel_running_') ? $def : null;

        $id = $this->manager->start($def, new Context());
        $this->manager->resume($id, $loader); // step 1 -> RUNNING

        $cancelled = $this->manager->cancel($id, 'Cancel during execution');

        $this->assertTrue($cancelled);
        $row = $this->getSagaRow($id);
        $this->assertEquals('COMPENSATING', $row['status']);
    }

    /**
     * @throws RandomException
     */
    public function testCannotCancelCompletedSaga(): void
    {
        $handler = new MockStepHandler();
        $def = new SagaDefinition('test_completed_' . uniqid('', true), [
            new StepDefinition('step1', $handler),
        ]);

        $loader = fn ($name) => str_starts_with($name, 'test_completed_') ? $def : null;

        $id = $this->manager->start($def, new Context());
        $this->manager->resume($id, $loader); // step 1
        $this->manager->resume($id, $loader); // complete

        $cancelled = $this->manager->cancel($id, 'Too late');

        $this->assertFalse($cancelled);
        $row = $this->getSagaRow($id);
        $this->assertEquals('COMPLETED', $row['status']);
    }

    /**
     * @throws RandomException
     */
    public function testRunDueWithoutLoader(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('No SagaDefinition loader provided');

        $handler = new MockStepHandler();
        $def = new SagaDefinition('test_no_loader_' . uniqid('', true), [
            new StepDefinition('step1', $handler),
        ]);

        $id = $this->manager->start($def, new Context());
        $this->manager->resume($id); // pas de loader
    }

    /**
     * @throws RandomException
     */
    public function testRunDue(): void
    {
        $handler = new MockStepHandler();
        $def = new SagaDefinition('test_due_' . uniqid('', true), [
            new StepDefinition('step1', $handler),
        ]);

        $loader = fn ($name) => str_starts_with($name, 'test_due_') ? $def : null;

        // Créer plusieurs sagas
        $this->manager->start($def, new Context());
        $this->manager->start($def, new Context());

        $processed = $this->manager->runDue(10, $loader);

        $this->assertEquals(2, $processed);
    }

    /**
     * @throws RandomException
     */
    public function testOptimisticLockingFailure(): void
    {
        $handler = new MockStepHandler();
        $def = new SagaDefinition('test_version_' . uniqid('', true), [
            new StepDefinition('step1', $handler),
        ]);

        $loader = fn ($name) => str_starts_with($name, 'test_version_') ? $def : null;

        $id = $this->manager->start($def, new Context());
        $initialRow = $this->getSagaRow($id);
        $initialVersion = $initialRow['version'];

        $this->manager->resume($id, $loader);

        $updatedRow = $this->getSagaRow($id);
        $this->assertGreaterThan($initialVersion, $updatedRow['version']);
    }

    /**
     * @throws RandomException
     */
    public function testCompensationFailure(): void
    {
        $handler1 = (new MockStepHandler('step1'))->failOnCompensate(); // step1 réussit, mais sa compensation échoue
        $handler2 = (new MockStepHandler('step2'))->failOnHandle(); // step2 échoue

        $def = new SagaDefinition('test_comp_fail_' . uniqid('', true), [
            new StepDefinition('step1', $handler1),
            new StepDefinition('step2', $handler2),
        ]);

        $loader = fn ($name) => str_starts_with($name, 'test_comp_fail_') ? $def : null;

        $id = $this->manager->start($def, new Context());
        $this->manager->resume($id, $loader); // step1 success
        $this->manager->resume($id, $loader); // step2 fail -> COMPENSATING
        $this->manager->resume($id, $loader); // compensation de step1 fail -> FAILED

        $row = $this->getSagaRow($id);
        $this->assertEquals('FAILED', $row['status']);
        $this->assertEquals('Compensation failed', $row['error']);
    }

    /**
     * @throws RandomException
     * @throws \JsonException
     */
    public function testContextPropagation(): void
    {
        $handler1 = new MockStepHandler('step1');
        $handler2 = new MockStepHandler('step2');

        $def = new SagaDefinition('test_context_' . uniqid('', true), [
            new StepDefinition('step1', $handler1),
            new StepDefinition('step2', $handler2),
        ]);

        $loader = fn ($name) => str_starts_with($name, 'test_context_') ? $def : null;

        $id = $this->manager->start($def, new Context(['initial' => 'value']));
        $this->manager->resume($id, $loader); // step 1
        $this->manager->resume($id, $loader); // step 2
        $this->manager->resume($id, $loader); // complete

        $row = $this->getSagaRow($id);
        $context = json_decode($row['context_ckpt'], true, 512, JSON_THROW_ON_ERROR);

        $this->assertEquals('value', $context['initial']);
        $this->assertTrue($context['step1_done'] ?? false);
        $this->assertTrue($context['step2_done'] ?? false);
    }

    private function getSagaRow(string $id): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sagalite_saga WHERE id = ?');
        $stmt->execute([$id]);

        return $stmt->fetch(\PDO::FETCH_ASSOC);
    }
}
