<?php

declare(strict_types=1);
namespace Pixelee\SagaLite\Core;

enum SagaStatus: string
{
    case PENDING = 'PENDING';
    case RUNNING = 'RUNNING';
    case COMPENSATING = 'COMPENSATING';
    case COMPLETED = 'COMPLETED';
    case COMPENSATED = 'COMPENSATED';
    case FAILED = 'FAILED';
    case CANCELLED = 'CANCELLED';
}
