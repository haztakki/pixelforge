<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Enums\LedgerEntryType;
use App\Models\User;
use App\Services\Billing\Wallet;
use App\Support\Money;
use Illuminate\Container\Attributes\Config;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

final class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;
    use ProfileValidationRules;

    private const int SECONDS_PER_HOUR = 3600;

    public function __construct(
        private readonly Wallet $wallet,
        #[Config('billing.signup_credit_in_dollars')] private readonly int $signupCreditInDollars,
        #[Config('pixelforge.registrations_per_hour')] private readonly int $registrationsPerHour,
    ) {}

    /** @param  array<string, string>  $input */
    public function create(array $input): User
    {
        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ])
            ->validate();

        $this->limitRegistrations();

        $user = User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
        ]);

        $this->wallet->credit(
            $user,
            LedgerEntryType::SignupCredit,
            Money::fromDollars($this->signupCreditInDollars),
            'Welcome credit',
        );

        return $user;
    }

    /** Every account gets free credit that costs us real Pixelforge usage, so sign-ups are limited per network. */
    private function limitRegistrations(): void
    {
        $key = 'registrations:'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, $this->registrationsPerHour)) {
            throw ValidationException::withMessages([
                'email' => 'Too many accounts were created from your network. Please try again later.',
            ]);
        }

        RateLimiter::hit($key, self::SECONDS_PER_HOUR);
    }
}
