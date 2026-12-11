<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Enums\PixelforgeErrorCode;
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
 * @property int|null $user_id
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
 * @property PixelforgeErrorCode|null $waiting_reason
 * @property int $submit_attempts
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read User|null $user
 */
#[UseResource(GenerationResource::class)]
final class Generation extends Model
{
    /** @use HasFactory<GenerationFactory> */
    use HasFactory;

    use LocksForUpdate;

    public const int MAX_PROMPT_LENGTH = 4000;

    public const int MAX_REFERENCE_IMAGES = 4;

    private const int STORED_IMAGE_LINK_LIFETIME_IN_HOURS = 2;

    protected $attributes = [
        'status' => GenerationStatus::Pending->value,
        'reference_images' => '[]',
        'hold_in_nanodollars' => 0,
        'submit_attempts' => 0,
    ];

    protected function casts(): array
    {
        return [
            'status' => GenerationStatus::class,
            'waiting_reason' => PixelforgeErrorCode::class,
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

    public static function imageStorageDisk(): ?string
    {
        $disk = config('filesystems.generation_image_storage_disk');

        return is_string($disk) && $disk !== '' ? $disk : null;
    }

    public function isPending(): bool
    {
        return $this->status === GenerationStatus::Pending;
    }

    public function isTerminal(): bool
    {
        return $this->status->isTerminal();
    }

    public function canTryAgain(): bool
    {
        return $this->status->canTryAgain();
    }

    public function hasUser(): bool
    {
        return $this->user_id !== null;
    }

    /** @phpstan-assert-if-true !null $this->rates */
    public function hasRates(): bool
    {
        return $this->rates !== null;
    }

    public function isSucceeded(): bool
    {
        return $this->status === GenerationStatus::Succeeded;
    }

    public function isCharged(): bool
    {
        return $this->charge_in_nanodollars !== null;
    }

    public function needsStoredImage(): bool
    {
        return $this->isSucceeded()
            && $this->image_path === null
            && $this->image_url !== null
            && ! $this->image_url_expires_at?->isPast();
    }

    /** Records why the submission is waiting, unless an update moved the generation on meanwhile. */
    public function markWaiting(PixelforgeErrorCode $reason): void
    {
        self::query()
            ->whereKey($this->id)
            ->pending()
            ->update(['waiting_reason' => $reason]);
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
    protected function pending(Builder $query): void
    {
        $query->where('status', GenerationStatus::Pending);
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function acceptedByPixelforge(Builder $query): void
    {
        $query->inFlight()
            ->whereNotNull('pixelforge_id');
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function quietSince(Builder $query, CarbonInterface $cutoff): void
    {
        $query->acceptedByPixelforge()
            ->where('updated_at', '<', $cutoff)
            ->oldest('updated_at');
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function stalledSince(Builder $query, CarbonInterface $cutoff): void
    {
        $query->acceptedByPixelforge()
            ->where('created_at', '<', $cutoff);
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function unsubmittedSince(Builder $query, CarbonInterface $cutoff): void
    {
        $query->pending()
            ->whereNull('pixelforge_id')
            ->where('updated_at', '<', $cutoff);
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function missingStoredImage(Builder $query): void
    {
        $query->where('status', GenerationStatus::Succeeded)
            ->whereNull('image_path')
            ->whereNotNull('image_url')
            ->where(fn (Builder $query) => $query
                ->whereNull('image_url_expires_at')
                ->orWhere('image_url_expires_at', '>', now()));
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function createdSince(Builder $query, CarbonInterface $since): void
    {
        $query->where('created_at', '>=', $since);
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

    /** The link stays the same for the whole hour, so reloading the page doesn't download every image again. */
    private function storedImageUrl(): ?string
    {
        $disk = self::imageStorageDisk();

        if ($this->image_path === null || $disk === null) {
            return null;
        }

        $expiresAt = now()
            ->startOfHour()
            ->addHours(self::STORED_IMAGE_LINK_LIFETIME_IN_HOURS);

        return Storage::disk($disk)->temporaryUrl($this->image_path, $expiresAt);
    }

    private function pixelforgeImageUrl(): ?string
    {
        return $this->image_url_expires_at?->isPast() ? null : $this->image_url;
    }
}
