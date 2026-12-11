<?php

declare(strict_types=1);

namespace App\Services\Billing;

final readonly class Estimate
{
    /** @param  array<string, array{min: int, max: int}>  $tokens  token range per kind */
    public function __construct(
        public array $tokens,
        public int $providerMinInNanodollars,
        public int $providerMaxInNanodollars,
        public int $chargeMinInNanodollars,
        public int $chargeMaxInNanodollars,
    ) {}
}
