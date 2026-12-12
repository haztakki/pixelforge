<?php

declare(strict_types=1);

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('shows its own error page in production rather than Laravel\'s', function () {
    app()->detectEnvironment(fn () => 'production');

    $user = User::factory()
        ->create();

    $this
        ->actingAs($user)
        ->get(route('admin.profit-report'))
        ->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Error')
            ->where('status', 403));
});

it('leaves JSON errors as JSON', function () {
    app()->detectEnvironment(fn () => 'production');

    $user = User::factory()
        ->create();

    $this
        ->actingAs($user)
        ->getJson(route('admin.profit-report'))
        ->assertForbidden()
        ->assertJsonStructure(['message']);
});
