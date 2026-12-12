<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Generation;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Generation */
final class GenerationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'status' => $this->status->value,
            'is_terminal' => $this->isTerminal(),
            'is_succeeded' => $this->isSucceeded(),
            'can_try_again' => $this->canTryAgain(),
            'waiting_reason' => $this->waiting_reason?->value,
            'prompt' => $this->prompt,
            'size' => $this->size->value,
            'quality' => $this->quality->value,
            'estimate_min' => Money::format($this->estimate_min_in_nanodollars),
            'estimate_max' => Money::format($this->estimate_max_in_nanodollars),
            'charge' => $this->when($this->isCharged(), fn (): string => Money::format($this->charge_in_nanodollars), null),
            'image_url' => $this->displayImageUrl(),
            'image_expired' => $this->hasExpiredImage(),
            'error_message' => $this->error_message,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
