<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Generation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Generation */
final class GenerationDraftResource extends JsonResource
{
    /** @return array{prompt: string, size: string, quality: string, reference_images: list<string>} */
    public function toArray(Request $request): array
    {
        return [
            'prompt' => $this->prompt,
            'size' => $this->size->value,
            'quality' => $this->quality->value,
            'reference_images' => $this->reference_images,
        ];
    }
}
