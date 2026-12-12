<?php

declare(strict_types=1);

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('shares only the user fields the pages need', function () {
    $user = User::factory()
        ->create();

    $this
        ->actingAs($user)
        ->get(route('credits.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.user', [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_admin' => false,
            ]));
});
