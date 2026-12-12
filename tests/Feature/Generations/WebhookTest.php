<?php

declare(strict_types=1);

use App\Enums\GenerationStatus;
use App\Enums\LedgerEntryType;
use App\Models\Generation;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\Pixelforge\WebhookSignature;
use App\Support\Money;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

const WEBHOOK_SIGNING_SECRET = 'whsec_test_secret';

beforeEach(function () {
    config(['pixelforge.webhook_signing_secret' => WEBHOOK_SIGNING_SECRET]);

    $this->user = User::factory()
        ->withCredit(5)
        ->create();
});

function deliver(array $object, string $type, ?string $eventId = null, ?string $signature = null, ?int $timestamp = null): TestResponse
{
    $body = json_encode([
        'id' => $eventId ?? 'evt_'.Str::random(12),
        'object' => 'event',
        'type' => $type,
        'created_at' => now()->toIso8601String(),
        'data' => ['object' => $object],
    ]);

    return test()->call('POST', route('webhooks.pixelforge'), server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PIXELFORGE_SIGNATURE' => $signature ?? WebhookSignature::sign($body, WEBHOOK_SIGNING_SECRET, $timestamp ?? time()),
        'HTTP_PIXELFORGE_DELIVERY_ATTEMPT' => '1',
    ], content: $body);
}

it('charges the exact cost plus markup when a generation succeeds', function () {
    $generation = Generation::factory()
        ->for($this->user)
        ->accepted()
        ->held()
        ->create();

    deliver(pixelforgeGeneration($generation, 'succeeded'), 'generation.succeeded')
        ->assertOk()
        ->assertJson(['status' => 'processed']);

    $generation->refresh();

    $user = $this->user->fresh();

    expect($generation->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->provider_cost_in_nanodollars)->toBe(SAMPLE_PROVIDER_COST_IN_NANODOLLARS)
        ->and($generation->charge_in_nanodollars)->toBe(SAMPLE_CHARGE_IN_NANODOLLARS)
        ->and($generation->hold_in_nanodollars)->toBe(0)
        ->and($generation->image_url)->not->toBeNull()
        ->and($user->held_in_nanodollars)->toBe(0)
        ->and($user->balance_in_nanodollars)->toBe(Money::fromDollars(5) - SAMPLE_CHARGE_IN_NANODOLLARS);
});

it('records a duplicated event only once', function () {
    $generation = Generation::factory()
        ->for($this->user)
        ->accepted()
        ->held()
        ->create();

    $object = pixelforgeGeneration($generation, 'succeeded');

    deliver($object, 'generation.succeeded', 'evt_same')->assertJson(['status' => 'processed']);
    deliver($object, 'generation.succeeded', 'evt_same')->assertJson(['status' => 'duplicate']);

    expect(WebhookEvent::count())->toBe(1)
        ->and(LedgerEntry::where('type', LedgerEntryType::GenerationCharge)->count())->toBe(1)
        ->and($this->user->fresh()->balance_in_nanodollars)->toBe(Money::fromDollars(5) - SAMPLE_CHARGE_IN_NANODOLLARS);
});

it('never charges twice even when the same outcome arrives under different event ids', function () {
    $generation = Generation::factory()
        ->for($this->user)
        ->accepted()
        ->held()
        ->create();

    $object = pixelforgeGeneration($generation, 'succeeded');

    deliver($object, 'generation.succeeded', 'evt_one')->assertOk();
    deliver($object, 'generation.succeeded', 'evt_two')->assertOk();

    expect(LedgerEntry::where('type', LedgerEntryType::GenerationCharge)->count())->toBe(1)
        ->and($this->user->fresh()->balance_in_nanodollars)->toBe(Money::fromDollars(5) - SAMPLE_CHARGE_IN_NANODOLLARS);
});

it('ignores a processing event that arrives after the generation succeeded', function () {
    $generation = Generation::factory()
        ->for($this->user)
        ->accepted()
        ->held()
        ->create();

    deliver(pixelforgeGeneration($generation, 'succeeded'), 'generation.succeeded')->assertOk();
    deliver(pixelforgeGeneration($generation, 'processing'), 'generation.processing')->assertOk();

    expect($generation->fresh()->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->fresh()->charge_in_nanodollars)->toBe(SAMPLE_CHARGE_IN_NANODOLLARS);
});

it('makes failed generations free and releases the hold', function () {
    $generation = Generation::factory()
        ->for($this->user)
        ->accepted(GenerationStatus::Processing)
        ->held()
        ->create();

    deliver(pixelforgeGeneration($generation, 'failed'), 'generation.failed')->assertOk();

    $generation->refresh();

    expect($generation->status)->toBe(GenerationStatus::Failed)
        ->and($generation->charge_in_nanodollars)->toBe(0)
        ->and($generation->error_code)->toBe('generation_failed')
        ->and($this->user->fresh()->held_in_nanodollars)->toBe(0)
        ->and($this->user->fresh()->balance_in_nanodollars)->toBe(Money::fromDollars(5))
        ->and(LedgerEntry::where('type', LedgerEntryType::GenerationCharge)->count())->toBe(0);
});

