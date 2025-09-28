<?php

declare(strict_types=1);
namespace Pixelee\SagaLite\Core;

final readonly class StepDefinition
{
    public function __construct(
        public string $name,
        public StepHandler $handler,
        public StepPolicy $policy = new StepPolicy()
    ) {
    }
}
