<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\GenerationStatus;
use App\Enums\PixelforgeErrorCode;
use App\Jobs\StoreGenerationImage;
use App\Models\Generation;
use App\Services\Billing\CostCalculator;
use App\Services\Billing\Wallet;
use App\Services\Pixelforge\PixelforgeGeneration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

final class ApplyGenerationUpdate
{
    public function __construct(
        private readonly CostCalculator $calculator,
        private readonly Wallet $wallet,
    ) {}

    public function handle(Generation $generation, PixelforgeGeneration $remote): Generation
    {
        return DB::transaction(function () use ($generation, $remote): Generation {
            $generation = $generation->freshForUpdate();
            $generation->pixelforge_id ??= $remote->id;
            $incoming = $remote->status();

            if ($incoming === null) {
                Log::warning('Ignored a Pixelforge update with an unknown status', [
                    'generation' => $generation->uuid,
                    'status' => $remote->reportedStatus,
                ]);
            }

            if ($incoming === null || ! $generation->status->canChangeTo($incoming)) {
                $generation->save();

                return $generation;
            }

            $generation->fill([
                'status' => $incoming,
                'waiting_reason' => null,
                'rates' => $remote->rates ?? $generation->rates,
                'started_at' => $remote->startedAt ?? $generation->started_at,
                'completed_at' => $remote->completedAt ?? $generation->completed_at,
            ]);

            match ($incoming) {
                GenerationStatus::Succeeded => $this->succeed($generation, $remote),
                GenerationStatus::Failed => $this->fail($generation, $remote),
                default => null,
            };

            $generation->save();

            return $generation;
        });
    }

    private function succeed(Generation $generation, PixelforgeGeneration $remote): void
    {
        if (! $remote->hasUsage() || ! $generation->hasRates()) {
            throw new RuntimeException('Pixelforge reported generation '.$generation->uuid.' as succeeded without its usage or rates');
        }

        $providerCostInNanodollars = $this->calculator->actualProviderCostInNanodollars($remote->usage, $generation->rates);
        $chargeInNanodollars = $this->chargeInNanodollars($generation, $providerCostInNanodollars);

        $generation->fill([
            'usage' => $remote->usage,
            'provider_cost_in_nanodollars' => $providerCostInNanodollars,
            'charge_in_nanodollars' => $chargeInNanodollars,
            'image_url' => $remote->imageUrl,
            'image_url_expires_at' => $remote->imageUrlExpiresAt,
            'error_code' => null,
            'error_message' => null,
            'completed_at' => $generation->completed_at ?? now(),
        ]);

        $this->wallet->settle($generation, $chargeInNanodollars);

        StoreGenerationImage::dispatch($generation)
            ->afterCommit();
    }

    /**
     * Users never pay more than the maximum they were shown and held. After a rejection
     * the hold is zero, so a late success stays free, as we told them. A deleted account
     * pays nothing, so the report doesn't count it as spend.
     */
    private function chargeInNanodollars(Generation $generation, int $providerCostInNanodollars): int
    {
        if (! $generation->hasUser()) {
            return 0;
        }

        $chargeInNanodollars = $this->calculator->chargeInNanodollars($providerCostInNanodollars);

        if ($chargeInNanodollars > $generation->hold_in_nanodollars) {
            Log::warning('Charged a generation its hold, not its full cost', [
                'generation' => $generation->uuid,
                'charge_in_nanodollars' => $chargeInNanodollars,
                'hold_in_nanodollars' => $generation->hold_in_nanodollars,
            ]);

            return $generation->hold_in_nanodollars;
        }

        return $chargeInNanodollars;
    }

    private function fail(Generation $generation, PixelforgeGeneration $remote): void
    {
        $generation->fill([
            'error_code' => $remote->errorCode ?? PixelforgeErrorCode::GenerationFailed->value,
            'error_message' => $remote->errorMessage ?? 'The generation failed.',
            'provider_cost_in_nanodollars' => 0,
            'charge_in_nanodollars' => 0,
            'completed_at' => $generation->completed_at ?? now(),
        ]);

        $this->wallet->release($generation);
    }
}
