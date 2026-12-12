<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Services\Reporting\ProfitTotals;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ProfitTotals */
final class ProfitTotalsResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'generation_count' => $this->generationCount,
            'spend' => Money::format($this->spendInNanodollars),
            'provider_cost' => Money::format($this->providerCostInNanodollars),
            'profit' => Money::format($this->profitInNanodollars()),
        ];
    }
}
