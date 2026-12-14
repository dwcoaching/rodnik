<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Report;
use App\Services\Translation\ReportTranslator;

final class ReportObserver
{
    public function created(Report $report): void
    {
        app(ReportTranslator::class)->queue($report);
    }

    public function updated(Report $report): void
    {
        if ($report->wasChanged('comment')) {
            // The old translation describes the old comment.
            app(ReportTranslator::class)->redo($report);
        } elseif ($report->wasChanged('hidden_at')) {
            app(ReportTranslator::class)->queue($report);
        }
    }
}
