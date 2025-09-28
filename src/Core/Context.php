<?php

declare(strict_types=1);
namespace Pixelee\SagaLite\Core;

final readonly class Context implements \JsonSerializable
{
    /**
     * @param array<string,mixed> $data
     */
    public function __construct(
        private array $data = []
    ) {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }

    public function with(string $key, mixed $value): self
    {
        $d = $this->data;
        $d[$key] = $value;

        return new self($d);
    }

    /**
     * @return array<string,mixed>
     */
    public function all(): array
    {
        return $this->data;
    }

    public function jsonSerialize(): array
    {
        return $this->data;
    }

    /**
     * @throws \JsonException
     */
    public static function fromJson(string $json): self
    {
        /** @var array<string,mixed> $arr */
        $arr = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        return new self($arr);
    }

    /**
     * @throws \JsonException
     */
    public function toJson(): string
    {
        return json_encode(
            $this->data,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    }
}
