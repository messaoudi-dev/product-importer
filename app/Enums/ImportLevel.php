<?php

namespace App\Enums;

/**
 * The level of an import_errors entry: an error discards the line, a warning keeps it.
 */
enum ImportLevel: string
{
    case Error = 'error';
    case Warning = 'warning';
}
