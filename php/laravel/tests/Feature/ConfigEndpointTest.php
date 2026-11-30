<?php

declare(strict_types=1);

namespace FeedbackWidget\Laravel\Tests\Feature;

use FeedbackWidget\Laravel\Facades\FeedbackWidget;
use FeedbackWidget\Laravel\Tests\TestCase;

final class ConfigEndpointTest extends TestCase
{
    public function testGuestIsForbidden(): void
    {
        $this->getJson('/_feedback/v1/config')
            ->assertStatus(403)
            ->assertExactJson(['error' => ['code' => 'forbidden', 'message' => '沒有回報權限']]);
    }

    public function testNonAdminIsForbidden(): void
    {
        $this->actingAs($this->member())->getJson('/_feedback/v1/config')
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'forbidden');
    }

    public function testUndefinedGateDeniesEveryone(): void
    {
        config(['feedback-widget.ability' => 'not-defined-anywhere']);

        $this->actingAs($this->admin())->getJson('/_feedback/v1/config')->assertStatus(403);
    }

    public function testDisabledDeniesEveryone(): void
    {
        config(['feedback-widget.enabled' => false]);

        $this->actingAs($this->admin())->getJson('/_feedback/v1/config')->assertStatus(403);
    }

    public function testRelayModeDoesNotServeEmbeddedApi(): void
    {
        config(['feedback-widget.mode' => 'relay']);

        $this->actingAs($this->admin())->getJson('/_feedback/v1/config')->assertStatus(403);
    }

    public function testAdminGetsSiteConfig(): void
    {
        config(['feedback-widget.mask_selectors' => ['.secret'], 'feedback-widget.ignore_selectors' => ['#chat']]);

        $response = $this->actingAs($this->admin())->getJson('/_feedback/v1/config')->assertOk();

        $response->assertJsonPath('site', 'example-studio')
            ->assertJsonPath('allowUpload', true)
            ->assertJsonPath('imageSource', 'capture')
            ->assertJsonPath('maxImageBytes', 5242880)
            ->assertJsonPath('types.0', ['id' => 'bug', 'label' => ['zh-TW' => '錯誤', 'en' => 'Bug']])
            ->assertJsonCount(3, 'types');
        self::assertContains('[data-feedback-mask]', $response->json('maskSelectors'));
        self::assertContains('.secret', $response->json('maskSelectors'));
        self::assertContains('[data-feedback-ignore]', $response->json('ignoreSelectors'));
        self::assertContains('#chat', $response->json('ignoreSelectors'));

        // 不得洩漏任何機密或 GitHub 設定。
        self::assertStringNotContainsString('ghp_test_secret', $response->getContent());
        self::assertStringNotContainsString('owner/repo', $response->getContent());
        self::assertStringNotContainsString('github_label', $response->getContent());
    }

    public function testImageSourceCanBeSetToAsk(): void
    {
        config(['feedback-widget.image_source' => 'ask', 'feedback-widget.destination' => 'local']);

        $response = $this->actingAs($this->admin())->getJson('/_feedback/v1/config')->assertOk();

        $response->assertJsonPath('imageSource', 'ask');
        // 送出目的地是伺服器端的事，不告訴瀏覽器。
        self::assertArrayNotHasKey('destination', $response->json());
    }

    public function testDefaultSelectorsCanBeDisabled(): void
    {
        config(['feedback-widget.use_default_selectors' => false, 'feedback-widget.mask_selectors' => ['.secret']]);

        $this->actingAs($this->admin())->getJson('/_feedback/v1/config')
            ->assertOk()
            ->assertJsonPath('maskSelectors', ['.secret'])
            ->assertJsonPath('ignoreSelectors', []);
    }

    public function testAuthorizeUsingOverridesGate(): void
    {
        FeedbackWidget::authorizeUsing(static fn ($user, $request) => $user->getAuthIdentifier() === 7);

        $this->actingAs($this->member())->getJson('/_feedback/v1/config')->assertOk();
        $this->actingAs($this->admin())->getJson('/_feedback/v1/config')->assertStatus(403);
    }
}
