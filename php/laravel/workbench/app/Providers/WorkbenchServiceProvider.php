<?php

declare(strict_types=1);

namespace Workbench\App\Providers;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Workbench\App\Models\User;

/**
 * 範例站：示範宿主要做的三件事——
 * 1. 定義「誰能回報」的 Gate；2. 在 layout 放 @feedbackWidget；3. 設定 GitHub repo 與 token（.env）。
 */
class WorkbenchServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        config(['auth.providers.users.model' => User::class]);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../../database/migrations');
        $this->loadViewsFrom(__DIR__ . '/../../resources/views', 'workbench');
        $this->loadRoutesFrom(__DIR__ . '/../../routes/web.php');

        Gate::define('feedback-widget.submit', static fn (User $user) => $user->is_admin);
    }
}
