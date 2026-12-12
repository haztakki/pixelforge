<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ChoosesImageOptions;
use App\Models\Generation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class StoreGenerationRequest extends FormRequest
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
            'prompt' => ['required', 'string', 'max:'.Generation::MAX_PROMPT_LENGTH],
            ...$this->imageOptionRules(),
            'reference_images' => ['array', 'max:'.Generation::MAX_REFERENCE_IMAGES],
            'reference_images.*' => ['string', 'url:http,https', 'max:2048', 'distinct'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reference_images.max' => 'You can add at most '.Generation::MAX_REFERENCE_IMAGES.' reference images.',
            'reference_images.*.url' => 'Each reference image must be an http(s) URL.',
            'reference_images.*.distinct' => 'This reference image is listed twice.',
        ];
    }

    public function prompt(): string
    {
        return $this->validated('prompt');
    }

    /** @return list<string> */
    public function referenceImages(): array
    {
        return array_values($this->validated('reference_images', []));
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'prompt' => $this->trimmed($this->input('prompt')),
            'reference_images' => $this->filledReferenceImages(),
        ]);
    }

    /** @return list<mixed> */
    private function filledReferenceImages(): array
    {
        $urls = array_map($this->trimmed(...), $this->array('reference_images'));

        return array_values(array_filter($urls, fn (mixed $url): bool => $url !== '' && $url !== null));
    }

    /** Only strings are trimmed, so validation reports other values instead of a cast failing. */
    private function trimmed(mixed $value): mixed
    {
        return is_string($value) ? trim($value) : $value;
    }
}
