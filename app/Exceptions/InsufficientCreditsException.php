<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use RuntimeException;

final class InsufficientCreditsException extends RuntimeException
{
    public function __construct(public readonly int $requiredInNanodollars, public readonly int $availableInNanodollars)
    {
        parent::__construct(
            'This generation can cost up to '.Money::format($requiredInNanodollars)
            .', but you have '.Money::format(max(0, $availableInNanodollars)).' available. Buy credits to continue.',
        );
    }

    public function render(): RedirectResponse
    {
        return back()->withErrors(['credits' => $this->getMessage()]);
    }
}
