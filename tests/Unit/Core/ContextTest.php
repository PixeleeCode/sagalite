<?php

declare(strict_types=1);
namespace Pixelee\SagaLite\Tests\Unit\Core;

use PHPUnit\Framework\TestCase;
use Pixelee\SagaLite\Core\Context;

final class ContextTest extends TestCase
{
    public function testCreateEmpty(): void
    {
        $ctx = new Context();
        $this->assertEquals([], $ctx->all());
    }

    public function testGetDefault(): void
    {
        $ctx = new Context();
        $this->assertNull($ctx->get('missing'));
        $this->assertEquals('default', $ctx->get('missing', 'default'));
    }

    public function testWithValue(): void
    {
        $ctx = new Context(['name' => 'Alice']);
        $newCtx = $ctx->with('age', 30);

        $this->assertEquals(['name' => 'Alice'], $ctx->all());
        $this->assertEquals(['name' => 'Alice', 'age' => 30], $newCtx->all());
    }

    /**
     * @throws \JsonException
     */
    public function testJsonSerialization(): void
    {
        $data = ['user' => 'bob', 'count' => 42];
        $ctx = new Context($data);

        $json = $ctx->toJson();
        $restored = Context::fromJson($json);

        $this->assertEquals($data, $restored->all());
    }
}
