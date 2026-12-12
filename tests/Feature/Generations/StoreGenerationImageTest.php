<?php

declare(strict_types=1);

use App\Actions\ApplyGenerationUpdate;
use App\Enums\GenerationStatus;
use App\Jobs\StoreGenerationImage;
use App\Models\Generation;
use App\Services\Pixelforge\PixelforgeGeneration;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    config(['filesystems.generation_image_storage_disk' => 'images']);

    Storage::fake('images');
});

function succeededGeneration(array $attributes = []): Generation
{
    return Generation::factory()
        ->accepted(GenerationStatus::Succeeded)
        ->create([
            'image_url' => 'https://pixelforge.promptedit.dev/images/abc.png?sig=1',
            'image_url_expires_at' => now()->addDay(),
            ...$attributes,
        ]);
}

it('copies the finished image into our storage', function () {
    Http::fake(['pixelforge.promptedit.dev/images/*' => Http::response('PNGDATA', 200, ['Content-Type' => 'image/png'])]);

    $generation = succeededGeneration();

    new StoreGenerationImage($generation)->handle();

    expect($generation->fresh()->image_path)->toBe('generations/'.$generation->uuid.'.png');

    Storage::disk('images')->assertExists('generations/'.$generation->uuid.'.png');
});

it('throws so the queue retries when the download fails', function () {
    Http::fake(['*' => Http::response('', 502)]);

    new StoreGenerationImage(succeededGeneration())->handle();
})
    ->throws(RuntimeException::class);

it('does nothing when storage is not configured or the link already expired', function () {
    Http::fake();

    config(['filesystems.generation_image_storage_disk' => null]);

    new StoreGenerationImage(succeededGeneration())->handle();

    config(['filesystems.generation_image_storage_disk' => 'images']);

    new StoreGenerationImage(succeededGeneration(['image_url_expires_at' => now()->subMinute()]))->handle();

    Http::assertNothingSent();
});

it('is queued when a generation succeeds', function () {
    Queue::fake();

    $generation = Generation::factory()
        ->accepted()
        ->held()
        ->create();

    app(ApplyGenerationUpdate::class)->handle($generation, PixelforgeGeneration::fromArray(pixelforgeGeneration($generation, 'succeeded')));

    Queue::assertPushed(StoreGenerationImage::class);
});

it('only downloads images from Pixelforge', function () {
    Http::fake();

    new StoreGenerationImage(succeededGeneration(['image_url' => 'http://169.254.169.254/latest/meta-data']))->handle();

    Http::assertNothingSent();
    Storage::disk('images')->assertDirectoryEmpty('generations');
});

it('refuses a download that is not a PNG', function () {
    Http::fake(['pixelforge.promptedit.dev/images/*' => Http::response('<html></html>', 200, ['Content-Type' => 'text/html'])]);

    new StoreGenerationImage(succeededGeneration())->handle();
})
    ->throws(RuntimeException::class, 'did not return a PNG');

it('refuses an image larger than 25 MB', function () {
    Http::fake(['pixelforge.promptedit.dev/images/*' => Http::response(str_repeat('x', 25 * 1024 * 1024 + 1), 200, ['Content-Type' => 'image/png'])]);

    new StoreGenerationImage(succeededGeneration())->handle();
})
    ->throws(RuntimeException::class, 'larger than');

it('stops trying an image once the job has given up on it', function () {
    $generation = succeededGeneration();

    new StoreGenerationImage($generation)->failed();

    expect(StoreGenerationImage::hasGivenUpOn($generation))->toBeTrue();
});
