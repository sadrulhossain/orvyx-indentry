<?php

namespace App\Services;

/**
 * Converts between kg, tonne and litre with exact decimal arithmetic (integers scaled by 10,000, no floats).
 *
 *   tonne = kg / 1000        kg = litre x density        litre = kg / density      (density in kg per litre)
 *
 * Four decimals are stored and two are shown (display()). A caller may override the result: the override
 * is returned instead of the calculated value and `overridden` is true, so the line can save both.
 * Pieces, sets and drums are never converted. A missing density is an error, never zero.
 */
final class UnitConverter
{
    public const KG = 'kg';

    public const TONNE = 'tonne';

    public const LITRE = 'litre';

    private const SCALE = 10_000;

    /** Largest accepted quantity and density: keeps every intermediate product inside a 64-bit integer. */
    private const MAX_QUANTITY = 9_999_999 * self::SCALE + 9_999;

    private const MAX_DENSITY = 99 * self::SCALE + 9_999;

    /**
     * @param  string  $quantity  decimal text, e.g. "1000" or "12.5"
     * @param  string|null  $density  kg per litre, needed when litre is involved
     * @param  string|null  $override  the user's own figure; replaces the calculated value
     * @return array{value: string, calculated: string, overridden: bool, from: string, to: string}
     */
    public function convert(string $quantity, string $from, string $to, ?string $density = null, ?string $override = null): array
    {
        $q = self::parse($quantity, 'quantity', self::MAX_QUANTITY);
        $calculated = self::format($this->calculate($q, $from, $to, $density));

        if ($override !== null && $override !== '') {
            return ['value' => self::format(self::parse($override, 'override', self::MAX_QUANTITY)), 'calculated' => $calculated, 'overridden' => true, 'from' => $from, 'to' => $to];
        }

        return ['value' => $calculated, 'calculated' => $calculated, 'overridden' => false, 'from' => $from, 'to' => $to];
    }

    /** Two decimals for screens and documents; the stored value keeps four. */
    public static function display(string $value): string
    {
        if (! preg_match('/^(\\d+)(?:\\.(\\d{1,4}))?$/', trim($value), $m)) {
            throw UnitConversionException::invalid('quantity', $value);
        }

        $cents = intdiv((int) $m[1] * self::SCALE + (int) str_pad($m[2] ?? '', 4, '0') + 50, 100);

        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Scaled integer in the target unit. */
    private function calculate(int $q, string $from, string $to, ?string $density): int
    {
        if ($from === $to) {
            return $q;
        }

        $known = [self::KG, self::TONNE, self::LITRE];

        if (! in_array($from, $known, true) || ! in_array($to, $known, true)) {
            throw UnitConversionException::notConvertible($from, $to);
        }

        // Litre to tonne in one step, so the result is rounded once.
        if ($from === self::LITRE && $to === self::TONNE) {
            return self::divide($q * $this->density($density, $from, $to), self::SCALE * 1000);
        }

        // Otherwise go through kilograms: tonne <-> kg is a fixed 1000; litre <-> kg needs the density.
        $kg = match ($from) {
            self::KG => $q,
            self::TONNE => $q * 1000,
            self::LITRE => self::divide($q * $this->density($density, $from, $to), self::SCALE),
        };

        return match ($to) {
            self::KG => $kg,
            self::TONNE => self::divide($kg, 1000),
            self::LITRE => self::divide($kg * self::SCALE, $this->density($density, $from, $to)),
        };
    }

    private function density(?string $density, string $from, string $to): int
    {
        if ($density === null || trim($density) === '') {
            throw UnitConversionException::missingDensity($from, $to);
        }

        $scaled = self::parse($density, 'density', self::MAX_DENSITY);

        if ($scaled === 0) {
            throw UnitConversionException::missingDensity($from, $to);
        }

        return $scaled;
    }

    /** Integer division rounding half up (all values are non-negative). */
    private static function divide(int $numerator, int $denominator): int
    {
        return intdiv(2 * $numerator + $denominator, 2 * $denominator);
    }

    private static function parse(string $text, string $what, int $max): int
    {
        $text = trim($text);

        if (! preg_match('/^(\d{1,7})(?:\.(\d{1,4}))?$/', $text, $m)) {
            throw UnitConversionException::invalid($what, $text);
        }

        $scaled = (int) $m[1] * self::SCALE + (int) str_pad($m[2] ?? '', 4, '0');

        if ($scaled > $max) {
            throw UnitConversionException::invalid($what, $text);
        }

        return $scaled;
    }

    private static function format(int $scaled): string
    {
        return intdiv($scaled, self::SCALE).'.'.str_pad((string) ($scaled % self::SCALE), 4, '0', STR_PAD_LEFT);
    }
}
