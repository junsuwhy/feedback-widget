<?php

declare(strict_types=1);

namespace FeedbackWidget\Core\Submission;

interface RepositoryIdCache
{
    public function get(string $repo): ?int;

    public function put(string $repo, int $id): void;
}
