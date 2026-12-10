<?php

namespace App\Services;

use LogicException;

/**
 * The check digit of a GTIN-13, the current name of the EAN-13. Named after the format, not the field,
 * like GermanPriceParser: supplier files call the column "ean".
 */
class Gtin13
{
    /**
     * @throws LogicException if the value is not exactly 13 digits: the field rule for ean rejects that before,
     *                        so reaching this is a bug in the code, not a problem in the file
     */
    public function hasValidCheckDigit(string $gtin): bool
    {
        if (! preg_match('/^\d{13}$/', $gtin)) {
            throw new LogicException(sprintf('A GTIN-13 has exactly 13 digits, "%s" does not.', $gtin));
        }

        // The first twelve digits are weighted 1, 3, 1, 3, ... from the left.
        $weightedSum = 0;

        for ($position = 0; $position < 12; $position++) {
            $weightedSum += (int) $gtin[$position] * ($position % 2 === 0 ? 1 : 3);
        }

        // The check digit tops the sum up to the next multiple of ten. A sum that is already one needs 0, not 10.
        $expectedCheckDigit = (10 - $weightedSum % 10) % 10;

        return (int) $gtin[12] === $expectedCheckDigit;
    }
}
