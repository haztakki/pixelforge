<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Services\Reporting\ProfitReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ProfitReport */
final class ProfitReportResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'days' => ProfitReportDayResource::collection($this->days),
            'totals' => new ProfitTotalsResource($this->totals),
            'pixelforge' => PixelforgeUsageResource::fromNullable($this->pixelforge),
            'usage_error' => $this->pixelforgeUnavailable()
                ? 'Could not load the usage figures from Pixelforge, so the totals are not checked against them.'
                : null,
        ];
    }
}
