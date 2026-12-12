<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LedgerEntryType;
use App\Http\Resources\LedgerEntryResource;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $generation_id
 * @property LedgerEntryType $type
 * @property int $amount_in_nanodollars
 * @property string $description
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read User $user
 * @property-read Generation|null $generation
 */
#[UseResource(LedgerEntryResource::class)]
final class LedgerEntry extends Model
{
    private const int RECENT_LIMIT = 50;

    protected function casts(): array
    {
        return [
            'type' => LedgerEntryType::class,
            'amount_in_nanodollars' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Generation, $this> */
    public function generation(): BelongsTo
    {
        return $this->belongsTo(Generation::class);
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function recent(Builder $query): void
    {
        $query->latest('id')
            ->limit(self::RECENT_LIMIT);
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function purchasedSince(Builder $query, CarbonInterface $since): void
    {
        $query->where('type', LedgerEntryType::Purchase)
            ->where('created_at', '>=', $since);
    }
}
