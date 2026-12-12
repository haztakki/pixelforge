<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\PixelforgeErrorCode;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class DeleteAccount
{
    public function __construct(private readonly RejectGeneration $reject) {}

    /** Generations not yet sent to Pixelforge are rejected, so we don't pay for images nobody will see. */
    public function handle(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $user->generations()
                ->pending()
                ->each(fn (Generation $generation) => $this->reject->handle(
                    $generation,
                    PixelforgeErrorCode::Unknown,
                    RejectGeneration::ACCOUNT_DELETED_MESSAGE,
                ));

            $user->delete();
        });
    }
}
