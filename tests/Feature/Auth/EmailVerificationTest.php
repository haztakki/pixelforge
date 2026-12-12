<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::emailVerification());
});

it('renders the email verification screen', function () {
    $user = User::factory()
        ->unverified()
        ->create();

    $this
        ->actingAs($user)
        ->get(route('verification.notice'))
        ->assertOk();
});

it('lets unverified users use the app', function () {
    // Deliberate: the demo must work for reviewers without mail delivery,
    // so User does not implement MustVerifyEmail.
    $user = User::factory()
        ->unverified()
        ->create();

    $this
        ->actingAs($user)
        ->get(route('appearance.edit'))
        ->assertOk();
});

it('verifies the email address', function () {
    $user = User::factory()
        ->unverified()
        ->create();

    Event::fake();

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1($user->email)],
    );

    $this
        ->actingAs($user)
        ->get($verificationUrl)
        ->assertRedirect(route('dashboard', absolute: false).'?verified=1');

    Event::assertDispatched(Verified::class);
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('does not verify the email address with an invalid hash', function () {
    $user = User::factory()
        ->unverified()
        ->create();

    Event::fake();

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1('wrong-email')],
    );

    $this
        ->actingAs($user)
        ->get($verificationUrl);

    Event::assertNotDispatched(Verified::class);
    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('does not verify the email address with an invalid user id', function () {
    $user = User::factory()
        ->unverified()
        ->create();

    Event::fake();

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => 123, 'hash' => sha1($user->email)],
    );

    $this
        ->actingAs($user)
        ->get($verificationUrl);

    Event::assertNotDispatched(Verified::class);
    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('redirects verified users from the verification prompt to the dashboard', function () {
    $user = User::factory()
        ->create();

    Event::fake();

    $this
        ->actingAs($user)
        ->get(route('verification.notice'))
        ->assertRedirect(route('dashboard', absolute: false));

    Event::assertNotDispatched(Verified::class);
});

it('redirects already verified users from the verification link without firing the event again', function () {
    $user = User::factory()
        ->create();

    Event::fake();

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1($user->email)],
    );

    $this
        ->actingAs($user)
        ->get($verificationUrl)
        ->assertRedirect(route('dashboard', absolute: false).'?verified=1');

    Event::assertNotDispatched(Verified::class);
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});
