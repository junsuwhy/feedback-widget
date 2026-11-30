<?php

declare(strict_types=1);

namespace FeedbackWidget\Laravel\Tests\Feature;

use FeedbackWidget\Laravel\Facades\FeedbackWidget;
use FeedbackWidget\Laravel\Tests\TestCase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;

final class AssetsAndDirectiveTest extends TestCase
{
    private string $assets;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assets = sys_get_temp_dir() . '/fw-assets-' . bin2hex(random_bytes(4));
        mkdir($this->assets . '/widget', 0777, true);
        file_put_contents($this->assets . '/widget.js', 'window.FeedbackWidget={};');
        file_put_contents($this->assets . '/widget/editor.abc123.js', 'export const x=1;');
        file_put_contents($this->assets . '/secret.txt', 'nope');
        config(['feedback-widget.assets_path' => $this->assets]);
    }

    protected function tearDown(): void
    {
        @unlink($this->assets . '/widget/editor.abc123.js');
        @unlink($this->assets . '/widget.js');
        @unlink($this->assets . '/secret.txt');
        @rmdir($this->assets . '/widget');
        @rmdir($this->assets);

        parent::tearDown();
    }

    public function testLoaderIsPublicWithShortCache(): void
    {
        $response = $this->get('/_feedback/widget.js')->assertOk();

        self::assertStringContainsString('javascript', $response->headers->get('Content-Type'));
        self::assertStringContainsString('max-age=300', $response->headers->get('Cache-Control'));
        self::assertSame('window.FeedbackWidget={};', $response->streamedContent());
        self::assertNull($response->headers->get('Set-Cookie'));
    }

    public function testEditorChunkIsImmutable(): void
    {
        $response = $this->get('/_feedback/widget/editor.abc123.js')->assertOk();

        self::assertStringContainsString('immutable', $response->headers->get('Cache-Control'));
        self::assertStringContainsString('max-age=31536000', $response->headers->get('Cache-Control'));
    }

    public function testMissingAndUnsafeFilesAre404(): void
    {
        $this->get('/_feedback/widget/missing.js')->assertNotFound();
        $this->get('/_feedback/widget/secret.txt')->assertNotFound();
        $this->get('/_feedback/widget/..%2Fsecret.txt')->assertNotFound();
        $this->get('/_feedback/widget/..%2Fwidget.js')->assertNotFound();
        $this->get('/_feedback/widget/../secret.txt')->assertNotFound();

        config(['feedback-widget.assets_path' => $this->assets . '/nowhere']);
        $this->get('/_feedback/widget.js')->assertNotFound();
    }

    public function testDirectiveRendersNothingWithoutPermission(): void
    {
        self::assertSame('', Blade::render('@feedbackWidget'));

        $this->actingAs($this->member());
        self::assertSame('', Blade::render('@feedbackWidget'));
    }

    public function testDirectiveRendersEmbeddedInit(): void
    {
        $this->actingAs($this->admin());
        $this->startSession();

        $html = Blade::render('<body>@feedbackWidget</body>');

        self::assertStringContainsString('<script src="/_feedback/widget.js" defer', $html);
        self::assertStringContainsString('"endpoint":"/_feedback"', $html);
        self::assertStringContainsString('"X-CSRF-TOKEN":"' . csrf_token() . '"', $html);
        self::assertStringContainsString('"release":"v2026.11.0"', $html);
        self::assertStringContainsString('"locale":"en"', $html);
        self::assertStringContainsString('addEventListener("load"', $html);
        self::assertStringContainsString('FeedbackWidget.init(o)', $html);
        self::assertStringNotContainsString('ghp_test_secret', $html);
        // 預設是浮動按鈕，不必輸出 trigger。
        self::assertStringNotContainsString('"trigger"', $html);
    }

    public function testDirectiveCanHideTheFloatingButton(): void
    {
        config(['feedback-widget.trigger' => 'none']);
        $this->actingAs($this->admin());
        $this->startSession();

        self::assertStringContainsString('"trigger":"none"', Blade::render('@feedbackWidget'));
    }

    public function testDirectiveEscapesScriptBreakingValues(): void
    {
        config(['feedback-widget.release' => '</script><script>alert(1)</script>']);
        $this->actingAs($this->admin());
        $this->startSession();

        $html = Blade::render('@feedbackWidget');

        self::assertStringNotContainsString('</script><script>alert(1)', $html);
        self::assertSame(2, substr_count($html, '</script>'));
    }

    public function testDirectiveRendersRelayInitWithSignedToken(): void
    {
        config([
            'feedback-widget.mode' => 'relay',
            'feedback-widget.relay.url' => 'https://feedback.example-studio.tw/',
            'feedback-widget.relay.secret' => str_repeat('s', 32),
        ]);
        $this->actingAs($this->admin());

        $html = Blade::render('@feedbackWidget');

        self::assertStringContainsString('<script src="https://feedback.example-studio.tw/widget.js" defer', $html);
        self::assertStringContainsString('"endpoint":"https://feedback.example-studio.tw"', $html);
        self::assertStringNotContainsString('X-CSRF-TOKEN', $html);
        self::assertSame(1, preg_match('/"token":"([A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+)"/', $html, $m));

        [$h, $p, $s] = explode('.', $m[1]);
        $claims = json_decode(base64_decode(strtr($p, '-_', '+/')), true);
        self::assertSame('example-studio', json_decode(base64_decode(strtr($h, '-_', '+/')), true)['kid']);
        self::assertSame('example-studio', $claims['iss']);
        self::assertSame('feedback-relay', $claims['aud']);
        self::assertSame('42', $claims['sub']);
        self::assertSame('王小明', $claims['name']);
        self::assertSame(600, $claims['exp'] - $claims['iat']);
        self::assertSame(
            rtrim(strtr(base64_encode(hash_hmac('sha256', "$h.$p", str_repeat('s', 32), true)), '+/', '-_'), '='),
            $s,
        );
    }

    public function testTokenHelper(): void
    {
        config(['feedback-widget.relay.secret' => str_repeat('s', 32)]);

        $a = FeedbackWidget::token($this->admin());
        $b = FeedbackWidget::token($this->admin());

        self::assertNotSame($a, $b);
        self::assertCount(3, explode('.', $a));

        $this->expectException(\LogicException::class);
        FeedbackWidget::token();
    }

    public function testCsrfMismatchIsRenderedInSpecErrorFormat(): void
    {
        Route::post('/_feedback/v1/test-csrf', static fn () => throw new TokenMismatchException('CSRF token mismatch.'))
            ->name('feedback-widget.api.test-csrf');
        Route::post('/other', static fn () => throw new TokenMismatchException('CSRF token mismatch.'));

        $this->postJson('/_feedback/v1/test-csrf')
            ->assertStatus(419)
            ->assertJsonPath('error.code', 'csrf_mismatch')
            ->assertJsonStructure(['error' => ['code', 'message']]);

        // 宿主自己的路由不受影響。
        $this->postJson('/other')->assertStatus(419)->assertJsonMissingPath('error.code');
    }
}
