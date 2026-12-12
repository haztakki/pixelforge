<?php

declare(strict_types=1);

namespace App\Services\Pixelforge;

use Illuminate\Container\Attributes\Config;
use Illuminate\Container\Attributes\Singleton;
use SensitiveParameter;

#[Singleton]
final class WebhookSignature
{
    public function __construct(
        #[Config('pixelforge.webhook_signing_secret'), SensitiveParameter]
        private readonly ?string $signingSecret,
        #[Config('pixelforge.webhook_tolerance_in_seconds')]
        private readonly int $toleranceInSeconds,
    ) {}

    public function verify(string $payload, ?string $header, ?int $now = null): bool
    {
        if (blank($this->signingSecret) || blank($header)) {
            return false;
        }

        [$timestamp, $signatures] = $this->parseHeader($header);

        if ($timestamp === null || ! $this->isWithinTolerance($timestamp, $now ?? time())) {
            return false;
        }

        $expected = self::signature($payload, $this->signingSecret, $timestamp);

        return collect($signatures)->contains(fn (string $signature): bool => hash_equals($expected, $signature));
    }

    public static function sign(string $payload, #[SensitiveParameter] string $signingSecret, int $timestamp): string
    {
        return 't='.$timestamp.',v1='.self::signature($payload, $signingSecret, $timestamp);
    }

    private static function signature(string $payload, #[SensitiveParameter] string $signingSecret, int $timestamp): string
    {
        return hash_hmac('sha256', $timestamp.'.'.$payload, $signingSecret);
    }

    /** @return array{0: int|null, 1: list<string>} */
    private function parseHeader(string $header): array
    {
        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');

            match ($key) {
                't' => $timestamp = ctype_digit($value) ? (int) $value : null,
                'v1' => $signatures[] = $value,
                default => null,
            };
        }

        return [$timestamp, $signatures];
    }

    private function isWithinTolerance(int $timestamp, int $now): bool
    {
        return abs($now - $timestamp) <= $this->toleranceInSeconds;
    }
}
