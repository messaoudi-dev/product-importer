<?php

namespace App\Enums;

/**
 * The status of an import run. The values are the strings stored in import_runs.status.
 */
enum ImportStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Completed = 'completed';
    case Failed = 'failed';
}
