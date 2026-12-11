<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Services\Pixelforge\PixelforgeClient;
use App\Services\Pixelforge\PixelforgeException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

final class PricingRepository
{
    private const string CACHE_KEY = 'pixelforge.pricing';

    private const string LAST_GOOD_KEY = 'pixelforge.pricing.last_good';

    private const int CACHE_FOR_MINUTES = 60;

    /** While Pixelforge is down, try again this often rather than on every estimate. */
    private const int RETRY_AFTER_MINUTES = 1;

    public function __construct(private readonly PixelforgeClient $client) {}

    public function current(): Pricing
    {
        $cached = Cache::get(self::CACHE_KEY);

        return $cached === null ? $this->fetch() : Pricing::fromApi($cached);
    }

    private function fetch(): Pricing
    {
        try {
            $payload = $this->client->pricing();
            $pricing = Pricing::fromApi($payload);
        } catch (PixelforgeException|InvalidArgumentException $exception) {
            Log::warning('Pixelforge pricing unavailable, using last known prices', ['error' => $exception->getMessage()]);

            return $this->lastKnownPricing();
        }

        Cache::put(self::CACHE_KEY, $payload, now()->addMinutes(self::CACHE_FOR_MINUTES));
        Cache::forever(self::LAST_GOOD_KEY, $payload);

        return $pricing;
    }

    private function lastKnownPricing(): Pricing
    {
        $payload = Cache::get(self::LAST_GOOD_KEY) ?? config()->array('billing.fallback_price_list');

        Cache::put(self::CACHE_KEY, $payload, now()->addMinutes(self::RETRY_AFTER_MINUTES));

        return Pricing::fromApi($payload);
    }
}
