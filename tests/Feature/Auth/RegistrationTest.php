<?php

declare(strict_types=1);

use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());
});

it('renders the registration screen', function () {
    $this
        ->get(route('register'))
        ->assertOk();
});

it('registers new users', function () {
    $this
        ->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();
});

it('limits how many accounts one network can create', function () {
    config(['pixelforge.registrations_per_hour' => 1]);

    foreach (['first@example.com', 'second@example.com'] as $email) {
        $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => $email,
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        auth()->logout();
    }

    $this->assertDatabaseMissing('users', ['email' => 'second@example.com']);
});
