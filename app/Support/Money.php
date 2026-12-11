<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

final class Money
{
    public const int NANODOLLARS_PER_DOLLAR = 1_000_000_000;

    private const int DECIMAL_PLACES = 9;

    private const int MIN_DISPLAYED_DECIMAL_PLACES = 2;

    public static function fromDecimal(string $amount): int
    {
        if (! preg_match('/^(?<sign>-)?(?<dollars>\d+)(?:\.(?<fraction>\d{1,9}))?$/', trim($amount), $parts)) {
            throw new InvalidArgumentException('Not an exact decimal amount with at most 9 decimals: ['.$amount.']');
        }

        $nanodollars = self::fromDollars((int) $parts['dollars']) + self::fractionToNanodollars($parts['fraction'] ?? '');

        return $parts['sign'] === '-' ? -$nanodollars : $nanodollars;
    }

    public static function fromDollars(int $dollars): int
    {
        return $dollars * self::NANODOLLARS_PER_DOLLAR;
    }

    public static function toDecimal(int $nanodollars): string
    {
        $dollars = intdiv(abs($nanodollars), self::NANODOLLARS_PER_DOLLAR);
        $fraction = str_pad((string) (abs($nanodollars) % self::NANODOLLARS_PER_DOLLAR), self::DECIMAL_PLACES, '0', STR_PAD_LEFT);

        return self::sign($nanodollars).$dollars.'.'.$fraction;
    }

    /**
     * Shows the exact amount, so a price is never rounded below what we charge.
     */
    public static function format(int $nanodollars): string
    {
        [$dollars, $fraction] = explode('.', self::toDecimal(abs($nanodollars)));

        return self::sign($nanodollars).'$'.number_format((int) $dollars).'.'.self::trimFraction($fraction);
    }

    public static function withMarkup(int $nanodollars, int $markupInPercent): int
    {
        return self::divideRoundingUp($nanodollars * (100 + $markupInPercent), 100);
    }

    public static function divideRoundingUp(int $dividend, int $divisor): int
    {
        return intdiv($dividend + $divisor - 1, $divisor);
    }

    private static function fractionToNanodollars(string $fraction): int
    {
        return (int) str_pad($fraction, self::DECIMAL_PLACES, '0');
    }

    private static function trimFraction(string $fraction): string
    {
        return str_pad(rtrim($fraction, '0'), self::MIN_DISPLAYED_DECIMAL_PLACES, '0');
    }

    private static function sign(int $nanodollars): string
    {
        return $nanodollars < 0 ? '-' : '';
    }
}
