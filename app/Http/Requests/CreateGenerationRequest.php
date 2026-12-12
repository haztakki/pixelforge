<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Generation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class CreateGenerationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'uuid'],
        ];
    }

    /** The user's own earlier generation to start from, for "Try again". */
    public function draft(): ?Generation
    {
        $uuid = $this->validated('from');

        if ($uuid === null) {
            return null;
        }

        return $this->user()
            ->generations()
            ->where('uuid', $uuid)
            ->first();
    }
}
