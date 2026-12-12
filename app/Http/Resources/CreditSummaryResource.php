<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
final class CreditSummaryResource extends JsonResource
{
    /** @return array<string, string> */
    public function toArray(Request $request): array
    {
        return [
            'balance' => Money::format($this->balance_in_nanodollars),
            'held' => Money::format($this->held_in_nanodollars),
            'available_credit' => Money::format($this->availableInNanodollars()),
        ];
    }
}
