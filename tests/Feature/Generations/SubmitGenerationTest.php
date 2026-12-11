<?php

declare(strict_types=1);

use App\Actions\ApplyGenerationUpdate;
use App\Enums\GenerationStatus;
use App\Enums\LedgerEntryType;
use App\Enums\PixelforgeErrorCode;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use App\Services\Pixelforge\PixelforgeGeneration;
use App\Support\Money;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->user = User::factory()
        ->withCredit(5)
        ->create();

    $this->generation = Generation::factory()
        ->for($this->user)
        ->held()
        ->create();
});

function runSubmit(Generation $generation): void
{
    app()->call([new SubmitGeneration($generation), 'handle']);
}

function pixelforgeError(string $code, int $status, ?int $retryAfterSeconds = null): PromiseInterface
{
    return Http::response(
        ['error' => ['type' => 'x', 'code' => $code, 'message' => 'Error '.$code]],
        $status,
        $retryAfterSeconds === null ? [] : ['Retry-After' => (string) $retryAfterSeconds],
    );
}

it('sends the generation with our uuid as idempotency key and metadata', function () {
    Http::fake(['*/generations' => Http::response(pixelforgeGeneration($this->generation, 'queued', ['id' => 'gen_abc']), 202)]);

    runSubmit($this->generation);

    Http::assertSent(fn (Request $request) => $request->header('Idempotency-Key')[0] === $this->generation->uuid
        && $request['metadata'] === ['generation_uuid' => $this->generation->uuid]
        && $request['quality'] === 'medium');

    expect($this->generation->fresh())
        ->status->toBe(GenerationStatus::Queued)
        ->pixelforge_id->toBe('gen_abc')
        ->submit_attempts->toBe(1);
});

it('keeps the generation pending and records why when Pixelforge is busy', function (string $code, int $status) {
    Http::fake(['*/generations' => pixelforgeError($code, $status, 5)]);

    runSubmit($this->generation);

    expect($this->generation->fresh())
        ->status->toBe(GenerationStatus::Pending)
        ->waiting_reason->toBe(PixelforgeErrorCode::from($code))
        ->hold_in_nanodollars->toBe(90_000_000);
})
    ->with([
        ['overloaded', 503],
        ['concurrency_limit_exceeded', 429],
        ['rate_limit_exceeded', 429],
    ]);

it('rejects without charging when Pixelforge refuses the prompt', function () {
    Http::fake(['*/generations' => pixelforgeError('content_policy_violation', 400)]);

    runSubmit($this->generation);

    expect($this->generation->fresh())
        ->status->toBe(GenerationStatus::Rejected)
        ->charge_in_nanodollars->toBe(0)
        ->error_message->toContain('content policy')
        ->and($this->user->fresh()->held_in_nanodollars)->toBe(0);
});

it('does not resubmit a generation that a webhook already advanced', function () {
    Http::fake();

    $this->generation->update(['status' => GenerationStatus::Processing, 'pixelforge_id' => 'gen_x']);

    runSubmit($this->generation);

    Http::assertNothingSent();
});

it('rejects and releases the hold when the job fails for good', function () {
    $this->generation->update(['waiting_reason' => PixelforgeErrorCode::Overloaded]);

    new SubmitGeneration($this->generation)->failed();

    expect($this->generation->fresh())
        ->status->toBe(GenerationStatus::Rejected)
        ->error_message->toContain('not charged')
        ->and($this->user->fresh()->held_in_nanodollars)->toBe(0);
});

it('records but does not bill a generation that went through after we gave up on it', function () {
    new SubmitGeneration($this->generation)->failed();

    app(ApplyGenerationUpdate::class)->handle(
        $this->generation,
        PixelforgeGeneration::fromArray(pixelforgeGeneration($this->generation, 'succeeded', ['id' => 'gen_late'])),
    );

    expect($this->generation->fresh())
        ->status->toBe(GenerationStatus::Succeeded)
        ->provider_cost_in_nanodollars->toBe(SAMPLE_PROVIDER_COST_IN_NANODOLLARS)
        ->charge_in_nanodollars->toBe(0)
        ->and($this->user->fresh())
        ->held_in_nanodollars->toBe(0)
        ->balance_in_nanodollars->toBe(Money::fromDollars(5))
        ->and($this->user->ledgerEntries()->where('type', LedgerEntryType::GenerationCharge)->exists())->toBeFalse();
});

