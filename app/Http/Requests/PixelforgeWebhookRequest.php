<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\Pixelforge\PixelforgeGeneration;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Symfony\Component\HttpFoundation\Response;

final class PixelforgeWebhookRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'id' => ['required', 'string'],
            'type' => ['required', 'string'],
            'data.object' => ['nullable', 'array'],
        ];
    }

    public function eventId(): string
    {
        return $this->validated('id');
    }

    public function eventType(): string
    {
        return $this->validated('type');
    }

    public function isGenerationEvent(): bool
    {
        return str_starts_with($this->eventType(), 'generation.');
    }

    public function generation(): ?PixelforgeGeneration
    {
        return once(function (): ?PixelforgeGeneration {
            $object = $this->validated('data.object');

            return $object === null ? null : PixelforgeGeneration::fromArray($object);
        });
    }

    public function deliveryAttempt(): ?int
    {
        $attempt = $this->header('Pixelforge-Delivery-Attempt');

        return is_numeric($attempt) ? (int) $attempt : null;
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return $this->json()->all();
    }

    protected function failedValidation(Validator $validator): never
    {
        throw new HttpResponseException(response()->json(['error' => 'malformed_payload'], Response::HTTP_BAD_REQUEST));
    }
}
