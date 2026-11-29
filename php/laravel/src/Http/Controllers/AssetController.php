<?php

declare(strict_types=1);

namespace FeedbackWidget\Laravel\Http\Controllers;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** 內嵌模式下由宿主站提供 widget 的靜態檔（對應中繼模式的 SPEC §5.4）。 */
final class AssetController
{
    public function loader(): BinaryFileResponse
    {
        return $this->serve('widget.js', 'public, max-age=300');
    }

    public function chunk(string $file): BinaryFileResponse
    {
        // route 已限制檔名，這裡再擋一次，避免宿主自行註冊 route 時漏掉。
        abort_unless(preg_match('/^[A-Za-z0-9._-]+\.js$/', $file) === 1 && ! str_contains($file, '..'), 404);

        return $this->serve('widget/' . $file, 'public, max-age=31536000, immutable');
    }

    private function serve(string $relative, string $cacheControl): BinaryFileResponse
    {
        $base = config('feedback-widget.assets_path') ?: dirname(__DIR__, 3) . '/resources/widget';
        $path = rtrim($base, '/') . '/' . $relative;
        abort_unless(is_file($path), 404);

        $response = new BinaryFileResponse($path, 200, [
            'Content-Type' => 'text/javascript; charset=utf-8',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->headers->set('Cache-Control', $cacheControl);

        return $response;
    }
}
