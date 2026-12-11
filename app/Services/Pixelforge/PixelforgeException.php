<?php

declare(strict_types=1);

namespace App\Services\Pixelforge;

use App\Enums\PixelforgeErrorCode;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Fluent;
use RuntimeException;
use Throwable;

final class PixelforgeException extends RuntimeException
{
    private const string BUSY_MESSAGE = 'Pixelforge is too busy right now. You were not charged. Please try again in a minute.';

    private const string UNAVAILABLE_MESSAGE = 'Pixelforge is not available right now. You were not charged. Please try again in a minute.';

    /** @param  array<string, list<string>>  $errors */
    public function __construct(
        public readonly PixelforgeErrorCode $errorCode,
        string $message,
        public readonly int $httpStatus = 0,
        public readonly ?int $retryAfterSeconds = null,
        public readonly array $errors = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $httpStatus, $previous);
    }

    public static function fromResponse(Response $response): self
    {
        $error = self::readError($response);

        return new self(
            errorCode: self::readErrorCode($response, $error->string('code')->value()),
            message: $error->string('message', 'Pixelforge responded with HTTP '.$response->status())->value(),
            httpStatus: $response->status(),
            retryAfterSeconds: self::readRetryAfterHeader($response),
            errors: $error->array('errors'),
        );
    }

    public static function unexpectedResponse(Response $response): self
    {
        return new self(
            errorCode: PixelforgeErrorCode::ServerError,
            message: 'Pixelforge returned a response that is not a JSON object',
            httpStatus: $response->status(),
        );
    }

    public static function unreadable(string $what, Throwable $previous): self
    {
        return new self(
            errorCode: PixelforgeErrorCode::ServerError,
            message: 'Could not read the '.$what.' from Pixelforge: '.$previous->getMessage(),
            previous: $previous,
        );
    }

    public static function connection(Throwable $previous): self
    {
        return new self(
            errorCode: PixelforgeErrorCode::ConnectionError,
            message: 'Could not reach Pixelforge: '.$previous->getMessage(),
            previous: $previous,
        );
    }

    /** @return Fluent<string, mixed> */
    private static function readError(Response $response): Fluent
    {
        $error = $response->json('error');

        return new Fluent(is_array($error) ? $error : []);
    }

    private static function readRetryAfterHeader(Response $response): ?int
    {
        $retryAfter = $response->header('Retry-After');

        return is_numeric($retryAfter) ? (int) $retryAfter : null;
    }

    /** A proxy in front of Pixelforge can answer without Pixelforge's JSON body, so the status decides then. */
    private static function readErrorCode(Response $response, string $code): PixelforgeErrorCode
    {
        return PixelforgeErrorCode::tryFrom($code) ?? match (true) {
            $response->tooManyRequests() => PixelforgeErrorCode::RateLimitExceeded,
            $response->requestTimeout() => PixelforgeErrorCode::ConnectionError,
            $response->serverError() => PixelforgeErrorCode::ServerError,
            default => PixelforgeErrorCode::Unknown,
        };
    }

    public function isRetryable(): bool
    {
        return $this->errorCode->isRetryable();
    }

    public function isNotFound(): bool
    {
        return $this->errorCode === PixelforgeErrorCode::NotFound;
    }

    public function isRateLimited(): bool
    {
        return $this->errorCode === PixelforgeErrorCode::RateLimitExceeded;
    }

    public function isConcurrencyLimited(): bool
    {
        return $this->errorCode === PixelforgeErrorCode::ConcurrencyLimitExceeded;
    }

    public function userMessage(): string
    {
        return match ($this->errorCode) {
            PixelforgeErrorCode::ContentPolicyViolation => 'Pixelforge declined this prompt under its content policy. You were not charged.',
            PixelforgeErrorCode::DailyLimitExceeded => 'Image generation is unavailable until midnight UTC. You were not charged.',
            PixelforgeErrorCode::ValidationFailed => 'Pixelforge rejected the request: '.$this->validationSummary().' You were not charged.',
            PixelforgeErrorCode::InvalidApiKey => 'Image generation is temporarily unavailable. You were not charged.',
            PixelforgeErrorCode::RateLimitExceeded,
            PixelforgeErrorCode::ConcurrencyLimitExceeded,
            PixelforgeErrorCode::Overloaded => self::BUSY_MESSAGE,
            PixelforgeErrorCode::ConnectionError,
            PixelforgeErrorCode::ServerError => self::UNAVAILABLE_MESSAGE,
            default => 'Pixelforge could not accept this generation. You were not charged.',
        };
    }

    private function validationSummary(): string
    {
        $messages = collect($this->errors)
            ->flatten()
            ->implode(' ');

        return $messages === '' ? $this->getMessage() : $messages;
    }
}
