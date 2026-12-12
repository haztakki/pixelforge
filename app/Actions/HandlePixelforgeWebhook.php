<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\WebhookOutcome;
use App\Http\Requests\PixelforgeWebhookRequest;
use App\Models\Generation;
use App\Models\WebhookEvent;
use App\Services\Pixelforge\PixelforgeGeneration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class HandlePixelforgeWebhook
{
    public function __construct(private readonly ApplyGenerationUpdate $applyUpdate) {}

    public function handle(PixelforgeWebhookRequest $webhook): WebhookOutcome
    {
        return DB::transaction(function () use ($webhook): WebhookOutcome {
            if (! $this->recordIfFirstDelivery($webhook)) {
                return WebhookOutcome::Duplicate;
            }

            $remote = $webhook->generation();

            if (! $webhook->isGenerationEvent() || $remote === null) {
                return WebhookOutcome::Ignored;
            }

            $generation = $this->findGeneration($remote);

            if ($generation === null) {
                Log::warning('Pixelforge webhook for an unknown generation', ['event_id' => $webhook->eventId()]);

                return WebhookOutcome::UnknownGeneration;
            }

            $this->applyUpdate->handle($generation, $remote);

            return WebhookOutcome::Processed;
        });
    }

    private function recordIfFirstDelivery(PixelforgeWebhookRequest $webhook): bool
    {
        return WebhookEvent::query()
            ->insertOrIgnore([
                'id' => $webhook->eventId(),
                'type' => $webhook->eventType(),
                'pixelforge_generation_id' => $webhook->generation()?->id,
                'payload' => json_encode($webhook->payload()),
                'delivery_attempt' => $webhook->deliveryAttempt(),
                'created_at' => now(),
            ]) === 1;
    }

    private function findGeneration(PixelforgeGeneration $remote): ?Generation
    {
        if ($remote->id === null && $remote->generationUuid === null) {
            return null;
        }

        return Generation::query()
            ->identifiedBy($remote->id, $remote->generationUuid)
            ->first();
    }
}
