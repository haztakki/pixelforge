<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\RedirectResponse;
use RuntimeException;

final class GenerationLimitReachedException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('We have reached our generation limit for today. Please try again after midnight UTC.');
    }

    public function render(): RedirectResponse
    {
        return back()->withErrors(['limit' => $this->getMessage()]);
    }
}
