<?php

declare(strict_types=1);

namespace App\Enums;

enum PixelforgeErrorCode: string
{
    case RateLimitExceeded = 'rate_limit_exceeded';
    case ConcurrencyLimitExceeded = 'concurrency_limit_exceeded';
    case Overloaded = 'overloaded';
    case ConnectionError = 'connection_error';
    case ServerError = 'server_error';
    case ContentPolicyViolation = 'content_policy_violation';
    case DailyLimitExceeded = 'daily_limit_exceeded';
    case ValidationFailed = 'validation_failed';
    case InvalidApiKey = 'invalid_api_key';
    case NotFound = 'not_found';
    case IdempotencyKeyReused = 'idempotency_key_reused';
    case GenerationFailed = 'generation_failed';
    case InternalError = 'internal_error';
    case Unknown = 'unknown_error';

    /** Ours, not Pixelforge's: it stayed in progress far longer than Pixelforge ever takes. */
    case Stalled = 'stalled';

    public function isRetryable(): bool
    {
        return match ($this) {
            self::RateLimitExceeded,
            self::ConcurrencyLimitExceeded,
            self::Overloaded,
            self::ConnectionError,
            self::ServerError => true,
            default => false,
        };
    }

    /** Pixelforge refused a request we built wrong, so someone needs to look at it. */
    public function needsAttention(): bool
    {
        return $this === self::InvalidApiKey || $this === self::IdempotencyKeyReused;
    }
}
