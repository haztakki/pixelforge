<?php

declare(strict_types=1);

namespace App\Models;

use App\Http\Resources\UserResource;
use App\Models\Concerns\LocksForUpdate;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseResource;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property CarbonImmutable|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property CarbonImmutable|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property int $balance_in_nanodollars
 * @property int $held_in_nanodollars
 * @property bool $is_admin
 * @property-read Collection<int, Generation> $generations
 * @property-read Collection<int, LedgerEntry> $ledgerEntries
 */
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
#[UseResource(UserResource::class)]
final class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use LocksForUpdate;
    use Notifiable;
    use PasskeyAuthenticatable;
    use TwoFactorAuthenticatable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'balance_in_nanodollars' => 'integer',
            'held_in_nanodollars' => 'integer',
            'is_admin' => 'boolean',
        ];
    }

    public function availableInNanodollars(): int
    {
        return $this->balance_in_nanodollars - $this->held_in_nanodollars;
    }

    public function canAfford(int $amountInNanodollars): bool
    {
        return $this->availableInNanodollars() >= $amountInNanodollars;
    }

    public function purchasedSinceInNanodollars(CarbonInterface $since): int
    {
        return (int) $this->ledgerEntries()
            ->purchasedSince($since)
            ->sum('amount_in_nanodollars');
    }

    /** @return HasMany<Generation, $this> */
    public function generations(): HasMany
    {
        return $this->hasMany(Generation::class);
    }

    /** @return HasMany<LedgerEntry, $this> */
    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }
}
