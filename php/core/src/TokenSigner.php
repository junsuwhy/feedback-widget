<?php

declare(strict_types=1);

namespace FeedbackWidget\Core;

/**
 * 中繼模式的短效 token（SPEC §6）：JWT、HS256、header 帶 `kid` = 站台代號。
 */
final class TokenSigner
{
    public const AUDIENCE = 'feedback-relay';
    public const MAX_TTL = 900;

    public static function sign(string $secret, string $site, Reporter $reporter, int $ttl = 600, ?int $now = null): string
    {
        if (strlen($secret) < 32) {
            throw new \InvalidArgumentException('secret 至少要 32 bytes');
        }
        if ($ttl < 1 || $ttl > self::MAX_TTL) {
            throw new \InvalidArgumentException(sprintf('ttl 必須介於 1 到 %d 秒', self::MAX_TTL));
        }
        if ($reporter->id === '' || $reporter->name === '') {
            throw new \InvalidArgumentException('回報人的 id 與 name 必填');
        }

        $now ??= time();
        $claims = [
            'iss' => $site,
            'aud' => self::AUDIENCE,
            'sub' => $reporter->id,
            'name' => $reporter->name,
        ];
        if ($reporter->email !== null) {
            $claims['email'] = $reporter->email;
        }
        if ($reporter->roles !== []) {
            $claims['roles'] = $reporter->roles;
        }
        $claims += ['iat' => $now, 'exp' => $now + $ttl, 'jti' => bin2hex(random_bytes(16))];

        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;
        $input = self::base64Url(json_encode(['alg' => 'HS256', 'typ' => 'JWT', 'kid' => $site], $flags))
            . '.' . self::base64Url(json_encode($claims, $flags));

        return $input . '.' . self::base64Url(hash_hmac('sha256', $input, $secret, true));
    }

    public static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
