<?php

declare(strict_types=1);

namespace FeedbackWidget\Laravel\Tests;

use FeedbackWidget\Laravel\FeedbackWidgetServiceProvider;
use Illuminate\Auth\GenericUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    protected FakeGitHub $github;

    protected function getPackageProviders($app): array
    {
        return [FeedbackWidgetServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('feedback-widget.site', 'example-studio');
        $app['config']->set('feedback-widget.repo', 'owner/repo');
        $app['config']->set('feedback-widget.github.token', 'ghp_test_secret');
        $app['config']->set('feedback-widget.release', 'v2026.11.0');
    }

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->github = new FakeGitHub();
        $this->app->instance('feedback-widget.http', $this->github);
        Gate::define('feedback-widget.submit', static fn ($user) => (bool) ($user->is_admin ?? false));
    }

    protected function admin(array $attributes = []): GenericUser
    {
        return new GenericUser($attributes + ['id' => 42, 'name' => '王小明', 'email' => 'ming@example.test', 'is_admin' => true]);
    }

    protected function member(): GenericUser
    {
        return new GenericUser(['id' => 7, 'name' => '路人', 'email' => 'guest@example.test', 'is_admin' => false]);
    }

    /** 1×1 的合法 PNG。 */
    protected function png(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
    }

    protected function payload(array $overrides = []): array
    {
        return $overrides + [
            'title' => '報名表的日期欄位跑版',
            'description' => '手機寬度下日期欄位擠在一起',
            'type' => 'bug',
            'consent' => true,
            'source' => 'capture',
            'page' => ['url' => 'https://www.example-studio.tw/admin/orders?id=12', 'title' => '訂單管理', 'referrer' => ''],
            'env' => [
                'userAgent' => 'Mozilla/5.0',
                'browser' => ['name' => 'Chrome', 'version' => '131'],
                'viewport' => ['width' => 1440, 'height' => 900],
                'devicePixelRatio' => 2,
                'clientTime' => '2026-11-23T10:15:00+08:00',
            ],
            'consoleErrors' => [],
            'widgetVersion' => '0.1.0',
        ];
    }

    protected function submit(?array $payload = null, ?string $image = null, string $filename = 'shot.png'): TestResponse
    {
        return $this->post('/_feedback/v1/feedback', [
            'payload' => json_encode($payload ?? $this->payload(), JSON_UNESCAPED_UNICODE),
            'image' => UploadedFile::fake()->createWithContent($filename, $image ?? $this->png()),
        ], ['Accept' => 'application/json']);
    }
}