it('waits at least as long as Pixelforge asks, and longer after each attempt', function (int $previousAttempts, int $retryAfterSeconds, int $expectedDelayInSeconds) {
    Http::fake(['*/generations' => pixelforgeError('overloaded', 503, $retryAfterSeconds)]);

    $this->generation->update(['submit_attempts' => $previousAttempts]);

    $job = new SubmitGeneration($this->generation)->withFakeQueueInteractions();

    app()->call([$job, 'handle']);

    $job->assertReleased(delay: $expectedDelayInSeconds);
})
    ->with([
        'Retry-After on the first attempt' => [0, 5, 5],
        'backoff on a later attempt' => [3, 2, 16],
        'backoff at its cap' => [6, 2, 60],
    ]);

it('gives up after a few busy attempts and releases the hold', function () {
    Http::fake(['*/generations' => pixelforgeError('overloaded', 503, 2)]);

    $this->generation->update(['submit_attempts' => 7]);

    runSubmit($this->generation);

    expect($this->generation->fresh())
        ->status->toBe(GenerationStatus::Rejected)
        ->error_code->toBe('overloaded')
        ->error_message->toContain('too busy')
        ->and($this->user->fresh()->held_in_nanodollars)->toBe(0);
});

it('keeps waiting for a free slot without using up attempts', function () {
    Http::fake(['*/generations' => pixelforgeError('concurrency_limit_exceeded', 429, 10)]);

    $this->generation->update(['submit_attempts' => 7]);

    runSubmit($this->generation);

    expect($this->generation->fresh())
        ->status->toBe(GenerationStatus::Pending)
        ->waiting_reason->toBe(PixelforgeErrorCode::ConcurrencyLimitExceeded);
});

it('retries a 429 that comes without Pixelforge\'s error body', function () {
    Http::fake(['*/generations' => Http::response('Too Many Requests', 429)]);

    runSubmit($this->generation);

    expect($this->generation->fresh())
        ->status->toBe(GenerationStatus::Pending)
        ->waiting_reason->toBe(PixelforgeErrorCode::RateLimitExceeded);
});

it('gives up rather than waiting past the retry window', function () {
    Http::fake(['*/generations' => pixelforgeError('concurrency_limit_exceeded', 429, 120)]);

    $this->generation->update(['created_at' => now()->subMinutes(14)]);

    runSubmit($this->generation);

    expect($this->generation->fresh()->status)->toBe(GenerationStatus::Rejected);
});

it('retries when Pixelforge answers with something other than JSON', function () {
    Http::fake(['*/generations' => Http::response('<html>Bad gateway</html>', 200)]);

    runSubmit($this->generation);

    expect($this->generation->fresh())
        ->status->toBe(GenerationStatus::Pending)
        ->waiting_reason->toBe(PixelforgeErrorCode::ServerError);
});

it('keeps the Pixelforge id when the create response has a status we do not know', function () {
    Http::fake(['*/generations' => Http::response(pixelforgeGeneration($this->generation, 'paused', ['id' => 'gen_paused']), 202)]);

    runSubmit($this->generation);

    expect($this->generation->fresh())
        ->status->toBe(GenerationStatus::Pending)
        ->pixelforge_id->toBe('gen_paused');
});

it('does not reopen a generation we gave up on when a late processing update arrives', function () {
    new SubmitGeneration($this->generation)->failed();

    app(ApplyGenerationUpdate::class)->handle(
        $this->generation,
        PixelforgeGeneration::fromArray(pixelforgeGeneration($this->generation, 'processing', ['id' => 'gen_late'])),
    );

    expect($this->generation->fresh()->status)->toBe(GenerationStatus::Rejected);
});
