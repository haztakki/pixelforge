<?php

declare(strict_types=1);

use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Services\Billing\CostCalculator;
use App\Services\Billing\Pricing;

beforeEach(function () {
    $this->calculator = new CostCalculator(markupInPercent: 25);
    $this->pricing = Pricing::fromApi(config('billing.fallback_price_list'));
});

it('reproduces the maximum-cost example from the Pixelforge docs exactly', function () {
    $estimate = $this->calculator->estimate($this->pricing, 400, ImageSize::Landscape, ImageQuality::High, 2);

    expect($estimate->tokens['input_text_tokens'])->toBe(['min' => 85, 'max' => 115])
        ->and($estimate->providerMaxInNanodollars)->toBe(373_875_000)
        ->and($estimate->chargeMaxInNanodollars)->toBe(467_343_750);
});

it('computes the lower bound from the minimum reasoning and text tokens', function () {
    $estimate = $this->calculator->estimate($this->pricing, 400, ImageSize::Square, ImageQuality::Low, 0);

    expect($estimate->providerMinInNanodollars)->toBe(85 * 5_000 + 280 * 40_000);
});

it('prices a finished generation from its own usage and rates', function () {
    $usage = [
        'input_text_tokens' => 23,
        'input_image_tokens' => 765,
        'output_tokens' => 1100,
        'reasoning_tokens' => 1234,
        'total_tokens' => 3122,
    ];

    $rates = config('billing.fallback_price_list.rates');

    $costInNanodollars = $this->calculator->actualProviderCostInNanodollars($usage, $rates);

    expect($costInNanodollars)->toBe(67_190_000)
        ->and($this->calculator->chargeInNanodollars($costInNanodollars))->toBe(83_987_500);
});

it('ignores total_tokens rather than double counting it', function () {
    $costInNanodollars = $this->calculator->actualProviderCostInNanodollars(
        ['output_tokens' => 1, 'total_tokens' => 1_000_000],
        config('billing.fallback_price_list.rates'),
    );

    expect($costInNanodollars)->toBe(40_000);
});
