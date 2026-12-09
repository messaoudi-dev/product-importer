<?php

namespace App\Services;

use LogicException;

/**
 * The outcome of validating one CSV row. Built only through valid() or invalid(),
 * so "no attributes" and "has errors" can never disagree.
 *
 * @phpstan-type ProductAttributes array{sku: string, name: string, description: ?string, price_cents: int, currency: string, stock: int, ean: ?string, active: bool}
 * @phpstan-type FieldError array{field: string, value: ?string, message: string}
 */
final readonly class RowValidationResult
{
    /**
     * @param  ProductAttributes|null  $attributes
     * @param  list<FieldError>  $errors
     */
    private function __construct(
        public ?array $attributes,
        public ?string $categoryName,
        public array $errors,
    ) {}

    /**
     * @param  ProductAttributes  $attributes
     */
    public static function valid(array $attributes, ?string $categoryName): self
    {
        return new self($attributes, $categoryName, []);
    }

    /**
     * @param  list<FieldError>  $errors
     */
    public static function invalid(array $errors): self
    {
        if ($errors === []) {
            throw new LogicException('An invalid row needs at least one error.');
        }

        return new self(null, null, $errors);
    }

    public function isValid(): bool
    {
        return $this->errors === [];
    }
}
