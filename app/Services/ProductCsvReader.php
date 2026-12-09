<?php

namespace App\Services;

use Generator;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use SplFileObject;

/**
 * Reads a product CSV file line by line and hands out trimmed records keyed by column name.
 * It knows nothing about validation or the database.
 */
class ProductCsvReader
{
    private const string BOM = "\xEF\xBB\xBF";

    /**
     * @var list<string>
     */
    private const array SUPPORTED_ENCODINGS = ['utf-8', 'windows-1252', 'iso-8859-1'];

    /**
     * @var list<string>
     */
    private const array REQUIRED_COLUMNS = ['sku', 'name', 'price', 'stock'];

    /**
     * @var list<string>
     */
    private const array OPTIONAL_COLUMNS = ['description', 'ean', 'category', 'currency', 'active'];

    /**
     * @param  list<string>  $columns  normalized column names from the header line
     */
    private function __construct(
        private readonly SplFileObject $file,
        private readonly string $encoding,
        private readonly array $columns,
        private readonly int $dataStartPosition,
        private readonly int $dataStartLineNumber,
    ) {}

    /**
     * Opens the file, strips the BOM and reads the header line.
     *
     * @throws InvalidArgumentException if the encoding is not supported
     * @throws RuntimeException if the file cannot be read
     */
    public static function open(string $path, string $encoding = 'UTF-8'): self
    {
        $encoding = strtolower(trim($encoding));

        if (! in_array($encoding, self::SUPPORTED_ENCODINGS, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unsupported encoding "%s". Supported encodings: %s.',
                $encoding,
                implode(', ', self::SUPPORTED_ENCODINGS),
            ));
        }

        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException(sprintf('The file "%s" does not exist or is not readable.', $path));
        }

        $file = new SplFileObject($path, 'r');
        // Empty escape character: a backslash in a product name is a normal character, not an escape.
        $file->setCsvControl(';', '"', '');

        // The BOM goes first, before anything else, or the first column is read as "\xEF\xBB\xBFsku".
        if ($file->fread(strlen(self::BOM)) !== self::BOM) {
            $file->rewind();
        }

        $header = $file->fgetcsv();
        $headerFields = is_array($header) ? $header : [];

        $columns = array_map(
            fn (?string $name): string => mb_strtolower(trim(self::convertToUtf8($name ?? '', $encoding))),
            $headerFields,
        );

        return new self(
            file: $file,
            encoding: $encoding,
            columns: $columns,
            dataStartPosition: $file->ftell(),
            dataStartLineNumber: 1 + self::countPhysicalLines($headerFields),
        );
    }

    /**
     * All required columns that the header lacks, so the operator can fix them in one go.
     *
     * @return list<string>
     */
    public function missingRequiredColumns(): array
    {
        return array_values(array_diff(self::REQUIRED_COLUMNS, $this->columns));
    }

    /**
     * Columns that are neither required nor optional. They are ignored when reading rows.
     * Empty names, e.g. from a trailing semicolon, are not reported.
     *
     * @return list<string>
     */
    public function unknownColumns(): array
    {
        return array_values(array_unique(array_filter(
            $this->columns,
            fn (string $column): bool => $column !== '' && ! self::isKnownColumn($column),
        )));
    }

    /**
     * Yields one record per data line, keyed by the line number an editor shows.
     * Blank lines are skipped but keep their place in the numbering.
     * Only required and optional columns are included.
     *
     * @return Generator<int, array<string, string>>
     *
     * @throws LogicException if required columns are missing: such a file must not be read at all
     */
    public function rows(): Generator
    {
        if ($this->missingRequiredColumns() !== []) {
            throw new LogicException(sprintf(
                'Cannot read rows: required columns are missing (%s).',
                implode(', ', $this->missingRequiredColumns()),
            ));
        }

        $this->file->fseek($this->dataStartPosition);
        $lineNumber = $this->dataStartLineNumber;

        while (! $this->file->eof()) {
            $fields = $this->file->fgetcsv();

            if (! is_array($fields)) {
                break;
            }

            $recordLineNumber = $lineNumber;
            $lineNumber += self::countPhysicalLines($fields);

            $values = array_map(
                fn (?string $value): string => trim(self::convertToUtf8($value ?? '', $this->encoding)),
                $fields,
            );

            if (implode('', $values) === '') {
                continue;
            }

            yield $recordLineNumber => $this->combineWithColumns($values);
        }
    }

    /**
     * @param  list<string>  $values
     * @return array<string, string>
     */
    private function combineWithColumns(array $values): array
    {
        $record = [];

        foreach ($this->columns as $index => $column) {
            if (self::isKnownColumn($column)) {
                $record[$column] = $values[$index] ?? '';
            }
        }

        return $record;
    }

    private static function isKnownColumn(string $column): bool
    {
        return in_array($column, self::REQUIRED_COLUMNS, true)
            || in_array($column, self::OPTIONAL_COLUMNS, true);
    }

    /**
     * A quoted field may contain line breaks, so one record can span several lines of the file.
     *
     * @param  array<int, string|null>  $fields
     */
    private static function countPhysicalLines(array $fields): int
    {
        $lineBreaks = 0;

        foreach ($fields as $field) {
            $lineBreaks += substr_count($field ?? '', "\n");
        }

        return 1 + $lineBreaks;
    }

    private static function convertToUtf8(string $value, string $encoding): string
    {
        if ($encoding === 'utf-8') {
            return $value;
        }

        return mb_convert_encoding($value, 'UTF-8', $encoding);
    }
}
