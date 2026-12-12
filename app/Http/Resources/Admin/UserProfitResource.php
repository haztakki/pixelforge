<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Services\Reporting\UserProfit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin UserProfit */
final class UserProfitResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'user' => $this->user?->toResource(),
            'totals' => new ProfitTotalsResource($this->totals),
        ];
    }
}
