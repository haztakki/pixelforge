<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;

/**
 * @property string $id
 * @property string $type
 * @property string|null $pixelforge_generation_id
 * @property array<string, mixed> $payload
 * @property int|null $delivery_attempt
 * @property CarbonImmutable $created_at
 */
#[Table(keyType: 'string', incrementing: false)]
final class WebhookEvent extends Model
{
    use Prunable;

    public const ?string UPDATED_AT = null;

    /** Pixelforge stops retrying a delivery within the hour, so a month is plenty for deduplication. */
    private const int KEEP_FOR_DAYS = 30;

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return self::query()
            ->where('created_at', '<', now()->subDays(self::KEEP_FOR_DAYS));
    }

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }
}
