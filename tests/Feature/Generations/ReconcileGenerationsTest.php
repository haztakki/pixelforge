<?php

declare(strict_types=1);

use App\Enums\GenerationStatus;
use App\Jobs\StoreGenerationImage;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

function makeQuiet(Generation $generation, int $minutes): void
{
    Generation::query()
        ->whereKey($generation->id)
        ->update(['updated_at' => now()->subMinutes($minutes)]);
}

it('polls quiet in-flight generations and applies what Pixelforge reports', function () {
    $user = User::factory()
        ->withCredit(5)
        ->create();

    $generation = Generation::factory()
        ->for($user)
        ->accepted(GenerationStatus::Processing)
        ->held()
        ->create();

    makeQuiet($generation, 2);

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

    makeQuiet($generation, 6);

    $this
        ->artisan('generations:reconcile')
        ->assertSuccessful();

    Queue::assertPushed(SubmitGeneration::class, fn (SubmitGeneration $job) => $job->generation->is($generation));
});

it('polls a pending generation Pixelforge already accepted instead of submitting it again', function () {
    Queue::fake();

    $generation = Generation::factory()
        ->held()
        ->create(['pixelforge_id' => 'gen_paused']);

    makeQuiet($generation, 6);

    Http::fake(['*/generations/gen_paused' => Http::response(pixelforgeGeneration($generation, 'processing'))]);

    $this
        ->artisan('generations:reconcile')
        ->assertSuccessful();

    expect($generation->fresh()->status)->toBe(GenerationStatus::Processing);

    Queue::assertNothingPushed();
});

it('rejects and refunds a stuck pending generation after the retry window', function () {
    Queue::fake();

    $generation = Generation::factory()
        ->held()
        ->create(['created_at' => now()->subMinutes(20)]);

    makeQuiet($generation, 6);

    $this
        ->artisan('generations:reconcile')
        ->assertSuccessful();

    expect($generation->fresh()->status)->toBe(GenerationStatus::Rejected)
        ->and($generation->user->fresh()->held_in_nanodollars)->toBe(0);

    Queue::assertNothingPushed();
});

it('gives up on a generation Pixelforge has kept in progress for over an hour', function () {
    Http::fake(['*' => Http::response(['error' => ['code' => 'overloaded']], 503)]);

    $generation = Generation::factory()
        ->accepted(GenerationStatus::Processing)
        ->held()
        ->create(['created_at' => now()->subHours(2)]);

    $this
        ->artisan('generations:reconcile')
        ->assertSuccessful();

    expect($generation->fresh())
        ->status->toBe(GenerationStatus::Rejected)
        ->error_code->toBe('stalled')
        ->and($generation->user->fresh()->held_in_nanodollars)->toBe(0);
});

it('moves a generation to the back of the polling queue even when the poll fails', function () {
    $generation = Generation::factory()
        ->accepted(GenerationStatus::Processing)
        ->create();

    makeQuiet($generation, 2);

    Http::fake(['*/generations/'.$generation->pixelforge_id => Http::response(['error' => ['code' => 'overloaded']], 503)]);

    $this
        ->artisan('generations:reconcile')
        ->assertSuccessful();

    expect($generation->fresh()->updated_at->isAfter(now()->subSeconds(5)))->toBeTrue();
});

it('rejects and refunds a generation Pixelforge has no record of', function () {
    $generation = Generation::factory()
        ->accepted(GenerationStatus::Processing)
        ->held()
        ->create();

    makeQuiet($generation, 2);

    Http::fake(['*/generations/'.$generation->pixelforge_id => Http::response(['error' => ['code' => 'not_found', 'message' => 'No such generation']], 404)]);

    $this
        ->artisan('generations:reconcile')
        ->assertSuccessful();

    expect($generation->fresh())
        ->status->toBe(GenerationStatus::Rejected)
        ->error_code->toBe('not_found')
        ->and($generation->user->fresh()->held_in_nanodollars)->toBe(0);
});

it('stores images that never made it to our bucket while their link still works', function () {
    Queue::fake();
    Http::fake();

    config(['filesystems.generation_image_storage_disk' => 'images']);

    $missing = Generation::factory()
        ->accepted(GenerationStatus::Succeeded)
        ->create(['image_url' => 'https://pixelforge.promptedit.dev/images/a.png', 'image_url_expires_at' => now()->addHour()]);

    Generation::factory()
        ->accepted(GenerationStatus::Succeeded)
        ->create(['image_url' => 'https://pixelforge.promptedit.dev/images/b.png', 'image_url_expires_at' => now()->subHour()]);

    $givenUp = Generation::factory()
        ->accepted(GenerationStatus::Succeeded)
        ->create(['image_url' => 'https://pixelforge.promptedit.dev/images/c.png', 'image_url_expires_at' => now()->addHour()]);

    new StoreGenerationImage($givenUp)->failed();

    $this
        ->artisan('generations:reconcile')
        ->assertSuccessful();

    Queue::assertPushed(StoreGenerationImage::class, 1);
    Queue::assertPushed(StoreGenerationImage::class, fn (StoreGenerationImage $job) => $job->generation->is($missing));
});

it('frees the overlap lock within minutes, so a crashed run does not stop reconciling for a day', function () {
    $event = collect(app(Schedule::class)->events())
        ->sole(fn (Event $event) => str_contains($event->command, 'generations:reconcile'));

    expect($event->expiresAt)->toBe(5);
});
