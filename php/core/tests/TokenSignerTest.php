<?php

declare(strict_types=1);

namespace FeedbackWidget\Core\Tests;

use FeedbackWidget\Core\Reporter;
use FeedbackWidget\Core\TokenSigner;
use FeedbackWidget\Core\Ulid;
use PHPUnit\Framework\TestCase;

final class TokenSignerTest extends TestCase
{
    private const SECRET = '0123456789abcdef0123456789abcdef';

    private static function decode(string $part): array
    {
        return json_decode(base64_decode(strtr($part, '-_', '+/')), true);
    }

    public function testSignsHs256TokenWithRequiredClaims(): void
    {
        $token = TokenSigner::sign(self::SECRET, 'example-studio', new Reporter('42', '王小明', 'ming@example.com', ['admin']), 600, 1_800_000_000);
        [$h, $p, $s] = explode('.', $token);

        self::assertSame(['alg' => 'HS256', 'typ' => 'JWT', 'kid' => 'example-studio'], self::decode($h));
        $claims = self::decode($p);
        self::assertSame('example-studio', $claims['iss']);
        self::assertSame('feedback-relay', $claims['aud']);
        self::assertSame('42', $claims['sub']);
        self::assertSame('王小明', $claims['name']);
        self::assertSame('ming@example.com', $claims['email']);
        self::assertSame(['admin'], $claims['roles']);
        self::assertSame(1_800_000_000, $claims['iat']);
        self::assertSame(1_800_000_600, $claims['exp']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $claims['jti']);
        self::assertSame(TokenSigner::base64Url(hash_hmac('sha256', $h . '.' . $p, self::SECRET, true)), $s);
        self::assertStringNotContainsString('=', $token);
    }

    public function testJtiIsUniqueAndOptionalClaimsOmitted(): void
    {
        $a = TokenSigner::sign(self::SECRET, 's', new Reporter('1', 'A'));
        $b = TokenSigner::sign(self::SECRET, 's', new Reporter('1', 'A'));
        $claims = self::decode(explode('.', $a)[1]);

        self::assertNotSame($a, $b);
        self::assertArrayNotHasKey('email', $claims);
        self::assertArrayNotHasKey('roles', $claims);
    }

    public function testRejectsShortSecret(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TokenSigner::sign('short', 's', new Reporter('1', 'A'));
    }

    public function testRejectsTtlOver900(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TokenSigner::sign(self::SECRET, 's', new Reporter('1', 'A'), 901);
    }

    public function testUlid(): void
    {
        $a = Ulid::generate(1_800_000_000_000);
        $b = Ulid::generate(1_800_000_000_001);

        self::assertTrue(Ulid::isValid($a));
        self::assertSame(26, strlen($a));
        self::assertNotSame($a, Ulid::generate(1_800_000_000_000));
        self::assertLessThan(0, strcmp(substr($a, 0, 10), substr($b, 0, 10)));
        self::assertFalse(Ulid::isValid('not-a-ulid'));
    }
}
