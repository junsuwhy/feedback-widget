<?php

declare(strict_types=1);

namespace FeedbackWidget\Core\Tests;

use FeedbackWidget\Core\FeedbackException;
use FeedbackWidget\Core\ImageInspector;
use PHPUnit\Framework\TestCase;

final class ImageInspectorTest extends TestCase
{
    public function testAcceptsPng(): void
    {
        $info = ImageInspector::inspect(Fixtures::png(), 1024);

        self::assertSame('image/png', $info->mime);
        self::assertSame('png', $info->extension);
        self::assertSame(1, $info->width);
        self::assertSame(1, $info->height);
    }

    public function testSniffsByMagicBytes(): void
    {
        self::assertSame(['image/jpeg', 'jpg'], ImageInspector::sniff("\xFF\xD8\xFF\xE0rest"));
        self::assertSame(['image/webp', 'webp'], ImageInspector::sniff("RIFF\x00\x00\x00\x00WEBPVP8 "));
        self::assertNull(ImageInspector::sniff('GIF89a....'));
        self::assertNull(ImageInspector::sniff('<svg xmlns="http://www.w3.org/2000/svg"/>'));
    }

    public function testRejectsUnsupportedFormat(): void
    {
        $this->assertFails(fn () => ImageInspector::inspect('GIF89a' . str_repeat("\0", 20), 1024), 'unsupported_image', 422);
    }

    public function testRejectsPngHeaderWithGarbage(): void
    {
        $this->assertFails(fn () => ImageInspector::inspect("\x89PNG\r\n\x1a\ngarbage", 1024), 'unsupported_image', 422);
    }

    public function testRejectsTooLarge(): void
    {
        $this->assertFails(fn () => ImageInspector::inspect(Fixtures::png(), 10), 'image_too_large', 413);
    }

    public function testRejectsEmpty(): void
    {
        $this->assertFails(fn () => ImageInspector::inspect('', 10), 'invalid_payload', 400);
    }

    public function testRejectsOversizedDimensions(): void
    {
        self::assertSame(8192, ImageInspector::inspect(Fixtures::pngHeader(8192, 8192), 1024)->width);
        $this->assertFails(fn () => ImageInspector::inspect(Fixtures::pngHeader(8193, 10), 1024), 'unsupported_image', 422);
    }

    private function assertFails(callable $fn, string $code, int $status): void
    {
        try {
            $fn();
            self::fail('應該要丟出 FeedbackException');
        } catch (FeedbackException $e) {
            self::assertSame($code, $e->errorCode);
            self::assertSame($status, $e->status);
        }
    }
}
