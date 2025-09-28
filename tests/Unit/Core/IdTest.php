<?php

declare(strict_types=1);
namespace Pixelee\SagaLite\Tests\Unit\Core;

use PHPUnit\Framework\TestCase;
use Pixelee\SagaLite\Core\Id;
use Random\RandomException;

final class IdTest extends TestCase
{
    /**
     * @throws RandomException
     */
    public function testGenerateUnique(): void
    {
        $id1 = Id::new();
        $id2 = Id::new();

        $this->assertNotEquals($id1, $id2);
        $this->assertIsString($id1);
        $this->assertGreaterThan(10, strlen($id1));
    }
}
