<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Http\Resources\GenerationResource;
use App\Models\Concerns\LocksForUpdate;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\GenerationFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property string $uuid
 * @property int $user_id
 * @property string|null $pixelforge_id
 * @property GenerationStatus $status
 * @property string $prompt
 * @property ImageSize $size
 * @property ImageQuality $quality
 * @property list<string> $reference_images
 * @property int $estimate_min_in_nanodollars
 * @property int $estimate_max_in_nanodollars
 * @property int $hold_in_nanodollars
 * @property int|null $provider_cost_in_nanodollars
 * @property int|null $charge_in_nanodollars
 * @property array<string, int>|null $usage
 * @property array<string, string>|null $rates
 * @property string|null $image_url
 * @property CarbonImmutable|null $image_url_expires_at
 * @property string|null $image_path
 * @property string|null $error_code
 * @property string|null $error_message
 * @property string|null $waiting_reason
 * @property int $submit_attempts
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read User $user
 */
#[UseResource(GenerationResource::class)]
final class Generation extends Model
{
    /** @use HasFactory<GenerationFactory> */
    use HasFactory;

    use LocksForUpdate;

    protected $attributes = [
        'status' => 'pending',
        'reference_images' => '[]',
        'hold_in_nanodollars' => 0,
        'submit_attempts' => 0,
    ];

    protected function casts(): array
    {
        return [
            'status' => GenerationStatus::class,
            'size' => ImageSize::class,
            'quality' => ImageQuality::class,
            'reference_images' => 'array',
            'usage' => 'array',
            'rates' => 'array',
            'estimate_min_in_nanodollars' => 'integer',
            'estimate_max_in_nanodollars' => 'integer',
            'hold_in_nanodollars' => 'integer',
            'provider_cost_in_nanodollars' => 'integer',
            'charge_in_nanodollars' => 'integer',
            'image_url_expires_at' => 'datetime',
            'submitted_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isPending(): bool
    {
        return $this->status === GenerationStatus::Pending;
    }

    public function isSucceeded(): bool
    {
        return $this->status === GenerationStatus::Succeeded;
    }

    public function isCharged(): bool
    {
        return $this->charge_in_nanodollars !== null;
    }

    public function hasExpiredImage(): bool
    {
        return $this->isSucceeded() && $this->displayImageUrl() === null;
    }

    public function displayImageUrl(): ?string
    {
        if (! $this->isSucceeded()) {
            return null;
        }

        return $this->storedImageUrl() ?? $this->pixelforgeImageUrl();
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function newestFirst(Builder $query): void
    {
        $query->latest('id');
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function identifiedBy(Builder $query, ?string $pixelforgeId, ?string $uuid): void
    {
        $query->where(fn (Builder $query) => $query
            ->when($pixelforgeId, fn (Builder $query) => $query->orWhere('pixelforge_id', $pixelforgeId))
            ->when($uuid, fn (Builder $query) => $query->orWhere('uuid', $uuid)));
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function quietSince(Builder $query, CarbonInterface $cutoff): void
    {
        $query->whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing])
            ->whereNotNull('pixelforge_id')
            ->where('updated_at', '<', $cutoff)
            ->oldest('updated_at');
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function unsubmittedSince(Builder $query, CarbonInterface $cutoff): void
    {
        $query->where('status', GenerationStatus::Pending)
            ->where('updated_at', '<', $cutoff);
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function inFlight(Builder $query): void
    {
        $query->whereIn('status', GenerationStatus::inFlight());
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function succeededBetween(Builder $query, CarbonImmutable $start, CarbonImmutable $end): void
    {
        $query->where('status', GenerationStatus::Succeeded)
            ->whereBetween('completed_at', [$start->startOfDay(), $end->endOfDay()]);
    }

    private function storedImageUrl(): ?string
    {
        $disk = config('filesystems.generation_image_storage_disk');

        if ($this->image_path === null || blank($disk)) {
            return null;
        }

        return Storage::disk($disk)->temporaryUrl($this->image_path, now()->addHour());
    }

    private function pixelforgeImageUrl(): ?string
    {
        return $this->image_url_expires_at?->isPast() ? null : $this->image_url;
    }
}
