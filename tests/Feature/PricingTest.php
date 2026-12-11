<?php

declare(strict_types=1);

use App\Services\Billing\PricingRepository;
use App\Support\Money;
use Illuminate\Support\Facades\Http;

it('waits a minute before asking Pixelforge again after falling back to the last known prices', function () {
    Http::fakeSequence('*/v1/pricing')
        ->push(['error' => ['code' => 'overloaded', 'message' => 'Overloaded']], 503)
        ->push(['object' => 'pricing', ...config('billing.fallback_price_list')]);

    $repository = app(PricingRepository::class);

    $repository->current();
    $repository->current();

    Http::assertSentCount(1);

    $this->travel(2)->minutes();

    $repository->current();
    $repository->current();

    Http::assertSentCount(2);
});

it('falls back rather than caching a price list that is missing rates', function () {
    Http::fake(['*/v1/pricing' => Http::response(['object' => 'pricing', 'rates' => []])]);

    $pricing = app(PricingRepository::class)->current();

    expect($pricing->ratesInNanodollarsPerMillionTokens['output_tokens'])->toBe(Money::fromDecimal('40.00'));
});
