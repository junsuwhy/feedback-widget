<?php

declare(strict_types=1);

namespace FeedbackWidget\Laravel\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static void authorizeUsing(?callable $callback)
 * @method static void reporterUsing(?callable $callback)
 * @method static bool canSubmit(?\Illuminate\Contracts\Auth\Authenticatable $user = null)
 * @method static \FeedbackWidget\Core\Reporter reporter(\Illuminate\Contracts\Auth\Authenticatable $user)
 * @method static string token(?\Illuminate\Contracts\Auth\Authenticatable $user = null)
 * @method static string render()
 * @method static \FeedbackWidget\Core\SiteConfig siteConfig()
 *
 * @see \FeedbackWidget\Laravel\FeedbackWidgetManager
 */
class FeedbackWidget extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'feedback-widget';
    }
}
