<?php

/**
 * Generates a product CSV for the benchmark: php benchmark/generate-products-csv.php <rows>
 *
 * Deterministic, without randomness: the same number of rows gives a byte-identical file on every machine,
 * so measurements stay comparable. The file goes to storage/app/benchmark/, which storage/app/.gitignore
 * keeps out of the repository.
 *
 * Per 100 data rows, so every code path of the importer is measured, not only the happy one:
 * - row % 100 === 37: invalid price "abc", the row is rejected (failed_rows)
 * - row % 100 === 0:  repeats the SKU of the row 10 before, the earlier row is overwritten (overwritten_rows)
 * - row % 100 === 73: EAN with a wrong check digit, imported with a warning
 * Every tenth row has no EAN, every third no description, every fiftieth is inactive.
 */

use App\Services\Gtin13;

require __DIR__.'/../vendor/autoload.php';

const CATEGORIES = [
    'Küche', 'Garten', 'Bad', 'Büro', 'Wohnzimmer', 'Schlafzimmer', 'Flur', 'Kinderzimmer', 'Werkstatt', 'Außenbereich',
    'Beleuchtung', 'Textilien', 'Dekoration', 'Aufbewahrung', 'Reinigung', 'Haushaltsgeräte', 'Geschirr', 'Besteck',
    'Töpfe & Pfannen', 'Gläser',
];

$rowCount = (int) ($argv[1] ?? 0);

if ($rowCount < 1) {
    fwrite(STDERR, "Usage: php benchmark/generate-products-csv.php <rows>\n");
    exit(1);
}

$directory = __DIR__.'/../storage/app/benchmark';

if (! is_dir($directory)) {
    mkdir($directory, 0775, true);
}

$path = realpath($directory).DIRECTORY_SEPARATOR."products_{$rowCount}.csv";
$file = fopen($path, 'wb');
$gtin13 = new Gtin13;

fwrite($file, "sku;name;description;price;stock;ean;category;active\n");

for ($row = 1; $row <= $rowCount; $row++) {
    $skuRow = $row % 100 === 0 ? $row - 10 : $row;

    // Price in cents by formula, written in the German format the importer expects, e.g. 1.234,56.
    $cents = ($row * 137) % 999_900 + 100;
    $price = number_format(intdiv($cents, 100), 0, '', '.').','.sprintf('%02d', $cents % 100);

    fwrite($file, implode(';', [
        sprintf('BENCH-%06d', $skuRow),
        "Produkt {$row} Größe M",
        $row % 3 === 0 ? '' : "Beschreibung für Artikel {$row}",
        $row % 100 === 37 ? 'abc' : $price,
        (string) (($row * 7) % 1000),
        ean($row, $gtin13),
        CATEGORIES[$row % count(CATEGORIES)],
        $row % 50 === 0 ? 'nein' : 'ja',
    ])."\n");
}

fclose($file);

$expectedFailed = intdiv($rowCount + 63, 100);
$expectedOverwritten = intdiv($rowCount, 100);

echo "Written:  {$path}\n";
echo 'Size:     '.number_format(filesize($path) / 1_048_576, 1)." MB\n";
echo 'SHA-256:  '.hash_file('sha256', $path)."\n";
echo "Expected: total_rows {$rowCount}, failed_rows {$expectedFailed}, overwritten_rows {$expectedOverwritten}, "
    .'imported_rows '.($rowCount - $expectedFailed - $expectedOverwritten)."\n";

/**
 * Every tenth row has no EAN; row % 100 === 73 gets a wrong check digit, all others a valid one.
 */
function ean(int $row, Gtin13 $gtin13): string
{
    if ($row % 10 === 5) {
        return '';
    }

    $firstTwelveDigits = sprintf('400%09d', $row);

    for ($checkDigit = 0; $checkDigit <= 9; $checkDigit++) {
        if ($gtin13->hasValidCheckDigit($firstTwelveDigits.$checkDigit) === ($row % 100 !== 73)) {
            return $firstTwelveDigits.$checkDigit;
        }
    }

    throw new LogicException("No check digit found for row {$row}.");
}
