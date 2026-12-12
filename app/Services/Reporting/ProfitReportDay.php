<?php

declare(strict_types=1);

namespace App\Services\Reporting;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final readonly class ProfitReportDay
{
    /** @param  Collection<int, UserProfit>  $users */
    public function __construct(
        public CarbonImmutable $date,
        public ProfitTotals $totals,
        public ?PixelforgeUsage $pixelforge,
        public Collection $users,
    ) {}
}
