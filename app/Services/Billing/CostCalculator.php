<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Support\Money;
use Illuminate\Container\Attributes\Config;
use Illuminate\Container\Attributes\Singleton;

#[Singleton]
final class CostCalculator
{
    private const int TOKENS_PER_MILLION = 1_000_000;

    public function __construct(
        #[Config('billing.markup_in_percent')] private readonly int $markupInPercent,
    ) {}

    public function estimate(Pricing $pricing, int $promptLength, ImageSize $size, ImageQuality $quality, int $referenceImageCount): Estimate
    {
        $tokens = [
            'input_text_tokens' => $this->textTokenRange($pricing, $promptLength),
            'input_image_tokens' => $this->exactly($referenceImageCount * $pricing->tokensPerReferenceImage),
            'output_tokens' => $this->exactly($pricing->outputTokens($quality, $size)),
            'reasoning_tokens' => $pricing->reasoningTokens($quality),
        ];

        $providerMinInNanodollars = $this->providerCostInNanodollars($this->tokensAt($tokens, 'min'), $pricing->ratesInNanodollarsPerMillionTokens);
        $providerMaxInNanodollars = $this->providerCostInNanodollars($this->tokensAt($tokens, 'max'), $pricing->ratesInNanodollarsPerMillionTokens);

        return new Estimate(
            tokens: $tokens,
            providerMinInNanodollars: $providerMinInNanodollars,
            providerMaxInNanodollars: $providerMaxInNanodollars,
            chargeMinInNanodollars: $this->chargeInNanodollars($providerMinInNanodollars),
            chargeMaxInNanodollars: $this->chargeInNanodollars($providerMaxInNanodollars),
        );
    }

    /**
     * @param  array<string, int>  $usage
     * @param  array<string, string>  $rates  decimal strings, USD per 1M tokens
     */
    public function actualProviderCostInNanodollars(array $usage, array $rates): int
    {
        return $this->providerCostInNanodollars($usage, array_map(Money::fromDecimal(...), $rates));
    }

    public function markupInPercent(): int
    {
        return $this->markupInPercent;
    }

    public function chargeInNanodollars(int $providerCostInNanodollars): int
    {
        return Money::withMarkup($providerCostInNanodollars, $this->markupInPercent);
    }

    /** @return array{min: int, max: int} */
    private function textTokenRange(Pricing $pricing, int $promptLength): array
    {
        $tokens = (int) ceil($promptLength / $pricing->charactersPerTextToken);
        $variance = $tokens * $pricing->textTokenVariance;

        return [
            'min' => (int) floor($tokens - $variance),
            'max' => (int) ceil($tokens + $variance),
        ];
    }

    /** @return array{min: int, max: int} */
    private function exactly(int $tokens): array
    {
        return ['min' => $tokens, 'max' => $tokens];
    }

    /**
     * @param  array<string, array{min: int, max: int}>  $tokenRanges
     * @param  'min'|'max'  $end
     * @return array<string, int>
     */
    private function tokensAt(array $tokenRanges, string $end): array
    {
        return array_map(fn (array $range): int => $range[$end], $tokenRanges);
    }

    /**
     * @param  array<string, int>  $tokens
     * @param  array<string, int>  $ratesInNanodollarsPerMillionTokens
     */
    private function providerCostInNanodollars(array $tokens, array $ratesInNanodollarsPerMillionTokens): int
    {
        $costInMillionthsOfANanodollar = 0;

        foreach ($ratesInNanodollarsPerMillionTokens as $kind => $rateInNanodollarsPerMillionTokens) {
            $costInMillionthsOfANanodollar += ($tokens[$kind] ?? 0) * $rateInNanodollarsPerMillionTokens;
        }

        return Money::divideRoundingUp($costInMillionthsOfANanodollar, self::TOKENS_PER_MILLION);
    }
}
