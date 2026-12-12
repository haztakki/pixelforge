<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Services\Reporting\PixelforgeUsage;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PixelforgeUsage */
final class PixelforgeUsageResource extends JsonResource
{
    public static function fromNullable(?PixelforgeUsage $usage): ?self
    {
        return $usage === null ? null : new self($usage);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'generation_count' => $this->generationCount,
            'cost' => Money::format($this->costInNanodollars),
            'matches' => $this->matchesOurTotals,
        ];
    }
}
