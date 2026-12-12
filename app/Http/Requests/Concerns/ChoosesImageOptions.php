<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use Illuminate\Validation\Rule;

trait ChoosesImageOptions
{
    public function size(): ImageSize
    {
        return $this->enum('size', ImageSize::class);
    }

    public function quality(): ImageQuality
    {
        return $this->enum('quality', ImageQuality::class);
    }

    /** @return array<string, list<mixed>> */
    private function imageOptionRules(): array
    {
        return [
            'size' => ['required', Rule::enum(ImageSize::class)],
            'quality' => ['required', Rule::enum(ImageQuality::class)],
        ];
    }
}
