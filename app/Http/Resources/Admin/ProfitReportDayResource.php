<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Services\Reporting\ProfitReportDay;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ProfitReportDay */
final class ProfitReportDayResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'date' => $this->date->toDateString(),
            'totals' => new ProfitTotalsResource($this->totals),
            'pixelforge' => PixelforgeUsageResource::fromNullable($this->pixelforge),
            'users' => UserProfitResource::collection($this->users),
        ];
    }
}
