<?php

declare(strict_types=1);

use App\Models\Generation;
use Illuminate\Support\Str;

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function pixelforgeGeneration(Generation $generation, string $status, array $overrides = []): array
{
    $succeeded = $status === 'succeeded';
    $terminal = in_array($status, ['succeeded', 'failed'], true);

    return array_replace([
        'id' => $generation->pixelforge_id ?? 'gen_'.Str::random(16),
        'object' => 'generation',
        'status' => $status,
        'prompt' => $generation->prompt,
        'size' => $generation->size->value,
        'quality' => $generation->quality->value,
        'reference_images' => $generation->reference_images,
        'metadata' => ['generation_uuid' => $generation->uuid],
        'image_url' => $succeeded ? 'https://pixelforge.promptedit.dev/images/x.png?sig=abc' : null,
        'image_url_expires_at' => $succeeded ? '2026-12-12T10:00:30Z' : null,
        'usage' => $succeeded ? [
            'input_text_tokens' => 6,
            'input_image_tokens' => 0,
            'output_tokens' => 1100,
            'reasoning_tokens' => 800,
            'total_tokens' => 1906,
        ] : null,
        'rates' => [
            'input_text_tokens' => '5.00',
            'input_image_tokens' => '10.00',
            'output_tokens' => '40.00',
            'reasoning_tokens' => '12.50',
        ],
        'error' => $status === 'failed' ? ['code' => 'generation_failed', 'message' => 'The model could not produce an image.'] : null,
        'created_at' => '2026-12-11T10:00:00Z',
        'started_at' => $status === 'queued' ? null : '2026-12-11T10:00:05Z',
        'completed_at' => $terminal ? '2026-12-11T10:00:30Z' : null,
    ], $overrides);
}

const SAMPLE_PROVIDER_COST_IN_NANODOLLARS = 54_030_000;

const SAMPLE_CHARGE_IN_NANODOLLARS = 67_537_500;
