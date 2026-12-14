<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Translation\ReportTranslator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Queue;

final class TranslationsSync extends Command
{
    protected $signature = 'translations:sync
        {--limit=500 : Most comments to queue in one run}
        {--dry-run : Only count the comments that need a translation}';

    protected $description = 'Queue report comments that have no up-to-date translation, newest first';

    public function handle(ReportTranslator $translator): int
    {
        $pending = $translator->pending();

        if ($this->option('dry-run')) {
            $this->info($pending->count().' comments need a translation.');

            return self::SUCCESS;
        }

        if (! $translator->enabled()) {
            $this->info('Translation is switched off (TRANSLATION_ENABLED).');

            return self::SUCCESS;
        }

        $waiting = Queue::connection(config('translation.queue_connection'))->size(config('translation.queue'));

        // Queueing the same comments again every hour would only pile up while no worker is running.
        if ($waiting > 0) {
            $this->info("{$waiting} translation jobs are still waiting; nothing queued.");

            return self::SUCCESS;
        }

        $queued = 0;

        foreach ($pending->latest('reports.id')->limit(max(1, (int) $this->option('limit')))->with('translation')->get() as $report) {
            $queued += (int) $translator->queue($report);
        }

        $this->info("Queued {$queued} comments for translation.");

        return self::SUCCESS;
    }
}
