<?php

use App\Services\ProductCsvReader;

it('reads a file with a BOM exactly like the same file without one', function () {
    $withBom = iterator_to_array(ProductCsvReader::open(fixturePath('products_bom.csv'))->rows());
    $withoutBom = iterator_to_array(ProductCsvReader::open(fixturePath('products_valid.csv'))->rows());

    expect($withBom)->toBe($withoutBom)
        ->and($withBom[2]['sku'])->toBe('SKU-1001');
});

it('keeps umlauts when reading a windows-1252 file', function () {
    $rows = iterator_to_array(ProductCsvReader::open(fixturePath('products_windows1252.csv'), 'windows-1252')->rows());

    expect($rows[2]['name'])->toBe('Küchenwaage')
        ->and($rows[3]['name'])->toBe('Gießkanne')
        ->and($rows[3]['description'])->toBe('Größe: 10 Liter')
        ->and($rows[4]['name'])->toBe('Fußmatte')
        ->and($rows[4]['category'])->toBe('Flur');
});

it('skips blank lines without counting them and keeps the line numbers of the file', function () {
    $rows = iterator_to_array(ProductCsvReader::open(fixturePath('products_blank_lines.csv'))->rows());

    expect($rows)->toHaveCount(3)
        ->and(array_keys($rows))->toBe([2, 4, 6])
        ->and(array_column($rows, 'sku'))->toBe(['SKU-3001', 'SKU-3002', 'SKU-3003']);
});

it('counts a line break inside a quoted field when numbering lines', function () {
    $rows = iterator_to_array(ProductCsvReader::open(fixturePath('products_line_break_in_field.csv'))->rows());

    expect(array_keys($rows))->toBe([2, 4])
        ->and($rows[2]['description'])->toBe("Holz, mit Deckel\nzweite Zeile der Beschreibung");
});

it('trims every field', function () {
    $rows = iterator_to_array(ProductCsvReader::open(fixturePath('products_valid.csv'))->rows());

    expect($rows[3])->toBe([
        'sku' => 'SKU-1002',
        'name' => 'Schneidebrett',
        'description' => '',
        'price' => '1.299,00',
        'stock' => '8',
        'ean' => '',
        'category' => 'Küche',
    ]);
});

it('reports every missing required column at once', function () {
    $reader = ProductCsvReader::open(fixturePath('products_missing_columns.csv'));

    expect($reader->missingRequiredColumns())->toBe(['price', 'stock']);
});

it('refuses to read rows when a required column is missing', function () {
    iterator_to_array(ProductCsvReader::open(fixturePath('products_missing_columns.csv'))->rows());
})->throws(LogicException::class, 'required columns are missing (price, stock)');

it('reports unknown columns and leaves them out of the rows', function () {
    $reader = ProductCsvReader::open(fixturePath('products_unknown_columns.csv'));
    $rows = iterator_to_array($reader->rows());

    expect($reader->unknownColumns())->toBe(['farbe', 'gewicht'])
        ->and($rows[2])->toBe([
            'sku' => 'SKU-6001',
            'name' => 'Wasserkocher',
            'price' => '39,90',
            'stock' => '15',
        ]);
});

it('matches column names regardless of case and surrounding spaces', function () {
    $reader = ProductCsvReader::open(fixturePath('products_unknown_columns.csv'));

    expect($reader->missingRequiredColumns())->toBe([]);
});

it('reports neither missing nor unknown columns for a file with required and optional columns', function () {
    $reader = ProductCsvReader::open(fixturePath('products_valid.csv'));

    expect($reader->missingRequiredColumns())->toBe([])
        ->and($reader->unknownColumns())->toBe([]);
});

it('rejects an unsupported encoding and names the supported ones', function () {
    ProductCsvReader::open(fixturePath('products_valid.csv'), 'utf-16');
})->throws(InvalidArgumentException::class, 'Unsupported encoding "utf-16". Supported encodings: utf-8, windows-1252, iso-8859-1.');

it('throws when the file does not exist', function () {
    ProductCsvReader::open(fixturePath('does_not_exist.csv'));
})->throws(RuntimeException::class, 'does not exist or is not readable');
