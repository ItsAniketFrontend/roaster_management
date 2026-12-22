<?php

declare(strict_types=1);

namespace App\Support;

final class Money
{
    private const array SYMBOLS = ['AUD' => '$', 'USD' => '$', 'NZD' => '$', 'CAD' => '$', 'INR' => '₹', 'GBP' => '£', 'EUR' => '€'];

    /** "$9,030" — whole units, like the prototype's estimates. */
    public static function format(float $amount, string $currency): string
    {
        return (self::SYMBOLS[$currency] ?? $currency.' ').number_format(round($amount));
    }
}
