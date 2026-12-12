<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Services\Billing\Estimate;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Estimate */
final class EstimateResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $user = $request->user();

        return [
            'charge_min' => Money::format($this->chargeMinInNanodollars),
            'charge_max' => Money::format($this->chargeMaxInNanodollars),
            'available_credit' => Money::format($user->availableInNanodollars()),
            'affordable' => $user->canAfford($this->chargeMaxInNanodollars),
        ];
    }
}
