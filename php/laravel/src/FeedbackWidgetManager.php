<?php

declare(strict_types=1);

namespace FeedbackWidget\Laravel;

use FeedbackWidget\Core\FeedbackException;
use FeedbackWidget\Core\Reporter;
use FeedbackWidget\Core\SiteConfig;
use FeedbackWidget\Core\TokenSigner;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Vite;

class FeedbackWidgetManager
{
    /** @var (callable(Authenticatable, \Illuminate\Http\Request): bool)|null */
    protected $authorizeUsing = null;

    /** @var (callable(Authenticatable): (Reporter|array<string, mixed>))|null */
    protected $reporterUsing = null;

    public function __construct(protected Application $app)
    {
    }

    /** 覆寫「誰能回報」的判斷；傳 null 還原成 Gate。 */
    public function authorizeUsing(?callable $callback): void
    {
        $this->authorizeUsing = $callback;
    }

    /** 覆寫回報人資料的來源；callback 回傳 Reporter 或 ['id' => , 'name' => , 'email' => , 'roles' => []]。 */
    public function reporterUsing(?callable $callback): void
    {
        $this->reporterUsing = $callback;
    }

    public function enabled(): bool
    {
        return (bool) $this->config('enabled', true);
    }

    public function mode(): string
    {
        return $this->config('mode') === 'relay' ? 'relay' : 'embedded';
    }

    public function prefix(): string
    {
        return trim((string) $this->config('route_prefix', '_feedback'), '/');
    }

    public function canSubmit(?Authenticatable $user = null): bool
    {
        if (! $this->enabled()) {
            return false;
        }
        $user ??= $this->app['auth']->user();
        if ($user === null) {
            return false;
        }
        if ($this->authorizeUsing !== null) {
            return (bool) ($this->authorizeUsing)($user, $this->app['request']);
        }

        $ability = (string) $this->config('ability', 'feedback-widget.submit');

        // 宿主沒有定義這個 Gate 就一律拒絕（Gate::before 的超級管理員規則也不放行）。
        return Gate::has($ability) && Gate::forUser($user)->allows($ability);
    }

    public function reporter(Authenticatable $user): Reporter
    {
        if ($this->reporterUsing !== null) {
            $reporter = ($this->reporterUsing)($user);

            return $reporter instanceof Reporter ? $reporter : Reporter::fromArray((array) $reporter);
        }

        $id = (string) $user->getAuthIdentifier();
        $name = trim((string) ($user->name ?? ''));
        $email = $user->email ?? null;

        return new Reporter($id, $name !== '' ? $name : $id, is_string($email) && $email !== '' ? $email : null);
    }

    /** 中繼模式：簽一張短效 token（SPEC §6）。 */
    public function token(?Authenticatable $user = null): string
    {
        $user ??= $this->app['auth']->user();
        if ($user === null) {
            throw new \LogicException('簽 token 需要已登入的使用者');
        }

        return TokenSigner::sign(
            (string) $this->config('relay.secret'),
            (string) $this->config('site', 'default'),
            $this->reporter($user),
            (int) $this->config('relay.token_ttl', 600),
        );
    }

    public function siteConfig(): SiteConfig
    {
        return SiteConfig::fromArray((array) $this->app['config']->get('feedback-widget', []));
    }

    /** `@feedbackWidget` 的輸出。沒有權限時回空字串。 */
    public function render(): string
    {
        if (! $this->canSubmit()) {
            return '';
        }

        $options = array_filter([
            'site' => (string) $this->config('site', 'default'),
            'release' => $this->config('release'),
            'locale' => $this->config('locale') ?? str_replace('_', '-', $this->app->getLocale()),
            'position' => $this->config('position'),
            'trigger' => $this->config('trigger') === 'none' ? 'none' : null,
        ], static fn ($v) => $v !== null && $v !== '');

        if ($this->mode() === 'relay') {
            $base = rtrim((string) $this->config('relay.url'), '/');
            if ($base === '') {
                return '';
            }
            $options = ['endpoint' => $base, 'token' => $this->token()] + $options;
        } else {
            $base = '/' . $this->prefix();
            $options = ['endpoint' => $base, 'headers' => ['X-CSRF-TOKEN' => csrf_token()]] + $options;
        }

        $json = json_encode(
            $options,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        );
        $nonce = class_exists(\Illuminate\Foundation\Vite::class) ? Vite::cspNonce() : null;
        $nonceAttr = $nonce ? ' nonce="' . e($nonce) . '"' : '';

        // loader 以 defer 載入，init 要等它載完；若頁面是之後才插入這段（例如 Turbo），loader 可能已經在了。
        return '<script src="' . e($base . '/widget.js') . '" defer data-feedback-widget-loader' . $nonceAttr . '></script>'
            . '<script' . $nonceAttr . '>(function(){var o=' . $json . ';'
            . 'function i(){if(window.FeedbackWidget){window.FeedbackWidget.init(o);}}'
            . 'var s=document.currentScript&&document.currentScript.previousElementSibling;'
            . 'if(window.FeedbackWidget){i();}else if(s){s.addEventListener("load",i);}'
            . '})();</script>';
    }

    public function errorResponse(FeedbackException $e): JsonResponse
    {
        $headers = $e->retryAfter !== null ? ['Retry-After' => (string) $e->retryAfter] : [];

        return new JsonResponse($e->toArray(), $e->status, $headers, JSON_UNESCAPED_UNICODE);
    }

    protected function config(string $key, mixed $default = null): mixed
    {
        return $this->app['config']->get('feedback-widget.' . $key, $default);
    }
}
