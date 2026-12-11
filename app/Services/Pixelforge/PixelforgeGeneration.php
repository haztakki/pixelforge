<?php

declare(strict_types=1);

namespace App\Services\Pixelforge;

use App\Enums\GenerationStatus;
use Carbon\CarbonInterface;
use Illuminate\Support\Fluent;

final readonly class PixelforgeGeneration
{
    /**
     * @param  array<string, int>|null  $usage
     * @param  array<string, string>|null  $rates
     */
    public function __construct(
        public ?string $id,
        public ?string $generationUuid,
        public string $reportedStatus,
        public ?array $usage,
        public ?array $rates,
        public ?string $imageUrl,
        public ?CarbonInterface $imageUrlExpiresAt,
        public ?CarbonInterface $startedAt,
        public ?CarbonInterface $completedAt,
        public ?string $errorCode,
        public ?string $errorMessage,
    ) {}

    /** @param  array<string, mixed>  $object  A generation object from the Pixelforge API. */
    public static function fromArray(array $object): self
    {
        $data = new Fluent($object);

        return new self(
            id: $data->get('id'),
            generationUuid: $data->get('metadata.generation_uuid'),
            reportedStatus: $data->string('status')->value(),
            usage: $data->get('usage'),
            rates: $data->get('rates'),
            imageUrl: $data->get('image_url'),
            imageUrlExpiresAt: $data->date('image_url_expires_at'),
            startedAt: $data->date('started_at'),
            completedAt: $data->date('completed_at'),
            errorCode: $data->get('error.code'),
            errorMessage: $data->get('error.message'),
        );
    }

    public function status(): ?GenerationStatus
    {
        return GenerationStatus::tryFrom($this->reportedStatus);
    }

    /** @phpstan-assert-if-true !null $this->usage */
    public function hasUsage(): bool
    {
        return $this->usage !== null;
    }
}
