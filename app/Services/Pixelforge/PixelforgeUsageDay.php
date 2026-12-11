<?php

declare(strict_types=1);

namespace App\Services\Pixelforge;

final readonly class PixelforgeUsageDay
{
    public function __construct(
        public int $generationCount,
        public int $costInNanodollars,
    ) {}
}
