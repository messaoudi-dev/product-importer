<?php

namespace App\Services;

use InvalidArgumentException;
use LogicException;

/**
 * Turns a German price like "1.299,90" into cents, following the five steps in CLAUDE.md in their fixed order.
 */
class GermanPriceParser
{
    /**
     * 1.000.000,00 Euro. A business limit, not a technical one: it keeps the run from breaking on a database error.
     */
    public const int MAX_PRICE_CENTS = 100_000_000;

    private const string PATTERN_WITH_THOUSANDS_SEPARATORS = '/^\d{1,3}(\.\d{3})*(,\d{1,2})?$/';

    private const string PATTERN_WITHOUT_THOUSANDS_SEPARATORS = '/^\d+(,\d{1,2})?$/';

    /**
     * @throws InvalidArgumentException with an English message if the price is invalid
     * @throws LogicException if the format check and the numeric check contradict each other (a bug in this class)
     */
    public function toCents(string $rawPrice): int
    {
        // Step 1: trim.
        $price = trim($rawPrice);

        // Step 2: check the format. Without it, the English "199.90" would become 19990 in step 3.
        if ($price === '') {
            throw new InvalidArgumentException('The price is required.');
        }

        if (! preg_match(self::PATTERN_WITH_THOUSANDS_SEPARATORS, $price)
            && ! preg_match(self::PATTERN_WITHOUT_THOUSANDS_SEPARATORS, $price)) {
            throw new InvalidArgumentException(sprintf('The price "%s" is not in German format (e.g. 1.299,90).', $price));
        }

        // Step 3: normalize. Remove thousands separators, then turn the decimal comma into a point.
        $normalized = str_replace(['.', ','], ['', '.'], $price);

        // Step 4: invariant, not a data check. Step 2 only lets digits, points and commas through.
        if (! is_numeric($normalized) || (float) $normalized < 0) {
            throw new LogicException(sprintf(
                'The price "%s" passed the format check but is not a number of at least 0; the format patterns are wrong.',
                $price,
            ));
        }

        // Step 5: convert with round(), never a plain cast: (int) (19.99 * 100) is 1998.
        $cents = round((float) $normalized * 100);

        // Checked before the int cast: a float beyond the int range would not convert reliably.
        if ($cents > self::MAX_PRICE_CENTS) {
            throw new InvalidArgumentException('The price must not exceed 1.000.000,00.');
        }

        return (int) $cents;
    }
}
