<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ChoosesImageOptions;
use App\Models\Generation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class EstimateGenerationRequest extends FormRequest
{
    use ChoosesImageOptions;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'prompt_length' => ['required', 'integer', 'min:0', 'max:'.Generation::MAX_PROMPT_LENGTH],
            ...$this->imageOptionRules(),
            'reference_image_count' => ['required', 'integer', 'min:0', 'max:'.Generation::MAX_REFERENCE_IMAGES],
        ];
    }

    public function promptLength(): int
    {
        return $this->integer('prompt_length');
    }

    public function referenceImageCount(): int
    {
        return $this->integer('reference_image_count');
    }
}
