<?php

declare(strict_types=1);
namespace Pixelee\SagaLite\Tests\Unit\Helpers;

use Pixelee\SagaLite\Core\Context;
use Pixelee\SagaLite\Core\StepHandler;

final class MockStepHandler implements StepHandler
{
    private bool $shouldFail = false;
    private bool $shouldCompensationFail = false;
    private string $key;

    public function __construct(string $key = 'test')
    {
        $this->key = $key;
    }

    public function failOnHandle(): self
    {
        $this->shouldFail = true;

        return $this;
    }

    public function failOnCompensate(): self
    {
        $this->shouldCompensationFail = true;

        return $this;
    }

    public function handle(Context $ctx): Context
    {
        if ($this->shouldFail) {
            throw new \RuntimeException('Handler failed');
        }

        return $ctx->with($this->key . '_done', true);
    }

    public function compensate(Context $ctx): Context
    {
        if ($this->shouldCompensationFail) {
            throw new \RuntimeException('Compensation failed');
        }

        return $ctx->with($this->key . '_done', false);
    }
}
