<?php

declare(strict_types=1);
namespace Pixelee\SagaLite\Core;

final readonly class StepPolicy
{
    /**
     * @param int[] $retryBackoffSec
     */
    public function __construct(
        public array $retryBackoffSec = [],
        public int $timeoutSec = 0,
        /** @param int[] $compRetryBackoffSec */
        public array $compRetryBackoffSec = []
    ) {
    }

    /**
     * @param int[] $delays
     */
    public static function retry(array $delays): self
    {
        return new self($delays);
    }

    public function timeout(int $seconds): self
    {
        return new self(
            $this->retryBackoffSec,
            $seconds,
            $this->compRetryBackoffSec
        );
    }

    /**
     * @param int[] $delays
     */
    public function compensationRetry(array $delays): self
    {
        return new self(
            $this->retryBackoffSec,
            $this->timeoutSec,
            $delays
        );
    }
}
