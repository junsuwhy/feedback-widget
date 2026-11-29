<?php

declare(strict_types=1);

namespace FeedbackWidget\Core;

final class Ulid
{
    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    /** 產生 26 字元的 ULID（48 bit 毫秒時間＋80 bit 隨機）。 */
    public static function generate(?int $timestampMs = null): string
    {
        $time = $timestampMs ?? (int) floor(microtime(true) * 1000);
        $out = '';
        for ($i = 0; $i < 10; $i++) {
            $out = self::ALPHABET[$time % 32] . $out;
            $time = intdiv($time, 32);
        }
        for ($i = 0; $i < 16; $i++) {
            $out .= self::ALPHABET[random_int(0, 31)];
        }

        return $out;
    }

    public static function isValid(string $value): bool
    {
        return preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/', $value) === 1;
    }
}
