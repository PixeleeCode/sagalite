<?php

declare(strict_types=1);
namespace Pixelee\SagaLite\Core;

final readonly class SagaDefinition
{
    /**
     * @param StepDefinition[] $steps
     */
    public function __construct(
        public string $name,
        public array $steps
    ) {
    }
}
