<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Support\Money;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

final readonly class Pricing
{
    /**
     * @param  array<string, int>  $ratesInNanodollarsPerMillionTokens  keyed by token kind, nanodollars per 1M tokens
     * @param  array<string, array<string, int>>  $outputTokens  [quality][size] => tokens
     * @param  array<string, array{min: int, max: int}>  $reasoningTokens  [quality] => range
     */
    public function __construct(
        public array $ratesInNanodollarsPerMillionTokens,
        public int $charactersPerTextToken,
        public float $textTokenVariance,
        public int $tokensPerReferenceImage,
        private array $outputTokens,
        private array $reasoningTokens,
    ) {}

    public function outputTokens(ImageQuality $quality, ImageSize $size): int
    {
        return $this->outputTokens[$quality->value][$size->value];
    }

    /** @return array{min: int, max: int} */
    public function reasoningTokens(ImageQuality $quality): array
    {
        return $this->reasoningTokens[$quality->value];
    }

    /**
     * @param  array<string, mixed>  $payload  The /v1/pricing response.
     *
     * @throws InvalidArgumentException when the price list is incomplete
     */
    public static function fromApi(array $payload): self
    {
        $validator = Validator::make($payload, self::rules());

        if ($validator->fails()) {
            throw new InvalidArgumentException('Incomplete price list: '.$validator->errors()->first());
        }

        $tokens = $payload['tokens'];

        return new self(
            ratesInNanodollarsPerMillionTokens: array_map(Money::fromDecimal(...), $payload['rates']),
            charactersPerTextToken: (int) $tokens['characters_per_text_token'],
            textTokenVariance: (float) $tokens['text_token_variance'],
            tokensPerReferenceImage: (int) $tokens['per_reference_image'],
            outputTokens: $tokens['output'],
            reasoningTokens: $tokens['reasoning'],
        );
    }

    /** @return array<string, list<string>> */
    private static function rules(): array
    {
        $rules = [
            'rates' => ['required', 'array'],
            'rates.*' => ['required', 'string', 'regex:/^\\d+(\\.\\d{1,9})?$/'],
            'tokens.characters_per_text_token' => ['required', 'integer', 'min:1'],
            'tokens.text_token_variance' => ['required', 'numeric', 'min:0'],
            'tokens.per_reference_image' => ['required', 'integer', 'min:0'],
        ];

        foreach (ImageQuality::cases() as $quality) {
            foreach (ImageSize::cases() as $size) {
                $rules['tokens.output.'.$quality->value.'.'.$size->value] = ['required', 'integer', 'min:0'];
            }

            $rules['tokens.reasoning.'.$quality->value.'.min'] = ['required', 'integer', 'min:0'];
            $rules['tokens.reasoning.'.$quality->value.'.max'] = ['required', 'integer', 'min:0'];
        }

        return $rules;
    }
}
