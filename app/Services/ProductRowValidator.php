<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * Checks one CSV row against the field rules in CLAUDE.md and turns it into product attributes.
 * Every field is checked, so the operator sees all problems of a line at once; at most one error per field.
 *
 * @phpstan-import-type FieldError from RowValidationResult
 */
class ProductRowValidator
{
    /**
     * A business limit, like the price limit: it keeps the run from breaking on a database error.
     */
    public const int MAX_STOCK = 1_000_000;

    /**
     * @var list<string>
     */
    private const array ACTIVE_TRUE = ['1', 'true', 'ja', 'yes'];

    /**
     * @var list<string>
     */
    private const array ACTIVE_FALSE = ['0', 'false', 'nein', 'no'];

    public function __construct(private readonly GermanPriceParser $priceParser) {}

    /**
     * @param  array<string, string>  $row  one record from ProductCsvReader::rows()
     */
    public function validate(array $row): RowValidationResult
    {
        /** @var list<FieldError> $errors */
        $errors = [];

        // Each check appends its error and returns the cleaned value. None of them returns early.
        $sku = $this->checkRequiredText($row, 'sku', 'SKU', 64, $errors);
        $name = $this->checkRequiredText($row, 'name', 'name', 255, $errors);
        $priceCents = $this->checkPrice($row, $errors);
        $stock = $this->checkStock($row, $errors);
        $ean = $this->checkEan($row, $errors);
        $currency = $this->checkCurrency($row, $errors);
        $categoryName = $this->checkCategory($row, $errors);
        $active = $this->checkActive($row, $errors);

        if ($errors !== []) {
            return RowValidationResult::invalid($errors);
        }

        return RowValidationResult::valid([
            'sku' => $sku,
            'name' => $name,
            'description' => $this->valueOf($row, 'description'),
            'price_cents' => $priceCents,
            'currency' => $currency,
            'stock' => $stock,
            'ean' => $ean,
            'active' => $active,
        ], $categoryName);
    }

    /**
     * @param  list<FieldError>  $errors
     */
    private function checkRequiredText(array $row, string $field, string $label, int $maxLength, array &$errors): ?string
    {
        $value = $this->valueOf($row, $field);

        if ($value === null) {
            $errors[] = $this->error($field, null, "The {$label} is required.");
        } elseif (mb_strlen($value) > $maxLength) {
            $errors[] = $this->error($field, $value, "The {$label} must not exceed {$maxLength} characters.");
        }

        return $value;
    }

    /**
     * @param  list<FieldError>  $errors
     */
    private function checkPrice(array $row, array &$errors): ?int
    {
        $value = $this->valueOf($row, 'price');

        try {
            return $this->priceParser->toCents($value ?? '');
        } catch (InvalidArgumentException $exception) {
            $errors[] = $this->error('price', $value, $exception->getMessage());

            return null;
        }
    }

    /**
     * @param  list<FieldError>  $errors
     */
    private function checkStock(array $row, array &$errors): ?int
    {
        $value = $this->valueOf($row, 'stock');

        if ($value === null) {
            $errors[] = $this->error('stock', null, 'The stock is required.');

            return null;
        }

        // Digits only: "1.000" could mean 1000 or a mistyped 1,000, so it is rejected.
        if (! preg_match('/^\d+$/', $value)) {
            $errors[] = $this->error('stock', $value, 'The stock must be a whole number of at least 0.');

            return null;
        }

        // Compared before the int cast, like the price limit.
        if ((float) $value > self::MAX_STOCK) {
            $errors[] = $this->error('stock', $value, 'The stock must not exceed 1000000.');

            return null;
        }

        return (int) $value;
    }

    /**
     * @param  list<FieldError>  $errors
     */
    private function checkEan(array $row, array &$errors): ?string
    {
        $value = $this->valueOf($row, 'ean');

        if ($value !== null && ! preg_match('/^\d{13}$/', $value)) {
            $errors[] = $this->error('ean', $value, 'The EAN must consist of exactly 13 digits.');
        }

        return $value;
    }

    /**
     * @param  list<FieldError>  $errors
     */
    private function checkCurrency(array $row, array &$errors): string
    {
        $value = $this->valueOf($row, 'currency');

        if ($value === null) {
            return 'EUR';
        }

        if (! preg_match('/^[A-Za-z]{3}$/', $value)) {
            $errors[] = $this->error('currency', $value, 'The currency must consist of exactly 3 letters.');
        }

        // "eur" is unambiguous, so it is normalized instead of rejected.
        return strtoupper($value);
    }

    /**
     * @param  list<FieldError>  $errors
     */
    private function checkCategory(array $row, array &$errors): ?string
    {
        $value = $this->valueOf($row, 'category');

        if ($value !== null && mb_strlen($value) > 255) {
            $errors[] = $this->error('category', $value, 'The category must not exceed 255 characters.');
        }

        return $value;
    }

    /**
     * @param  list<FieldError>  $errors
     */
    private function checkActive(array $row, array &$errors): bool
    {
        $value = $this->valueOf($row, 'active');

        if ($value === null) {
            return true;
        }

        $normalized = mb_strtolower($value);

        if (in_array($normalized, self::ACTIVE_TRUE, true)) {
            return true;
        }

        if (in_array($normalized, self::ACTIVE_FALSE, true)) {
            return false;
        }

        // Guessing is more dangerous than rejecting: active decides whether the product is visible in the shop.
        $errors[] = $this->error('active', $value, sprintf(
            'The value "%s" for active is not recognized. Use %s or %s.',
            $value,
            implode(', ', self::ACTIVE_TRUE),
            implode(', ', self::ACTIVE_FALSE),
        ));

        return true;
    }

    /**
     * The trimmed value, or null if the field is empty or missing: "not set" has only one representation.
     */
    private function valueOf(array $row, string $field): ?string
    {
        $value = trim($row[$field] ?? '');

        return $value === '' ? null : $value;
    }

    /**
     * @return FieldError
     */
    private function error(string $field, ?string $value, string $message): array
    {
        return ['field' => $field, 'value' => $value, 'message' => $message];
    }
}
