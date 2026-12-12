<?php

declare(strict_types=1);

namespace App\Services\Reporting;

use App\Models\User;

final readonly class UserProfit
{
    public function __construct(
        public ?User $user,
        public ProfitTotals $totals,
    ) {}
}
