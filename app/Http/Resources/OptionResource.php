<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Contracts\HasLabel;
use BackedEnum;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property BackedEnum&HasLabel $resource */
final class OptionResource extends JsonResource
{
    /** @return array{value: int|string, label: string} */
    public function toArray(Request $request): array
    {
        return [
            'value' => $this->resource->value,
            'label' => $this->resource->label(),
        ];
    }
}
