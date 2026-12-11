<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\ApplyGenerationUpdate;
use App\Actions\RejectGeneration;
use App\Enums\PixelforgeErrorCode;
use App\Models\Generation;
use App\Services\Pixelforge\PixelforgeClient;
use App\Services\Pixelforge\PixelforgeException;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Queue\Attributes\MaxExceptions;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Support\Facades\Log;
use Throwable;

#[MaxExceptions(3)]
#[Backoff(10)]
#[UniqueFor(self::LOST_AFTER_MINUTES * 60)]
#[DeleteWhenMissingModels]
final class SubmitGeneration implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public const int GIVE_UP_AFTER_MINUTES = 15;

    /** A live job saves an attempt at least every minute, so a pending generation quiet for longer has lost its job. */
    public const int LOST_AFTER_MINUTES = 5;

    private const int MAX_SUBMIT_ATTEMPTS = 8;

    private const int MAX_BACKOFF_IN_SECONDS = 60;

    public function __construct(public Generation $generation) {}

    public function uniqueId(): string
    {
        return (string) $this->generation->id;
    }

    public function retryUntil(): DateTimeInterface
    {
        return $this->generation->created_at->addMinutes(self::GIVE_UP_AFTER_MINUTES);
    }

    public function handle(PixelforgeClient $pixelforge, ApplyGenerationUpdate $applyUpdate, RejectGeneration $reject): void
    {
        $generation = $this->generation;

        if (! $generation->isPending()) {
            return;
        }

        $generation->increment('submit_attempts');

        try {
            $remote = $pixelforge->createGeneration($this->requestBody($generation), idempotencyKey: $generation->uuid);
        } catch (PixelforgeException $exception) {
            $this->handleError($generation, $exception, $reject);

            return;
        }

        $generation->update(['submitted_at' => now()]);
        $applyUpdate->handle($generation, $remote);
    }

    public function failed(?Throwable $exception = null): void
    {
        app(RejectGeneration::class)->handle($this->generation, $this->generation->waiting_reason ?? PixelforgeErrorCode::Unknown);
    }

    /** @return array{prompt: string, size: string, quality: string, reference_images: list<string>, metadata: array<string, string>} */
    private function requestBody(Generation $generation): array
    {
        return [
            'prompt' => $generation->prompt,
            'size' => $generation->size->value,
            'quality' => $generation->quality->value,
            'reference_images' => $generation->reference_images,
            'metadata' => ['generation_uuid' => $generation->uuid],
        ];
    }

    private function handleError(Generation $generation, PixelforgeException $exception, RejectGeneration $reject): void
    {
        $delayInSeconds = $this->retryDelayInSeconds($generation, $exception);

        if ($this->canRetry($generation, $exception, $delayInSeconds)) {
            $generation->markWaiting($exception->errorCode);
            $this->release($delayInSeconds);

            return;
        }

        if ($exception->errorCode->needsAttention()) {
            Log::critical('Pixelforge refused our request', [
                'generation' => $generation->uuid,
                'error' => $exception->errorCode->value,
            ]);
        }

        $reject->handle($generation, $exception->errorCode, $exception->userMessage());
    }

    /** Waits at least as long as Pixelforge asks, and longer after each attempt. */
    private function retryDelayInSeconds(Generation $generation, PixelforgeException $exception): int
    {
        $backoffInSeconds = min(self::MAX_BACKOFF_IN_SECONDS, 2 ** $generation->submit_attempts);

        return max($exception->retryAfterSeconds ?? 0, $backoffInSeconds);
    }

    /** Hitting the concurrency limit is normal under load, so it doesn't use up attempts, only the retry window. */
    private function canRetry(Generation $generation, PixelforgeException $exception, int $delayInSeconds): bool
    {
        return $exception->isRetryable()
            && ($exception->isConcurrencyLimited() || $generation->submit_attempts < self::MAX_SUBMIT_ATTEMPTS)
            && now()->addSeconds($delayInSeconds)->isBefore($this->retryUntil());
    }
}
