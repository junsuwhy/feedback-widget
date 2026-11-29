<?php

declare(strict_types=1);

namespace FeedbackWidget\Core\Tests;

use FeedbackWidget\Core\FeedbackException;
use FeedbackWidget\Core\PayloadValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PayloadValidatorTest extends TestCase
{
    public function testNormalizesValidPayload(): void
    {
        $out = PayloadValidator::validate(Fixtures::payload([
            'title' => "  標題\n第二行 ",
            'description' => "a\r\nb  ",
            'unknown' => 'dropped',
            'release' => ' v1 ',
        ]), Fixtures::config());

        self::assertSame('標題 第二行', $out['title']);
        self::assertSame("a\nb", $out['description']);
        self::assertSame('v1', $out['release']);
        self::assertArrayNotHasKey('unknown', $out);
        self::assertSame(['width' => 1440, 'height' => 900], $out['env']['viewport']);
        self::assertSame('capture', $out['source']);
    }

    public static function invalid(): iterable
    {
        yield '不是物件' => ['not-an-object', 'invalid_payload', 400];
        yield 'list' => [[1, 2], 'invalid_payload', 400];
        yield '沒有標題' => [Fixtures::payload(['title' => '   ']), 'invalid_payload', 400];
        yield '標題不是字串' => [Fixtures::payload(['title' => ['x']]), 'invalid_payload', 400];
        yield '標題太長' => [Fixtures::payload(['title' => str_repeat('字', 201)]), 'invalid_payload', 400];
        yield '描述太長' => [Fixtures::payload(['description' => str_repeat('a', 10001)]), 'invalid_payload', 400];
        yield '類型不在清單' => [Fixtures::payload(['type' => 'nope']), 'invalid_payload', 400];
        yield 'source 不合法' => [Fixtures::payload(['source' => 'clipboard']), 'invalid_payload', 400];
        yield 'page.url 不是 http' => [Fixtures::payload(['page' => ['url' => 'javascript:alert(1)']]), 'invalid_payload', 400];
        yield '沒有 page' => [array_diff_key(Fixtures::payload(), ['page' => 1]), 'invalid_payload', 400];
        yield 'consent 為 false' => [Fixtures::payload(['consent' => false]), 'consent_required', 422];
        yield 'consent 是字串' => [Fixtures::payload(['consent' => 'true']), 'consent_required', 422];
    }

    #[DataProvider('invalid')]
    public function testRejectsInvalidPayload(mixed $payload, string $code, int $status): void
    {
        try {
            PayloadValidator::validate($payload, Fixtures::config());
            self::fail('應該要丟出 FeedbackException');
        } catch (FeedbackException $e) {
            self::assertSame($code, $e->errorCode);
            self::assertSame($status, $e->status);
            self::assertSame($code, $e->toArray()['error']['code']);
        }
    }

    public function testUploadSourceRequiresAllowUpload(): void
    {
        $payload = Fixtures::payload(['source' => 'upload']);
        self::assertSame('upload', PayloadValidator::validate($payload, Fixtures::config())['source']);

        try {
            PayloadValidator::validate($payload, Fixtures::config(['allow_upload' => false]));
            self::fail('應該要丟出 FeedbackException');
        } catch (FeedbackException $e) {
            self::assertSame('forbidden', $e->errorCode);
            self::assertSame(403, $e->status);
        }
    }

    public function testDropsMalformedMachineFieldsAndKeepsLast20ConsoleErrors(): void
    {
        $errors = [];
        for ($i = 1; $i <= 25; $i++) {
            $errors[] = ['message' => 'e' . $i, 'stack' => str_repeat('s', 3000)];
        }
        $errors[] = ['message' => 123];
        $errors[] = 'not-an-array';

        $out = PayloadValidator::validate(Fixtures::payload([
            'env' => [
                'userAgent' => ['array'],
                'viewport' => ['width' => 'wide', 'height' => 1],
                'screen' => ['width' => 10.4, 'height' => 20],
                'devicePixelRatio' => 'two',
                'browser' => ['version' => '1'],
            ],
            'consoleErrors' => $errors,
        ]), Fixtures::config());

        self::assertSame(['screen' => ['width' => 10, 'height' => 20]], $out['env']);
        self::assertCount(20, $out['consoleErrors']);
        self::assertSame('e6', $out['consoleErrors'][0]['message']);
        self::assertSame('e25', $out['consoleErrors'][19]['message']);
        self::assertSame(1500, strlen($out['consoleErrors'][0]['stack']));
    }
}
