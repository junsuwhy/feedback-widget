<?php

declare(strict_types=1);

namespace FeedbackWidget\Core\Submission;

final class ArrayRepositoryIdCache implements RepositoryIdCache
{
    /** @var array<string, int> */
    private array $ids = [];

    public function get(string $repo): ?int
    {
        return $this->ids[$repo] ?? null;
    }

    public function put(string $repo, int $id): void
    {
        $this->ids[$repo] = $id;
    }
}
