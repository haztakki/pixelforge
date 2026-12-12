<?php

declare(strict_types=1);

namespace App\Services\Reporting;

use Illuminate\Support\Collection;

final readonly class ProfitReport
{
    /** @param  Collection<int, ProfitReportDay>  $days  Newest first. */
    public function __construct(
        public Collection $days,
        public ProfitTotals $totals,
        public ?PixelforgeUsage $pixelforge,
    ) {}

    public function pixelforgeUnavailable(): bool
    {
        return $this->pixelforge === null;
    }
}
