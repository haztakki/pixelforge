<?php

declare(strict_types=1);

namespace App\Services\Reporting;

use App\Services\Pixelforge\PixelforgeUsageDay;

final readonly class PixelforgeUsage
{
    public function __construct(
        public int $generationCount,
        public int $costInNanodollars,
        public bool $matchesOurTotals,
    ) {}

    public static function compare(PixelforgeUsageDay $theirs, ProfitTotals $ours): self
    {
        return new self(
            generationCount: $theirs->generationCount,
            costInNanodollars: $theirs->costInNanodollars,
            matchesOurTotals: $ours->matches($theirs),
        );
    }
}
