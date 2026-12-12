<?php

declare(strict_types=1);

use App\Enums\LedgerEntryType;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;

it('shows the balance and recent ledger entries', function () {
    $user = User::factory()
        ->withCredit(10)
        ->create();

    $this
        ->actingAs($user)
        ->get(route('credits.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Credits/Index')
            ->where('credit.balance', '$10.00')
            ->has('entries', 1));
});

it('adds a credit pack to the balance and the ledger', function () {
    $user = User::factory()
        ->create();

    $this
        ->actingAs($user)
        ->post(route('credits.store'), ['amount_in_dollars' => 10])
        ->assertRedirect();

    expect($user->fresh()->balance_in_nanodollars)->toBe(Money::fromDollars(10))
        ->and($user->ledgerEntries()->sole())
        ->type->toBe(LedgerEntryType::Purchase)
        ->amount_in_nanodollars->toBe(Money::fromDollars(10));
});

it('only sells the configured credit packs', function () {
    $this
        ->actingAs(User::factory()->create())
        ->post(route('credits.store'), ['amount_in_dollars' => 7])
        ->assertSessionHasErrors('amount_in_dollars');
});

it('limits how many credits a user can buy in a day', function () {
    $user = User::factory()
        ->create();

    foreach ([25, 25] as $amountInDollars) {
        $this
            ->actingAs($user)
            ->post(route('credits.store'), ['amount_in_dollars' => $amountInDollars])
            ->assertSessionHasNoErrors();
    }

    $this
        ->actingAs($user)
        ->post(route('credits.store'), ['amount_in_dollars' => 5])
        ->assertSessionHasErrors(['amount_in_dollars' => 'You can buy up to $50 of credits a day.']);

    expect($user->fresh()->balance_in_nanodollars)->toBe(Money::fromDollars(50));
});

it('does not count credit we gave away against the daily limit', function () {
    $user = User::factory()
        ->withCredit(50)
        ->create();

    $this
        ->actingAs($user)
        ->post(route('credits.store'), ['amount_in_dollars' => 25])
        ->assertSessionHasNoErrors();
});

it('limits how often a user can buy credits', function () {
    $user = User::factory()
        ->create();

    Collection::times(5, fn () => $this
        ->actingAs($user)
        ->post(route('credits.store'), ['amount_in_dollars' => 7]));

    $this
        ->actingAs($user)
        ->post(route('credits.store'), ['amount_in_dollars' => 7])
        ->assertTooManyRequests();
});

it('says so in a toast when the page asks too often', function () {
    $user = User::factory()
        ->create();

    Collection::times(5, fn () => $this
        ->actingAs($user)
        ->post(route('credits.store'), ['amount_in_dollars' => 7]));

    $this
        ->actingAs($user)
        ->from(route('credits.index'))
        ->withHeader('X-Inertia', 'true')
        ->post(route('credits.store'), ['amount_in_dollars' => 7])
        ->assertRedirect(route('credits.index'))
        ->assertInertiaFlash('toast.type', 'error');
});
