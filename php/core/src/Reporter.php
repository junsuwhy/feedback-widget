<?php

declare(strict_types=1);

namespace FeedbackWidget\Core;

/**
 * 回報人。一律由後端（session 或 token）決定，不採信前端 payload。
 */
final class Reporter
{
    /** @param list<string> $roles */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly ?string $email = null,
        public readonly array $roles = [],
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $email = $data['email'] ?? null;

        return new self(
            (string) ($data['id'] ?? ''),
            (string) ($data['name'] ?? ''),
            is_string($email) && $email !== '' ? $email : null,
            array_values(array_map('strval', (array) ($data['roles'] ?? []))),
        );
    }
}
