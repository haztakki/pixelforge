<?php

declare(strict_types=1);

use App\Enums\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Queue::fake();

    Http::fake(['*/v1/pricing' => Http::response(['object' => 'pricing', ...config('billing.fallback_price_list')])]);
});

$valid = [
    'prompt' => 'A dog coding on a laptop',
    'size' => '1536x1024',
    'quality' => 'high',
    'reference_images' => ['https://example.com/a.png', ''],
];

it('creates a pending generation, holds its maximum cost and queues the submission', function () use ($valid) {
    $user = User::factory()
        ->withCredit(5)
        ->create();

    $this
        ->actingAs($user)
        ->post(route('generations.store'), $valid)
        ->assertRedirect('/generations');

    $generation = Generation::sole();

    expect($generation->status)->toBe(GenerationStatus::Pending)
        ->and($generation->reference_images)->toBe(['https://example.com/a.png'])
        ->and($generation->hold_in_nanodollars)->toBe($generation->estimate_max_in_nanodollars)
        ->and($generation->estimate_min_in_nanodollars)->toBeLessThan($generation->estimate_max_in_nanodollars)
        ->and($user->fresh()->held_in_nanodollars)->toBe($generation->estimate_max_in_nanodollars);

    Queue::assertPushed(SubmitGeneration::class);
});

it('blocks a generation the user cannot afford', function () use ($valid) {
    $user = User::factory()
        ->create();

    $this
        ->actingAs($user)
        ->post(route('generations.store'), $valid)
        ->assertSessionHasErrors('credits');

    expect(Generation::count())->toBe(0);

    Queue::assertNothingPushed();
});

it('counts in-flight holds against the available balance', function () use ($valid) {
    $user = User::factory()
        ->withCredit(1)
        ->create();

    Collection::times(2, fn () => $this
        ->actingAs($user)
        ->post(route('generations.store'), $valid)
        ->assertSessionHasNoErrors());

    $this
        ->actingAs($user)
        ->post(route('generations.store'), $valid)
        ->assertSessionHasErrors('credits');

    expect(Generation::count())->toBe(2);
});

it('validates the request', function (array $override, string $field) use ($valid) {
    $user = User::factory()
        ->withCredit(5)
        ->create();

    $this
        ->actingAs($user)
        ->post(route('generations.store'), [...$valid, ...$override])
        ->assertSessionHasErrors($field);
})
    ->with([
        'empty prompt' => [['prompt' => '   '], 'prompt'],
        'long prompt' => [['prompt' => str_repeat('a', 4001)], 'prompt'],
        'bad size' => [['size' => '512x512'], 'size'],
        'bad quality' => [['quality' => 'ultra'], 'quality'],
        'too many refs' => [['reference_images' => array_map(fn ($i) => 'https://e.com/'.$i.'.png', range(1, 5))], 'reference_images'],
        'non-http ref' => [['reference_images' => ['ftp://e.com/a.png']], 'reference_images.0'],
        'prompt sent as a list' => [['prompt' => ['A dog']], 'prompt'],
        'reference sent as a list' => [['reference_images' => [['https://e.com/a.png']]], 'reference_images.0'],
    ]);

it('returns a live estimate that matches what will be held', function () use ($valid) {
    $user = User::factory()
        ->withCredit(5)
        ->create();

    $estimate = $this
        ->actingAs($user)
        ->getJson(route('generations.estimate', [
            'prompt_length' => 24,
            'size' => '1536x1024',
            'quality' => 'high',
            'reference_image_count' => 1,
        ]))
        ->assertOk()
        ->json();

    $this
        ->actingAs($user)
        ->post(route('generations.store'), $valid);

    expect($estimate['affordable'])->toBeTrue()
        ->and($estimate['charge_max'])->toBe(Money::format(Generation::sole()->hold_in_nanodollars));
});

it('gives new accounts a welcome credit', function () {
    $this->post(route('register.store'), [
        'name' => 'Reviewer',
        'email' => 'reviewer@example.com',
        'password' => 'password-123-Secure!',
        'password_confirmation' => 'password-123-Secure!',
    ]);

    expect(User::sole()->balance_in_nanodollars)->toBe(Money::fromDollars(config('billing.signup_credit_in_dollars')));
});

it('estimates from characters, not bytes', function () use ($valid) {
    $user = User::factory()
        ->withCredit(5)
        ->create();

    $this
        ->actingAs($user)
        ->post(route('generations.store'), [...$valid, 'prompt' => str_repeat('é', 400)]);

    $multibyte = Generation::sole()->estimate_max_in_nanodollars;

    Generation::query()->delete();

    $this
        ->actingAs($user)
        ->post(route('generations.store'), [...$valid, 'prompt' => str_repeat('e', 400)]);

    expect($multibyte)->toBe(Generation::sole()->estimate_max_in_nanodollars);
});

it('stops taking generations once the daily Pixelforge limit is reached', function () use ($valid) {
    config(['pixelforge.daily_generation_limit' => 1]);

    $user = User::factory()
        ->withCredit(5)
        ->create();

    Generation::factory()

        ->create();

    $this
        ->actingAs($user)
        ->post(route('generations.store'), $valid)
        ->assertSessionHasErrors('limit');

    expect(Generation::count())->toBe(1);
});

it('starts a new generation from an earlier one', function () {
    $user = User::factory()
        ->create();

    $earlier = Generation::factory()
        ->for($user)
        ->create(['status' => GenerationStatus::Failed, 'reference_images' => ['https://example.com/a.png']]);

    $this
        ->actingAs($user)
        ->get(route('generations.create', ['from' => $earlier->uuid]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('draft.prompt', $earlier->prompt)
            ->where('draft.reference_images', ['https://example.com/a.png']));
});

it('never starts from another user\'s generation', function () {
    $someoneElses = Generation::factory()
        ->create();

    $this
        ->actingAs(User::factory()->create())
        ->get(route('generations.create', ['from' => $someoneElses->uuid]))
        ->assertInertia(fn (Assert $page) => $page->where('draft', null));
});

it('limits how often a user can submit generations', function () {
    $user = User::factory()
        ->create();

    Collection::times(10, fn () => $this
        ->actingAs($user)
        ->post(route('generations.store')));

    $this
        ->actingAs($user)
        ->post(route('generations.store'))
        ->assertTooManyRequests();
});
