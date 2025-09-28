<?php

declare(strict_types=1);
namespace Pixelee\SagaLite\Core;

interface StepHandler
{
    public function handle(Context $ctx): Context;

    public function compensate(Context $ctx): Context;
}
