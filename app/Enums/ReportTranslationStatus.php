<?php

declare(strict_types=1);

namespace App\Enums;

enum ReportTranslationStatus: string
{
    // The model answered; a null text means the comment is already in that language.
    case Done = 'done';
    // Nothing to send to the model: no letters, or too long.
    case Skipped = 'skipped';
    // The model could not be reached, or its answer was rejected.
    case Failed = 'failed';
}
