<?php

declare(strict_types=1);

namespace App\Services\Reporting;

use App\Models\Generation;
use App\Services\Pixelforge\PixelforgeUsageDay;
use Illuminate\Support\Collection;

final readonly class ProfitTotals
{
    public function __construct(
        public int $generationCount,
        public int $spendInNanodollars,
        public int $providerCostInNanodollars,
    ) {}

    /** @param  Collection<int, Generation>  $generations */
    public static function of(Collection $generations): self
    {
        return new self(
            generationCount: $generations->count(),
            spendInNanodollars: (int) $generations->sum('charge_in_nanodollars'),
            providerCostInNanodollars: (int) $generations->sum('provider_cost_in_nanodollars'),
        );
    }

    public function profitInNanodollars(): int
    {
        return $this->spendInNanodollars - $this->providerCostInNanodollars;
    }

    public function matches(PixelforgeUsageDay $pixelforge): bool
    {
        return $this->generationCount === $pixelforge->generationCount
            && $this->providerCostInNanodollars === $pixelforge->costInNanodollars;
    }
}
