<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Exceptions\GenerationLimitReachedException;
use App\Exceptions\InsufficientCreditsException;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use App\Services\Billing\CostCalculator;
use App\Services\Billing\PricingRepository;
use App\Services\Billing\Wallet;
use Illuminate\Container\Attributes\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CreateGeneration
{
    public function __construct(
        private readonly PricingRepository $pricingRepository,
        private readonly CostCalculator $calculator,
        private readonly Wallet $wallet,
        #[Config('pixelforge.daily_generation_limit')] private readonly int $dailyGenerationLimit,
    ) {}

    /**
     * @param  list<string>  $referenceImages
     *
     * @throws GenerationLimitReachedException
     * @throws InsufficientCreditsException
     */
    public function handle(User $user, string $prompt, ImageSize $size, ImageQuality $quality, array $referenceImages): Generation
    {
        if ($this->reachedDailyLimit()) {
            throw new GenerationLimitReachedException;
        }

        $estimate = $this->calculator->estimate(
            $this->pricingRepository->current(),
            mb_strlen($prompt),
            $size,
            $quality,
            count($referenceImages),
        );

        $generation = DB::transaction(function () use ($user, $prompt, $size, $quality, $referenceImages, $estimate) {
            $this->wallet->hold($user, $estimate->chargeMaxInNanodollars);

            return $user->generations()
                ->create([
                    'uuid' => (string) Str::uuid(),
                    'status' => GenerationStatus::Pending,
                    'prompt' => $prompt,
                    'size' => $size,
                    'quality' => $quality,
                    'reference_images' => $referenceImages,
                    'estimate_min_in_nanodollars' => $estimate->chargeMinInNanodollars,
                    'estimate_max_in_nanodollars' => $estimate->chargeMaxInNanodollars,
                    'hold_in_nanodollars' => $estimate->chargeMaxInNanodollars,
                ]);
        });

        SubmitGeneration::dispatch($generation);

        return $generation;
    }

    /** Pixelforge counts generations per account and UTC day, across all our users. */
    private function reachedDailyLimit(): bool
    {
        $generationCount = Generation::query()
            ->createdSince(now('UTC')->startOfDay())
            ->count();

        return $generationCount >= $this->dailyGenerationLimit;
    }
}
