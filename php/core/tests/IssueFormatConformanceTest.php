<?php

declare(strict_types=1);

namespace FeedbackWidget\Core\Tests;

use FeedbackWidget\Core\IssueFormatter;
use FeedbackWidget\Core\Reporter;
use FeedbackWidget\Core\SiteConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** 逐字比對 spec/conformance/issue-format/*.json（Rust 實作讀同一批檔案）。 */
final class IssueFormatConformanceTest extends TestCase
{
    public static function fixtures(): iterable
    {
        $files = glob(__DIR__ . '/../../../spec/conformance/issue-format/*.json') ?: [];
        foreach ($files as $file) {
            yield basename($file) => [json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR)];
        }
    }

    public function testFixturesExist(): void
    {
        self::assertGreaterThanOrEqual(8, iterator_count(self::fixtures()));
    }

    #[DataProvider('fixtures')]
    public function testIssueMatchesFixture(array $fixture): void
    {
        $input = $fixture['input'];
        $draft = IssueFormatter::format(
            $input['payload'],
            SiteConfig::fromArray($input['site']),
            Reporter::fromArray($input['reporter']),
            $input['imageUrl'],
            $input['id'],
        );

        self::assertSame($fixture['expected']['title'], $draft->title);
        self::assertSame($fixture['expected']['labels'], $draft->labels);
        self::assertSame($fixture['expected']['body'], $draft->body);
    }

    public function testRejectsNonHttpsImageUrl(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        IssueFormatter::format(Fixtures::payload(), Fixtures::config(), new Reporter('1', 'A'), 'http://evil.example/x.png', 'ID');
    }

    public function testRejectsImageUrlThatBreaksMarkdown(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        IssueFormatter::format(Fixtures::payload(), Fixtures::config(), new Reporter('1', 'A'), 'https://x.example/a) [x](http://evil', 'ID');
    }
}
