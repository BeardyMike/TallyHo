<?php

declare(strict_types=1);

namespace App\Support;

final class Security
{
    private const PROFANITY_LIST = [
        'damn', 'hell', 'crap', 'shit', 'fuck', 'bitch', 'asshole', 'bastard',
    ];

    public static function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function csrfToken(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    public static function verifyCsrf(?string $token): bool
    {
        $sessionToken = $_SESSION['csrf_token'] ?? '';
        if ($sessionToken === '' || $token === null || $token === '') {
            return false;
        }
        return hash_equals($sessionToken, $token);
    }

    public static function generateRoomCode(): string
    {
        return str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
    }

    public static function clientTokenHash(): string
    {
        if (empty($_SESSION['participant_secret'])) {
            $_SESSION['participant_secret'] = bin2hex(random_bytes(24));
        }
        $secret = $_ENV['APP_SECRET'] ?? 'dev-secret';
        return hash_hmac('sha256', $_SESSION['participant_secret'], $secret);
    }

    public static function filterProfanity(string $input): string
    {
        $pattern = '/\b(' . implode('|', array_map('preg_quote', self::PROFANITY_LIST)) . ')\b/iu';
        return (string) preg_replace_callback($pattern, static function (array $m): string {
            return str_repeat('*', mb_strlen($m[0]));
        }, $input);
    }

    public static function cleanText(string $input, int $maxLength = 250): string
    {
        $stripped = trim(preg_replace('/\s+/u', ' ', strip_tags($input)) ?? '');
        if (mb_strlen($stripped) > $maxLength) {
            $stripped = mb_substr($stripped, 0, $maxLength);
        }
        return self::filterProfanity($stripped);
    }

    /**
     * Simple session-backed sliding window rate limiter for public endpoints.
     */
    public static function checkRateLimit(string $bucket, int $maxHits = 30, int $windowSec = 60): bool
    {
        $now = time();
        $hits = $_SESSION['rate_limits'][$bucket] ?? [];
        $hits = array_values(array_filter($hits, static fn (int $ts): bool => ($now - $ts) < $windowSec));
        if (count($hits) >= $maxHits) {
            $_SESSION['rate_limits'][$bucket] = $hits;
            return false;
        }
        $hits[] = $now;
        $_SESSION['rate_limits'][$bucket] = $hits;
        return true;
    }
}
