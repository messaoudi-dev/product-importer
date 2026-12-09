<?php

use App\Services\GermanPriceParser;
use App\Services\ProductRowValidator;
use App\Services\RowValidationResult;

/**
 * A complete valid row; each test changes only the fields it is about.
 *
 * @param  array<string, string>  $overrides
 * @return array<string, string>
 */
function validProductRow(array $overrides = []): array
{
    return array_merge([
        'sku' => 'SKU-1001',
        'name' => 'Kaffeebecher',
        'description' => 'Steingut, 300 ml',
        'price' => '12,90',
        'stock' => '150',
        'ean' => '4006381333931',
        'currency' => 'EUR',
        'category' => 'Küche',
        'active' => '1',
    ], $overrides);
}

function validateRow(array $row): RowValidationResult
{
    return (new ProductRowValidator(new GermanPriceParser))->validate($row);
}

it('turns a valid row into product attributes and a category name', function () {
    $result = validateRow(validProductRow());

    expect($result->isValid())->toBeTrue()
        ->and($result->attributes)->toBe([
            'sku' => 'SKU-1001',
            'name' => 'Kaffeebecher',
            'description' => 'Steingut, 300 ml',
            'price_cents' => 1290,
            'currency' => 'EUR',
            'stock' => 150,
            'ean' => '4006381333931',
            'active' => true,
        ])
        ->and($result->categoryName)->toBe('Küche');
});

it('collects an error for every faulty field instead of stopping at the first', function () {
    $result = validateRow(validProductRow(['price' => '', 'stock' => '-5']));

    expect($result->isValid())->toBeFalse()
        ->and($result->attributes)->toBeNull()
        ->and($result->errors)->toBe([
            ['field' => 'price', 'value' => null, 'message' => 'The price is required.'],
            ['field' => 'stock', 'value' => '-5', 'message' => 'The stock must be a whole number of at least 0.'],
        ]);
});

it('reports only one error for a field that breaks several rules', function () {
    // "9999999.5" is not a whole number and above the limit: both the format and the limit check would object.
    $result = validateRow(validProductRow(['stock' => '9999999.5']));

    expect($result->errors)->toBe([
        ['field' => 'stock', 'value' => '9999999.5', 'message' => 'The stock must be a whole number of at least 0.'],
    ]);
});

it('rejects an empty required field with value null', function (string $field, string $message) {
    $result = validateRow(validProductRow([$field => '   ']));

    expect($result->errors)->toBe([['field' => $field, 'value' => null, 'message' => $message]]);
})->with([
    'sku' => ['sku', 'The SKU is required.'],
    'name' => ['name', 'The name is required.'],
    'stock' => ['stock', 'The stock is required.'],
]);

it('rejects a text field above its maximum length', function (string $field, int $maxLength, string $message) {
    $tooLong = str_repeat('a', $maxLength + 1);
    $result = validateRow(validProductRow([$field => $tooLong]));

    expect($result->errors)->toBe([['field' => $field, 'value' => $tooLong, 'message' => $message]]);
})->with([
    'sku' => ['sku', 64, 'The SKU must not exceed 64 characters.'],
    'name' => ['name', 255, 'The name must not exceed 255 characters.'],
    'category' => ['category', 255, 'The category must not exceed 255 characters.'],
]);

it('counts characters, not bytes, for the maximum length', function () {
    // 255 umlauts are 510 bytes in UTF-8 but exactly 255 characters.
    $result = validateRow(validProductRow(['name' => str_repeat('ü', 255)]));

    expect($result->isValid())->toBeTrue();
});

it('passes a price error through with field price and the raw value', function () {
    $result = validateRow(validProductRow(['price' => '199.90']));

    expect($result->errors)->toBe([[
        'field' => 'price',
        'value' => '199.90',
        'message' => 'The price "199.90" is not in German format (e.g. 1.299,90).',
    ]]);
});

it('rejects stock with a thousands separator as ambiguous', function () {
    $result = validateRow(validProductRow(['stock' => '1.000']));

    expect($result->errors)->toBe([['field' => 'stock', 'value' => '1.000', 'message' => 'The stock must be a whole number of at least 0.']]);
});

it('accepts a stock of exactly 1000000 and rejects one more', function () {
    expect(validateRow(validProductRow(['stock' => '1000000']))->attributes['stock'])->toBe(1_000_000)
        ->and(validateRow(validProductRow(['stock' => '1000001']))->errors)
        ->toBe([['field' => 'stock', 'value' => '1000001', 'message' => 'The stock must not exceed 1000000.']]);
});

it('accepts an EAN with 13 digits and keeps leading zeros', function () {
    $result = validateRow(validProductRow(['ean' => '0012345678905']));

    expect($result->attributes['ean'])->toBe('0012345678905');
});

it('rejects an EAN with 12 digits', function () {
    $result = validateRow(validProductRow(['ean' => '400638133393']));

    expect($result->errors)->toBe([['field' => 'ean', 'value' => '400638133393', 'message' => 'The EAN must consist of exactly 13 digits.']]);
});

it('stores an empty optional field as null', function (string $field) {
    $result = validateRow(validProductRow([$field => '']));

    $value = $field === 'category' ? $result->categoryName : $result->attributes[$field];

    expect($result->isValid())->toBeTrue()
        ->and($value)->toBeNull();
})->with(['ean', 'description', 'category']);

it('treats a missing optional column like an empty field', function () {
    $row = validProductRow();
    unset($row['ean'], $row['description'], $row['category'], $row['currency'], $row['active']);

    $result = validateRow($row);

    expect($result->attributes)->toMatchArray(['ean' => null, 'description' => null, 'currency' => 'EUR', 'active' => true])
        ->and($result->categoryName)->toBeNull();
});

it('normalizes the currency eur to EUR', function () {
    expect(validateRow(validProductRow(['currency' => 'eur']))->attributes['currency'])->toBe('EUR');
});

it('uses EUR when the currency is empty', function () {
    expect(validateRow(validProductRow(['currency' => '']))->attributes['currency'])->toBe('EUR');
});

it('rejects a currency that is not exactly three letters', function (string $currency) {
    $result = validateRow(validProductRow(['currency' => $currency]));

    expect($result->errors)->toBe([['field' => 'currency', 'value' => $currency, 'message' => 'The currency must consist of exactly 3 letters.']]);
})->with(['EURO', 'EU', 'E1R']);

it('reads a recognized active value regardless of case', function (string $active, bool $expected) {
    expect(validateRow(validProductRow(['active' => $active]))->attributes['active'])->toBe($expected);
})->with([
    ['1', true], ['true', true], ['JA', true], ['Yes', true],
    ['0', false], ['FALSE', false], ['nein', false], ['No', false],
]);

it('uses true when active is empty', function () {
    expect(validateRow(validProductRow(['active' => '']))->attributes['active'])->toBeTrue();
});

it('rejects an unrecognized active value and names the accepted ones', function () {
    $result = validateRow(validProductRow(['active' => 'vielleicht']));

    expect($result->errors)->toBe([[
        'field' => 'active',
        'value' => 'vielleicht',
        'message' => 'The value "vielleicht" for active is not recognized. Use 1, true, ja, yes or 0, false, nein, no.',
    ]]);
});
