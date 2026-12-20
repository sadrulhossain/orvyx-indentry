<?php

namespace App\Services;

use RuntimeException;

/** A quantity cannot be converted: unknown or non-convertible unit, or the density is missing. */
class UnitConversionException extends RuntimeException
{
    public static function missingDensity(string $from, string $to): self
    {
        return new self("Cannot convert {$from} to {$to}: the item has no density (kg per litre). Enter the density or type the converted quantity yourself.");
    }

    public static function notConvertible(string $from, string $to): self
    {
        return new self("Cannot convert {$from} to {$to}. Only kg, tonne and litre convert; pieces, sets and drums are counted as they are.");
    }

    public static function invalid(string $what, string $value): self
    {
        return new self("The {$what} \"{$value}\" is not a valid number (up to 4 decimals, not negative, within range).");
    }
}
