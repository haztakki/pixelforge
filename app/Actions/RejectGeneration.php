<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\GenerationStatus;
use App\Enums\PixelforgeErrorCode;
use App\Models\Generation;
use App\Services\Billing\Wallet;
use Closure;
use Illuminate\Support\Facades\DB;

final class RejectGeneration
{
    public const string COULD_NOT_SUBMIT_MESSAGE = 'We could not submit this generation to Pixelforge. You were not charged. Please try again.';

    public const string NOT_FOUND_MESSAGE = 'Pixelforge has no record of this generation. You were not charged. Please try again.';

    public const string STALLED_MESSAGE = 'Pixelforge took too long with this generation, so we stopped waiting. You were not charged. Please try again.';

    public const string ACCOUNT_DELETED_MESSAGE = 'The account was deleted before this generation was submitted.';

    public function __construct(private readonly Wallet $wallet) {}

    /** Rejects a generation Pixelforge never accepted. */
    public function handle(Generation $generation, PixelforgeErrorCode $errorCode, string $message = self::COULD_NOT_SUBMIT_MESSAGE): void
    {
        $this->reject($generation, $errorCode, $message, fn (Generation $locked): bool => $locked->isPending());
    }

    /** Stops waiting on a generation Pixelforge accepted. If Pixelforge finishes it later, its outcome still applies. */
    public function giveUp(Generation $generation, PixelforgeErrorCode $errorCode, string $message): void
    {
        $this->reject($generation, $errorCode, $message, fn (Generation $locked): bool => ! $locked->isTerminal());
    }

    /** @param  Closure(Generation): bool  $canReject */
    private function reject(Generation $generation, PixelforgeErrorCode $errorCode, string $message, Closure $canReject): void
    {
        DB::transaction(function () use ($generation, $errorCode, $message, $canReject): void {
            $generation = $generation->freshForUpdate();

            if (! $canReject($generation)) {
                return;
            }

            $this->wallet->release($generation);

            $generation->update([
                'status' => GenerationStatus::Rejected,
                'error_code' => $errorCode->value,
                'error_message' => $message,
                'waiting_reason' => null,
                'provider_cost_in_nanodollars' => 0,
                'charge_in_nanodollars' => 0,
                'completed_at' => now(),
            ]);
        });
    }
}
