<?php

use App\Services\Gtin13;

it('accepts a GTIN-13 with a valid check digit', function (string $gtin) {
    expect((new Gtin13)->hasValidCheckDigit($gtin))->toBeTrue();
})->with([
    'GS1 example' => '5901234123457',
    'from the fixtures' => '4006381333931',
    'from the fixtures, second' => '4012345678901',
    'from the windows-1252 fixture' => '4006381333948',
]);

it('accepts check digit 0 when the weighted sum is already a multiple of ten', function (string $gtin) {
    expect((new Gtin13)->hasValidCheckDigit($gtin))->toBeTrue();
})->with([
    'weighted sum 80' => '4006381333900',
    'all zeros, weighted sum 0' => '0000000000000',
]);

it('rejects every wrong check digit', function (string $wrongCheckDigit) {
    expect((new Gtin13)->hasValidCheckDigit('400638133393'.$wrongCheckDigit))->toBeFalse();
})->with(['0', '2', '3', '4', '5', '6', '7', '8', '9']);

it('tells a mistyped digit in the middle apart from the original', function () {
    $gtin13 = new Gtin13;

    // Fifth digit 3 became 4, the check digit stayed that of the original.
    expect($gtin13->hasValidCheckDigit('4006381333931'))->toBeTrue()
        ->and($gtin13->hasValidCheckDigit('4006481333931'))->toBeFalse();
});

it('tells two swapped neighbouring digits apart from the original', function () {
    $gtin13 = new Gtin13;

    // Seventh and eighth digit swapped. Both orders have the same plain digit sum,
    // so only the alternating weights 1 and 3 can accept the one and reject the other.
    expect($gtin13->hasValidCheckDigit('4006381333931'))->toBeTrue()
        ->and($gtin13->hasValidCheckDigit('4006383133931'))->toBeFalse();
});

it('throws a LogicException for a value that is not exactly 13 digits', function (string $notGtin13) {
    (new Gtin13)->hasValidCheckDigit($notGtin13);
})->throws(LogicException::class)->with([
    'twelve digits' => '400638133393',
    'fourteen digits' => '40063813339311',
    'a letter' => '400638133393X',
    'empty' => '',
]);
