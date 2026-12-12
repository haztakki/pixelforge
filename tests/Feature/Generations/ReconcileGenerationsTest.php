<?php

declare(strict_types=1);

use App\Enums\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

it('polls quiet in-flight generations and applies what Pixelforge reports', function () {
    $user = User::factory()
        ->withCredit(5)
        ->create();

    $generation = Generation::factory()
        ->for($user)
        ->accepted(GenerationStatus::Processing)
        ->held()
        ->create();

    Generation::whereKey($generation->id)->update(['updated_at' => now()->subMinutes(2)]);

    Http::fake(['*/generations/'.$generation->pixelforge_id => Http::response(pixelforgeGeneration($generation, 'succeeded'))]);

    $this
        ->artisan('generations:reconcile')
        ->assertSuccessful();

    expect($generation->fresh())
        ->status->toBe(GenerationStatus::Succeeded)
        ->charge_in_nanodollars->toBe(SAMPLE_CHARGE_IN_NANODOLLARS);
});

it('leaves recently updated generations alone', function () {
    Http::fake();

    Generation::factory()
        ->accepted(GenerationStatus::Processing)
        ->create();

    $this
        ->artisan('generations:reconcile')
        ->assertSuccessful();

    Http::assertNothingSent();
});

it('re-queues a pending generation whose submit job was lost', function () {
    Queue::fake();

    $generation = Generation::factory()
        ->held()
        ->create();

    Generation::whereKey($generation->id)->update(['updated_at' => now()->subMinutes(6)]);

    $this
        ->artisan('generations:reconcile')
        ->assertSuccessful();

    Queue::assertPushed(SubmitGeneration::class, fn ($job) => $job->generation->is($generation));
});

it('rejects and refunds a stuck pending generation after the retry window', function () {
    Queue::fake();

    $generation = Generation::factory()
        ->held()
        ->create(['created_at' => now()->subMinutes(20)]);

    Generation::whereKey($generation->id)->update(['updated_at' => now()->subMinutes(6)]);

    $this
        ->artisan('generations:reconcile')
        ->assertSuccessful();

    expect($generation->fresh()->status)->toBe(GenerationStatus::Rejected)
        ->and($generation->user->fresh()->held_in_nanodollars)->toBe(0);

    Queue::assertNothingPushed();
});
