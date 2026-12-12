<?php

declare(strict_types=1);

use App\Actions\ApplyGenerationUpdate;
use App\Actions\DeleteAccount;
use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use App\Services\Pixelforge\PixelforgeGeneration;

it('rejects generations not yet sent to Pixelforge', function () {
    $user = User::factory()
        ->withCredit(5)
        ->create();

    $pending = Generation::factory()
        ->for($user)
        ->held()
        ->create();

    app(DeleteAccount::class)->handle($user);

    expect($pending->fresh())
        ->status->toBe(GenerationStatus::Rejected)
        ->user_id->toBeNull()
        ->and(User::find($user->id))->toBeNull();
});

it('records the cost but no spend when a deleted account\'s generation finishes', function () {
    $user = User::factory()
        ->withCredit(5)
        ->create();

    $generation = Generation::factory()
        ->for($user)
        ->accepted()
        ->held()
        ->create();

    app(DeleteAccount::class)->handle($user);

    app(ApplyGenerationUpdate::class)->handle(
        $generation->fresh(),
        PixelforgeGeneration::fromArray(pixelforgeGeneration($generation, 'succeeded')),
    );

    expect($generation->fresh())
        ->status->toBe(GenerationStatus::Succeeded)
        ->provider_cost_in_nanodollars->toBe(SAMPLE_PROVIDER_COST_IN_NANODOLLARS)
        ->charge_in_nanodollars->toBe(0);
});
