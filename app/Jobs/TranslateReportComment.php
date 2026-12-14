<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Report;
use App\Services\Translation\ReportTranslator;
use App\Services\Translation\TranslationFailed;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

final class TranslateReportComment implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 4;

    // Two requests to the model at most; below the database queue's retry_after of 90 seconds.
    public int $timeout = 80;

    /**
     * @param  string  $sourceHash  Hash of the comment to translate; an edited comment gets a job of its own.
     */
    public function __construct(public int $reportId, public string $sourceHash) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 1800];
    }

    public function handle(ReportTranslator $translator): void
    {
        $report = Report::find($this->reportId);

        // Switching translation off also stops the jobs already waiting.
        if (
            ! $translator->enabled()
            || $report === null
            || ! $report->isVisible()
            || $report->commentHash() !== $this->sourceHash
            || $translator->isCurrent($report)
        ) {
            return;
        }

        try {
            $translator->translate($report);
        } catch (TranslationFailed $exception) {
            if (! $exception->retryable) {
                $this->fail($exception);

                return;
            }

            if ($exception->retryAfter !== null && $this->attempts() < $this->tries) {
                $this->release($exception->retryAfter);

                return;
            }

            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        app(ReportTranslator::class)->recordFailure(
            $this->reportId,
            $this->sourceHash,
            $exception?->getMessage() ?? 'The translation worker stopped.',
        );
    }
}
