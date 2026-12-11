<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Models\Generation;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Generation> */
final class GenerationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'user_id' => User::factory(),
            'status' => GenerationStatus::Pending,
            'prompt' => 'A dog coding on a laptop',
            'size' => ImageSize::Square,
            'quality' => ImageQuality::Medium,
            'reference_images' => [],
            'estimate_min_in_nanodollars' => 50_000_000,
            'estimate_max_in_nanodollars' => 90_000_000,
            'hold_in_nanodollars' => 0,
        ];
    }

    public function held(): static
    {
        return $this->state(fn (array $attributes) => ['hold_in_nanodollars' => $attributes['estimate_max_in_nanodollars']])
            ->afterCreating(function (Generation $generation) {
                $generation->user?->increment('held_in_nanodollars', $generation->hold_in_nanodollars);
            });
    }

    public function accepted(GenerationStatus $status = GenerationStatus::Queued): static
    {
        return $this->state(fn () => [
            'status' => $status,
            'pixelforge_id' => 'gen_'.Str::random(16),
            'submitted_at' => now(),
        ]);
    }

    public function succeeded(int $providerCostInNanodollars, CarbonImmutable $completedAt): static
    {
        return $this
            ->accepted(GenerationStatus::Succeeded)
            ->state(fn () => [
                'provider_cost_in_nanodollars' => $providerCostInNanodollars,
                'charge_in_nanodollars' => Money::withMarkup($providerCostInNanodollars, config()->integer('billing.markup_in_percent')),
                'completed_at' => $completedAt,
            ]);
    }
}
