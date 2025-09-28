<?php

declare(strict_types=1);
namespace Pixelee\SagaLite\Tests\Unit\Core;

use PHPUnit\Framework\TestCase;
use Pixelee\SagaLite\Core\StepPolicy;

final class StepPolicyTest extends TestCase
{
    public function testDefaultPolicy(): void
    {
        $policy = new StepPolicy();

        $this->assertEquals([], $policy->retryBackoffSec);
        $this->assertEquals([], $policy->compRetryBackoffSec);
        $this->assertEquals(0, $policy->timeoutSec);
    }

    public function testRetryPolicy(): void
    {
        $policy = StepPolicy::retry([1, 2, 5]);

        $this->assertEquals([1, 2, 5], $policy->retryBackoffSec);
    }

    public function testFluentBuilder(): void
    {
        $policy = StepPolicy::retry([1, 2])
            ->timeout(30)
            ->compensationRetry([10, 20]);

        $this->assertEquals([1, 2], $policy->retryBackoffSec);
        $this->assertEquals(30, $policy->timeoutSec);
        $this->assertEquals([10, 20], $policy->compRetryBackoffSec);
    }
}
