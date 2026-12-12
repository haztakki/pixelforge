<?php

declare(strict_types=1);

use App\Models\User;

it('seeds the local admin only in local development', function () {
    $this->seed();

    expect(User::count())->toBe(0);

    app()->detectEnvironment(fn (): string => 'local');

    $this->seed();

    expect(User::sole())
        ->email->toBe('test@example.com')
        ->is_admin->toBeTrue();
});
