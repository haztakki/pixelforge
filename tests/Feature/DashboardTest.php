<?php

declare(strict_types=1);

use App\Models\User;

it('sends the home page to the dashboard', function () {
    $this
        ->get(route('home'))
        ->assertRedirect(route('dashboard'));
});

it('redirects guests to the login page', function () {
    $this
        ->get(route('dashboard'))
        ->assertRedirect(route('login'));
});

it('sends signed-in users from the dashboard to the generate page', function () {
    $this
        ->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertRedirect(route('generations.create'));
});
