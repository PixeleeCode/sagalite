<?php

declare(strict_types=1);
namespace Pixelee\SagaLite\Core;

use Random\RandomException;

final class Id
{
    /**
     * @throws RandomException
     */
    public static function new(): string
    {
        $t = (int) (microtime(true) * 1000);
        $rand = bin2hex(random_bytes(8));

        return base_convert((string) $t, 10, 36) . substr($rand, 0, 14);
    }
}
