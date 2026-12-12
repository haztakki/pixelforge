<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\LedgerEntryType;
use App\Models\User;
use App\Services\Billing\Wallet;
use App\Support\Money;
use Illuminate\Container\Attributes\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class BuyCredits
{
    public function __construct(
        private readonly Wallet $wallet,
        #[Config('billing.daily_purchase_limit_in_dollars')] private readonly int $dailyLimitInDollars,
    ) {}

    /** @throws ValidationException when the purchase would go over the daily limit */
    public function handle(User $user, int $amountInDollars): void
    {
        DB::transaction(function () use ($user, $amountInDollars): void {
            $locked = $user->freshForUpdate();

            if ($this->exceedsDailyLimit($locked, $amountInDollars)) {
                throw ValidationException::withMessages([
                    'amount_in_dollars' => 'You can buy up to $'.$this->dailyLimitInDollars.' of credits a day.',
                ]);
            }

            $this->wallet->credit(
                $locked,
                LedgerEntryType::Purchase,
                Money::fromDollars($amountInDollars),
                'Bought '.Money::format(Money::fromDollars($amountInDollars)).' of credits (demo, no payment taken)',
            );
        });
    }

    private function exceedsDailyLimit(User $user, int $amountInDollars): bool
    {
        $afterPurchaseInNanodollars = $user->purchasedSinceInNanodollars(now()->startOfDay()) + Money::fromDollars($amountInDollars);

        return $afterPurchaseInNanodollars > Money::fromDollars($this->dailyLimitInDollars);
    }
}
