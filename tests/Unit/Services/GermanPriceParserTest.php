<?php

use App\Services\GermanPriceParser;

/*
 * Step 4 (the invariant check) deliberately has no regular test: after step 2 no input can reach it
 * with a non-number. It is checked by a mutation test instead, see CLAUDE.md.
 */

it('converts 19,99 to 1999 cents with round, not a truncating cast', function () {
    expect((new GermanPriceParser)->toCents('19,99'))->toBe(1999);
});

it('converts 1.299,00 with a thousands separator to 129900 cents', function () {
    expect((new GermanPriceParser)->toCents('1.299,00'))->toBe(129_900);
});

it('accepts a price with surrounding spaces', function () {
    expect((new GermanPriceParser)->toCents(' 199,90 '))->toBe(19_990);
});

it('converts 0,00 to 0 cents', function () {
    expect((new GermanPriceParser)->toCents('0,00'))->toBe(0);
});

it('rejects the English format 199.90 instead of reading it as 19990', function () {
    (new GermanPriceParser)->toCents('199.90');
})->throws(InvalidArgumentException::class, 'The price "199.90" is not in German format (e.g. 1.299,90).');

it('rejects three decimal places in 19,999', function () {
    (new GermanPriceParser)->toCents('19,999');
})->throws(InvalidArgumentException::class, 'The price "19,999" is not in German format');

it('rejects text such as abc', function () {
    (new GermanPriceParser)->toCents('abc');
})->throws(InvalidArgumentException::class, 'The price "abc" is not in German format');

it('rejects an empty price as required instead of as a format error', function () {
    (new GermanPriceParser)->toCents('  ');
})->throws(InvalidArgumentException::class, 'The price is required.');

it('accepts exactly 1.000.000,00 and rejects one cent more', function () {
    $parser = new GermanPriceParser;

    expect($parser->toCents('1.000.000,00'))->toBe(100_000_000)
        ->and(fn () => $parser->toCents('1.000.000,01'))
        ->toThrow(InvalidArgumentException::class, 'The price must not exceed 1.000.000,00.');
});

it('rejects a price far beyond the integer range instead of letting it wrap around', function () {
    // 2^64: an int cast of these cents wraps around to exactly 0, which would pass any later limit check.
    (new GermanPriceParser)->toCents('18446744073709551616');
})->throws(InvalidArgumentException::class, 'The price must not exceed 1.000.000,00.');
