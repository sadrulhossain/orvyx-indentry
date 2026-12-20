<?php

use App\Services\UnitConversionException;
use App\Services\UnitConverter;

beforeEach(fn () => $this->converter = new UnitConverter);

it('converts 1,000 litres at 1.20 kg per litre to 1,200 kg and 1.2 tonne', function () {
    expect($this->converter->convert('1000', 'litre', 'kg', '1.20')['value'])->toBe('1200.0000')
        ->and($this->converter->convert('1000', 'litre', 'tonne', '1.20')['value'])->toBe('1.2000')
        ->and($this->converter->convert('1200', 'kg', 'litre', '1.20')['value'])->toBe('1000.0000')
        ->and($this->converter->convert('1.2', 'tonne', 'litre', '1.20')['value'])->toBe('1000.0000');
});

it('converts between kg and tonne exactly', function () {
    expect($this->converter->convert('2500', 'kg', 'tonne')['value'])->toBe('2.5000')
        ->and($this->converter->convert('2.5', 'tonne', 'kg')['value'])->toBe('2500.0000')
        ->and($this->converter->convert('1', 'kg', 'tonne')['value'])->toBe('0.0010')
        ->and($this->converter->convert('0.0004', 'tonne', 'kg')['value'])->toBe('0.4000');
});

it('keeps four decimals, rounding half up, and shows two', function () {
    // 1 kg / 3 litre-density: 1 / 3.0000 = 0.3333
    expect($this->converter->convert('1', 'kg', 'litre', '3')['value'])->toBe('0.3333')
        ->and($this->converter->convert('2', 'kg', 'litre', '3')['value'])->toBe('0.6667')
        ->and($this->converter->convert('1', 'kg', 'tonne')['value'])->toBe('0.0010')
        ->and(UnitConverter::display('0.3333'))->toBe('0.33')
        ->and(UnitConverter::display('0.6667'))->toBe('0.67')
        ->and(UnitConverter::display('1.2050'))->toBe('1.21')
        ->and(UnitConverter::display('1200.0000'))->toBe('1200.00')
        ->and(UnitConverter::display('5'))->toBe('5.00');
});

it('is not affected by floating point error', function () {
    // 0.1 + 0.2 style traps: 3 litres x 0.1 kg/l is exactly 0.3000
    expect($this->converter->convert('3', 'litre', 'kg', '0.1')['value'])->toBe('0.3000')
        ->and($this->converter->convert('0.3', 'litre', 'kg', '1.1')['value'])->toBe('0.3300');
});

it('returns the same quantity for the same unit and needs no density then', function () {
    expect($this->converter->convert('7.5', 'litre', 'litre')['value'])->toBe('7.5000')
        ->and($this->converter->convert('7', 'pc', 'pc')['value'])->toBe('7.0000');
});

it('gives a clear error for a missing density, never zero', function (?string $density) {
    $this->converter->convert('1000', 'litre', 'kg', $density);
})->throws(UnitConversionException::class, 'no density')->with([[null], [''], ['0'], ['0.0000']]);

it('needs no density for kg and tonne', function () {
    expect($this->converter->convert('1000', 'kg', 'tonne', null)['value'])->toBe('1.0000');
});

it('does not convert pieces, sets or drums', function (string $from, string $to) {
    $this->converter->convert('5', $from, $to);
})->throws(UnitConversionException::class, 'Only kg, tonne and litre convert')->with([['pc', 'kg'], ['set', 'pc'], ['drum', 'litre'], ['kg', 'drum']]);

it('rejects numbers that are not valid quantities', function (string $bad) {
    $this->converter->convert($bad, 'kg', 'tonne');
})->throws(UnitConversionException::class)->with(['abc', '-5', '1.23456', '', '1,000', '99999999', '1e3']);

it('rejects an invalid density', function () {
    $this->converter->convert('1', 'litre', 'kg', '100');
})->throws(UnitConversionException::class);

it('lets the caller override the result and returns both figures', function () {
    $result = $this->converter->convert('1000', 'litre', 'kg', '1.20', '1195.5');

    expect($result)->toMatchArray(['value' => '1195.5000', 'calculated' => '1200.0000', 'overridden' => true]);
});

it('does not override with a blank value', function () {
    expect($this->converter->convert('1000', 'litre', 'kg', '1.20', '')['overridden'])->toBeFalse();
});

it('handles the largest accepted quantity without overflow', function () {
    expect($this->converter->convert('9999999.9999', 'tonne', 'litre', '0.0001')['value'])->toBe('99999999999000.0000')
        ->and($this->converter->convert('9999999.9999', 'litre', 'kg', '99.9999')['value'])->toBe('999998999.9900');
});
