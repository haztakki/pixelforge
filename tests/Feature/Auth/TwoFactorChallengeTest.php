<?php

declare(strict_types=1);

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());
});

it('redirects the two factor challenge to login when not authenticated', function () {
    $this
        ->get(route('two-factor.login'))
        ->assertRedirect(route('login'));
});

it('renders the two factor challenge', function () {
    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = User::factory()
        ->withTwoFactor()
        ->create();

    $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this
        ->get(route('two-factor.login'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Auth/TwoFactorChallenge'));
});
