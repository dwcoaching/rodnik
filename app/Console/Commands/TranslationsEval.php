<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Contracts\CommentTranslator;
use App\Models\Report;
use App\Services\Translation\ReportTranslator;
use App\Services\Translation\TranslationFailed;
use Illuminate\Console\Command;

final class TranslationsEval extends Command
{
    protected $signature = 'translations:eval
        {--limit=10 : Number of random comments to translate}
        {--report=* : Translate these report IDs instead of random ones}
        {--save : Store the translations, as the queue worker would}';

    protected $description = 'Translate a sample of report comments now and print them next to the originals';

    public function handle(CommentTranslator $commentTranslator, ReportTranslator $reportTranslator): int
    {
        $ids = array_map('intval', $this->option('report'));

        $reports = $ids !== []
            ? Report::query()->whereKey($ids)->get()
            : Report::query()->visible()
                ->whereNotNull('comment')
                ->whereRaw("comment REGEXP '[[:alpha:]]'")
                ->inRandomOrder()
                ->limit(max(1, (int) $this->option('limit')))
                ->get();

        $this->line('Model: '.config('translation.model').', prompt version '.config('translation.prompt_version'));
        $cost = 0.0;
        $failed = 0;

        foreach ($reports as $report) {
            if (! $report->hasComment()) {
                continue;
            }

            $this->newLine();
            $this->line("<options=bold>Report #{$report->id}</>");
            $this->line($report->comment);

            try {
                if ($this->option('save')) {
                    $translation = $reportTranslator->translate($report);
                    $source = $translation->source_locale ?? '-';
                    $texts = [];

                    foreach (config('translation.locales') as $locale) {
                        $texts[$locale] = $translation?->text($locale);
                    }

                    $this->line('<comment>'.($translation?->status->value ?? 'not stored')." · source: {$source}</comment>");
                } else {
                    $result = $commentTranslator->translate($report->comment, $reportTranslator->about($report));
                    $texts = $result->texts;
                    $cost += $result->cost ?? 0.0;

                    $this->line("<comment>source: {$result->sourceLocale} · model: {$result->model}</comment>");
                }
            } catch (TranslationFailed $exception) {
                $failed++;
                $this->error($exception->getMessage());

                if (! $exception->retryable && str_contains($exception->getMessage(), 'OpenRouter')) {
                    return self::FAILURE;
                }

                continue;
            }

            foreach ($texts as $locale => $text) {
                $this->line("<info>{$locale}:</info> ".($text ?? '(original)'));
            }
        }

        $this->newLine();
        $this->line($reports->count()." comments, {$failed} failed".($cost > 0 ? ', cost $'.number_format($cost, 4) : ''));

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