it('matches a webhook that beats the create response by our uuid in metadata', function () {
    $generation = Generation::factory()
        ->for($this->user)
        ->held()
        ->create();

    deliver(pixelforgeGeneration($generation, 'processing', ['id' => 'gen_early']), 'generation.processing')->assertOk();

    expect($generation->fresh())
        ->status->toBe(GenerationStatus::Processing)
        ->pixelforge_id->toBe('gen_early');
});

it('rejects a bad signature without recording anything', function () {
    $generation = Generation::factory()
        ->for($this->user)
        ->accepted()
        ->held()
        ->create();

    deliver(pixelforgeGeneration($generation, 'succeeded'), 'generation.succeeded', signature: 't='.time().',v1=deadbeef')
        ->assertStatus(400);

    expect(WebhookEvent::count())->toBe(0)
        ->and($generation->fresh()->status)->toBe(GenerationStatus::Queued);
});

it('rejects a replayed delivery with an old timestamp', function () {
    $generation = Generation::factory()
        ->for($this->user)
        ->accepted()
        ->held()
        ->create();

    deliver(pixelforgeGeneration($generation, 'succeeded'), 'generation.succeeded', timestamp: time() - 301)
        ->assertStatus(400);
});

it('accepts ping events', function () {
    deliver([], 'ping')
        ->assertOk()
        ->assertJson(['status' => 'ignored']);
});

it('acknowledges events for generations it does not know', function () {
    $orphan = Generation::factory()
        ->make(['pixelforge_id' => 'gen_unknown', 'uuid' => (string) Str::uuid()]);

    deliver(pixelforgeGeneration($orphan, 'succeeded'), 'generation.succeeded')
        ->assertOk()
        ->assertJson(['status' => 'unknown_generation']);
});

it('never matches a webhook that carries no generation ids', function () {
    $pending = Generation::factory()
        ->for($this->user)
        ->held()
        ->create();

    deliver(['status' => 'succeeded'], 'generation.succeeded')
        ->assertOk()
        ->assertJson(['status' => 'unknown_generation']);

    expect($pending->fresh()->status)->toBe(GenerationStatus::Pending);
});

it('leaves a generation alone when Pixelforge reports a status we do not know', function () {
    $generation = Generation::factory()
        ->for($this->user)
        ->accepted()
        ->held()
        ->create();

    deliver(pixelforgeGeneration($generation, 'canceled'), 'generation.canceled')->assertOk();

    expect($generation->fresh())
        ->status->toBe(GenerationStatus::Queued)
        ->hold_in_nanodollars->toBe(90_000_000);
});

it('never charges more than the hold the user saw', function () {
    $generation = Generation::factory()
        ->for($this->user)
        ->accepted()
        ->held()
        ->create(['hold_in_nanodollars' => 50_000_000]);

    deliver(pixelforgeGeneration($generation, 'succeeded'), 'generation.succeeded')->assertOk();

    expect($generation->fresh())
        ->provider_cost_in_nanodollars->toBe(SAMPLE_PROVIDER_COST_IN_NANODOLLARS)
        ->charge_in_nanodollars->toBe(50_000_000)
        ->and($this->user->fresh())
        ->held_in_nanodollars->toBe(0)
        ->balance_in_nanodollars->toBe(Money::fromDollars(5) - 50_000_000);
});

it('leaves a success without rates in flight so it can be delivered again', function () {
    $generation = Generation::factory()
        ->for($this->user)
        ->accepted()
        ->held()
        ->create();

    deliver(pixelforgeGeneration($generation, 'succeeded', ['rates' => null]), 'generation.succeeded')->assertServerError();

    expect($generation->fresh())
        ->status->toBe(GenerationStatus::Queued)
        ->hold_in_nanodollars->toBe(90_000_000)
        ->and(WebhookEvent::count())->toBe(0);
});

it('prunes webhook events after a month', function () {
    WebhookEvent::create(['id' => 'evt_old', 'type' => 'ping', 'payload' => [], 'created_at' => now()->subDays(31)]);
    WebhookEvent::create(['id' => 'evt_new', 'type' => 'ping', 'payload' => [], 'created_at' => now()->subDays(29)]);

    $this
        ->artisan('model:prune', ['--model' => WebhookEvent::class])
        ->assertSuccessful();

    expect(WebhookEvent::pluck('id')->all())->toBe(['evt_new']);
});
