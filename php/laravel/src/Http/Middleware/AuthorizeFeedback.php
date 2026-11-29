<?php

declare(strict_types=1);

namespace FeedbackWidget\Laravel\Http\Middleware;

use Closure;
use FeedbackWidget\Core\FeedbackException;
use FeedbackWidget\Laravel\FeedbackWidgetManager;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** 每個 API 請求都在伺服器端重新判斷一次權限，不信任前端。 */
final class AuthorizeFeedback
{
    public function __construct(private readonly FeedbackWidgetManager $manager)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->manager->mode() !== 'embedded' || ! $this->manager->canSubmit($request->user())) {
            return $this->manager->errorResponse(FeedbackException::forbidden());
        }

        return $next($request);
    }
}
