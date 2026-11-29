<?php

declare(strict_types=1);

namespace FeedbackWidget\Laravel;

use FeedbackWidget\Core\GitHub\GitHubClient;
use FeedbackWidget\Core\Submission\SubmissionProcessor;
use FeedbackWidget\Laravel\Http\Controllers\AssetController;
use FeedbackWidget\Laravel\Http\Controllers\ConfigController;
use FeedbackWidget\Laravel\Http\Controllers\FeedbackController;
use FeedbackWidget\Laravel\Http\Middleware\AuthorizeFeedback;
use FeedbackWidget\Laravel\Support\EloquentSubmissionStore;
use FeedbackWidget\Laravel\Support\LaravelRepositoryIdCache;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Psr7\HttpFactory;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class FeedbackWidgetServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/feedback-widget.php', 'feedback-widget');

        $this->app->singleton('feedback-widget', fn ($app) => new FeedbackWidgetManager($app));
        $this->app->alias('feedback-widget', FeedbackWidgetManager::class);

        $this->app->singleton(EloquentSubmissionStore::class);

        // 測試時可以綁定 'feedback-widget.http'（PSR-18 client）換掉對外連線。
        $this->app->bind(GitHubClient::class, function ($app) {
            $config = $app['config']->get('feedback-widget.github', []);
            $http = $app->bound('feedback-widget.http')
                ? $app->make('feedback-widget.http')
                : new GuzzleClient(['timeout' => (float) ($config['timeout'] ?? 20), 'connect_timeout' => 5]);
            $factory = new HttpFactory();

            return new GitHubClient(
                $http,
                $factory,
                $factory,
                (string) ($config['token'] ?? ''),
                (string) ($config['api_base'] ?? 'https://api.github.com'),
                (string) ($config['uploads_base'] ?? 'https://uploads.github.com'),
                'feedback-widget-laravel',
            );
        });

        $this->app->bind(SubmissionProcessor::class, fn ($app) => new SubmissionProcessor(
            $app->make(GitHubClient::class),
            $app->make('feedback-widget')->siteConfig(),
            $app->make(EloquentSubmissionStore::class),
            new LaravelRepositoryIdCache(),
        ));
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/feedback-widget.php' => config_path('feedback-widget.php'),
            ], 'feedback-widget-config');
            $this->publishes([
                __DIR__ . '/../database/migrations' => database_path('migrations'),
            ], 'feedback-widget-migrations');
        }

        Blade::directive('feedbackWidget', static fn () => "<?php echo app('feedback-widget')->render(); ?>");

        $this->registerRouteMacro();
        if (config('feedback-widget.register_routes', true) && ! $this->app->routesAreCached()) {
            Route::feedbackWidget();
        }

        $this->registerErrorRendering();
    }

    /** `Route::feedbackWidget()`：宿主想自己決定 prefix／middleware 時，把 register_routes 關掉後手動呼叫。 */
    protected function registerRouteMacro(): void
    {
        Route::macro('feedbackWidget', function (?string $prefix = null, ?array $middleware = null) {
            $prefix = trim($prefix ?? (string) config('feedback-widget.route_prefix', '_feedback'), '/');
            $middleware ??= (array) config('feedback-widget.middleware', ['web']);

            Route::prefix($prefix)->name('feedback-widget.')->group(function () use ($middleware) {
                // 靜態檔不需要登入，也不經過 session。
                Route::get('widget.js', [AssetController::class, 'loader'])->name('loader');
                Route::get('widget/{file}', [AssetController::class, 'chunk'])
                    ->where('file', '[A-Za-z0-9._-]+\.js')
                    ->name('chunk');

                Route::middleware([...$middleware, AuthorizeFeedback::class])->group(function () {
                    Route::get('v1/config', ConfigController::class)->name('config');
                    Route::post('v1/feedback', FeedbackController::class)->name('feedback');
                });
            });
        });
    }

    /**
     * 讓 middleware 階段的錯誤（CSRF 419、POST 過大 413、throttle 429…）在本套件的 API 路由上
     * 也用 SPEC §5.3 的 `{ "error": { "code", "message" } }` 格式回應。
     */
    protected function registerErrorRendering(): void
    {
        $this->callAfterResolving(ExceptionHandler::class, function ($handler) {
            if (! method_exists($handler, 'renderable')) {
                return;
            }

            $handler->renderable(function (HttpExceptionInterface $e, Request $request) {
                if (! $request->routeIs('feedback-widget.config', 'feedback-widget.feedback', 'feedback-widget.api.*')) {
                    return null;
                }

                [$code, $message] = match ($e->getStatusCode()) {
                    419 => ['csrf_mismatch', '頁面已過期，請重新整理後再試'],
                    413 => ['image_too_large', '上傳內容超過伺服器允許的大小'],
                    429 => ['rate_limited', '送出太頻繁，請稍後再試'],
                    401 => ['token_missing', '尚未登入'],
                    403 => ['forbidden', '沒有回報權限'],
                    default => [null, null],
                };
                if ($code === null) {
                    return null;
                }

                return new JsonResponse(
                    ['error' => ['code' => $code, 'message' => $message]],
                    $e->getStatusCode(),
                    array_intersect_key($e->getHeaders(), ['Retry-After' => true]),
                    JSON_UNESCAPED_UNICODE,
                );
            });
        });
    }
}
