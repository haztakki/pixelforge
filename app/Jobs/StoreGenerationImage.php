<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Generation;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\Response;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Throwable;

#[Tries(5)]
#[Backoff(10, 30, 120, 600)]
#[DeleteWhenMissingModels]
final class StoreGenerationImage implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    private const int DOWNLOAD_TIMEOUT_IN_SECONDS = 30;

    private const int MAX_IMAGE_SIZE_IN_BYTES = 25 * 1024 * 1024;

    private const string IMAGE_CONTENT_TYPE = 'image/png';

    public function __construct(public Generation $generation) {}

    /** Reconcile stops re-queueing an image once this job has given up on it. */
    public static function hasGivenUpOn(Generation $generation): bool
    {
        return Cache::has(self::givenUpKey($generation));
    }

    public function uniqueId(): string
    {
        return (string) $this->generation->id;
    }

    public function handle(): void
    {
        $disk = Generation::imageStorageDisk();
        $generation = $this->generation;

        if ($disk === null || ! $generation->needsStoredImage()) {
            return;
        }

        if (! $this->isPixelforgeUrl($generation->image_url)) {
            Log::warning('Refused to download an image from outside Pixelforge', ['generation' => $generation->uuid]);
            $this->giveUp($generation);

            return;
        }

        $response = $this->download($generation);

        $path = 'generations/'.$generation->uuid.'.png';

        if (! Storage::disk($disk)->put($path, $response->body(), ['ContentType' => self::IMAGE_CONTENT_TYPE])) {
            throw new RuntimeException('Could not store image for generation '.$generation->uuid);
        }

        $generation->update(['image_path' => $path]);
    }

    public function failed(?Throwable $exception = null): void
    {
        $this->giveUp($this->generation);
    }

    private function download(Generation $generation): Response
    {
        $response = Http::timeout(self::DOWNLOAD_TIMEOUT_IN_SECONDS)
            ->withoutRedirecting()
            ->withOptions(['on_headers' => $this->rejectLargeImages(...)])
            ->get($generation->image_url);

        if ($response->failed()) {
            throw new RuntimeException('Could not download image for generation '.$generation->uuid.': HTTP '.$response->status());
        }

        if (! $this->isPng($response)) {
            throw new RuntimeException('Pixelforge did not return a PNG for generation '.$generation->uuid);
        }

        if ($this->isTooLarge(strlen($response->body()))) {
            throw new RuntimeException('The image for generation '.$generation->uuid.' is larger than '.self::MAX_IMAGE_SIZE_IN_BYTES.' bytes');
        }

        return $response;
    }

    private function rejectLargeImages(ResponseInterface $response): void
    {
        if ($this->isTooLarge((int) $response->getHeaderLine('Content-Length'))) {
            throw new RuntimeException('The image is larger than '.self::MAX_IMAGE_SIZE_IN_BYTES.' bytes');
        }
    }

    private function isPng(Response $response): bool
    {
        return str_starts_with($response->header('Content-Type'), self::IMAGE_CONTENT_TYPE);
    }

    private function isTooLarge(int $sizeInBytes): bool
    {
        return $sizeInBytes > self::MAX_IMAGE_SIZE_IN_BYTES;
    }

    private function isPixelforgeUrl(string $url): bool
    {
        return parse_url($url, PHP_URL_SCHEME) === 'https'
            && parse_url($url, PHP_URL_HOST) === parse_url(config()->string('pixelforge.base_url'), PHP_URL_HOST);
    }

    private function giveUp(Generation $generation): void
    {
        Cache::put(self::givenUpKey($generation), true, $generation->image_url_expires_at ?? now()->addDay());
    }

    private static function givenUpKey(Generation $generation): string
    {
        return 'generations.'.$generation->id.'.image_store_given_up';
    }
}
