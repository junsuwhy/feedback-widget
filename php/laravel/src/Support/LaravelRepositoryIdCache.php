<?php

declare(strict_types=1);

namespace FeedbackWidget\Laravel\Support;

use FeedbackWidget\Core\Submission\RepositoryIdCache;
use Illuminate\Support\Facades\Cache;

final class LaravelRepositoryIdCache implements RepositoryIdCache
{
    public function get(string $repo): ?int
    {
        $id = Cache::get($this->key($repo));

        return is_numeric($id) ? (int) $id : null;
    }

    public function put(string $repo, int $id): void
    {
        Cache::forever($this->key($repo), $id);
    }

    private function key(string $repo): string
    {
        // api_base 也算進 key，避免測試用的假 GitHub 與正式環境互相污染。
        return 'feedback-widget:repo-id:' . sha1(config('feedback-widget.github.api_base') . '|' . $repo);
    }
}
