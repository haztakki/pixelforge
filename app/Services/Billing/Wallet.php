<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Enums\LedgerEntryType;
use App\Exceptions\InsufficientCreditsException;
use App\Models\Generation;
use App\Models\LedgerEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class Wallet
{
    public function credit(User $user, LedgerEntryType $type, int $amountInNanodollars, string $description): LedgerEntry
    {
        return DB::transaction(function () use ($user, $type, $amountInNanodollars, $description) {
            $locked = $user->freshForUpdate();
            $locked->increment('balance_in_nanodollars', $amountInNanodollars);

            return $locked->ledgerEntries()
                ->create([
                    'type' => $type,
                    'amount_in_nanodollars' => $amountInNanodollars,
                    'description' => $description,
                ]);
        });
    }

    /** @throws InsufficientCreditsException */
    public function hold(User $user, int $amountInNanodollars): void
    {
        $locked = $user->freshForUpdate();

        if (! $locked->canAfford($amountInNanodollars)) {
            throw new InsufficientCreditsException($amountInNanodollars, $locked->availableInNanodollars());
        }

        $locked->increment('held_in_nanodollars', $amountInNanodollars);
    }

    public function settle(Generation $generation, int $chargeInNanodollars): void
    {
        $user = $generation->user?->freshForUpdate();
        $holdInNanodollars = $generation->hold_in_nanodollars;
        $generation->hold_in_nanodollars = 0;

        if ($user === null) {
            return;
        }

        $user->held_in_nanodollars -= $holdInNanodollars;
        $user->balance_in_nanodollars -= $chargeInNanodollars;
        $user->save();

        if ($chargeInNanodollars === 0) {
            return;
        }

        $user->ledgerEntries()
            ->create([
                'generation_id' => $generation->id,
                'type' => LedgerEntryType::GenerationCharge,
                'amount_in_nanodollars' => -$chargeInNanodollars,
                'description' => 'Image generation ('.$generation->quality->value.', '.$generation->size->value.')',
            ]);
    }

    public function release(Generation $generation): void
    {
        if ($generation->hold_in_nanodollars === 0) {
            return;
        }

        $generation->user
            ?->freshForUpdate()
            ->decrement('held_in_nanodollars', $generation->hold_in_nanodollars);
        $generation->hold_in_nanodollars = 0;
    }
}
