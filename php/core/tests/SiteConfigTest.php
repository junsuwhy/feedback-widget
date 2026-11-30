<?php

declare(strict_types=1);

namespace FeedbackWidget\Core\Tests;

use FeedbackWidget\Core\SiteConfig;
use PHPUnit\Framework\TestCase;

final class SiteConfigTest extends TestCase
{
    public function testDefaultsKeepTheOriginalBehaviour(): void
    {
        $config = SiteConfig::fromArray(['site' => 'example', 'repo' => 'owner/repo']);

        self::assertSame('github', $config->destination);
        self::assertFalse($config->storesLocally());
        self::assertSame('capture', $config->imageSource);
        self::assertSame('capture', $config->toPublicArray()['imageSource']);
    }

    public function testLocalDestinationNeedsNoRepo(): void
    {
        $config = SiteConfig::fromArray(['site' => 'example', 'destination' => 'local', 'image_source' => 'ask']);

        self::assertTrue($config->storesLocally());
        self::assertSame('', $config->repo);
        self::assertSame('ask', $config->toPublicArray()['imageSource']);
        self::assertArrayNotHasKey('destination', $config->toPublicArray());
    }

    public function testCamelCaseKeysAreAccepted(): void
    {
        self::assertSame('ask', SiteConfig::fromArray(['site' => 'example', 'imageSource' => 'ask'])->imageSource);
    }

    public function testUnknownDestinationIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        SiteConfig::fromArray(['site' => 'example', 'destination' => 'slack']);
    }

    public function testUnknownImageSourceIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        SiteConfig::fromArray(['site' => 'example', 'image_source' => 'camera']);
    }
}
