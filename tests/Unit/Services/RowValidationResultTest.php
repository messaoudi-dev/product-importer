<?php

use App\Services\RowValidationResult;

it('refuses to build an invalid result without errors', function () {
    RowValidationResult::invalid([]);
})->throws(LogicException::class, 'An invalid row needs at least one error.');
