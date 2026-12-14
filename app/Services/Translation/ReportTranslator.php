<?php

declare(strict_types=1);

namespace App\Services\Translation;

use App\Contracts\CommentTranslator;
use App\Enums\ReportState;
use App\Enums\ReportTranslationStatus;
use App\Jobs\TranslateReportComment;
use App\Models\Report;
use App\Models\ReportTranslation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;

/**
 * Keeps report_translations in step with report comments.
 */
final class ReportTranslator
{
    public function __construct(private readonly CommentTranslator $translator) {}

    public function enabled(): bool
    {
        return (bool) config('translation.enabled');
    }

    /** Whether the report's comment already has an up-to-date translation, or an up-to-date decision to skip it. */
    public function isCurrent(Report $report): bool
    {
        $translation = $report->currentTranslation();

        return $translation !== null
            && $translation->status !== ReportTranslationStatus::Failed
            && $translation->prompt_version >= (int) config('translation.prompt_version');
    }

    /**
     * Publicly visible reports whose comment has no up-to-date translation: never translated,
     * edited since, made with an older prompt, or failed more than a day ago.
     *
     * @return Builder<Report>
     */
    public function pending(): Builder
    {
        return Report::query()
            ->visible()
            ->select('reports.*')
            ->whereNotNull('reports.comment')
            ->where('reports.comment', '!=', '')
            ->leftJoin('report_translations', 'report_translations.report_id', '=', 'reports.id')
            ->where(fn (Builder $query) => $query
                ->whereNull('report_translations.id')
                ->orWhereRaw('report_translations.source_hash <> SHA2(reports.comment, 256)')
                ->orWhere(fn (Builder $query) => $query
                    ->where('report_translations.status', '!=', ReportTranslationStatus::Failed->value)
                    ->where('report_translations.prompt_version', '<', (int) config('translation.prompt_version')))
                ->orWhere(fn (Builder $query) => $query
                    ->where('report_translations.status', ReportTranslationStatus::Failed->value)
                    ->where('report_translations.attempts', '<', (int) config('translation.max_attempts'))
                    ->where('report_translations.updated_at', '<', now()->subDay())));
    }

    /**
     * Send the report's comment to the translation queue when it needs a translation.
     */
    public function queue(Report $report): bool
    {
        if (! $this->enabled() || ! $report->hasComment() || ! $report->isVisible() || $this->isCurrent($report)) {
            return false;
        }

        TranslateReportComment::dispatch((int) $report->id, $report->commentHash())
            ->onConnection(config('translation.queue_connection'))
            ->onQueue(config('translation.queue'))
            ->afterCommit();

        return true;
    }

    /**
     * Drop the stored translation and queue the comment again.
     */
    public function redo(Report $report): bool
    {
        $report->translation()->delete();
        $report->unsetRelation('translation');

        return $this->queue($report);
    }

    /**
     * Translate the report's comment now and store the result.
     *
     * @return ReportTranslation|null Null when the comment is empty or was edited meanwhile.
     *
     * @throws TranslationFailed
     */
    public function translate(Report $report): ?ReportTranslation
    {
        $comment = $report->comment;
        $hash = $report->commentHash();

        if (! is_string($comment) || $hash === null) {
            return null;
        }

        if (preg_match('/\p{L}/u', $comment) !== 1 || mb_strlen($comment) > (int) config('translation.max_length')) {
            return $this->store($report, $hash, ['status' => ReportTranslationStatus::Skipped]);
        }

        $result = $this->translator->translate($comment, $this->about($report));

        Log::info('Report comment translated', [
            'report_id' => $report->id,
            'source_locale' => $result->sourceLocale,
            'model' => $result->model,
            'cost' => $result->cost,
        ]);

        $texts = [];

        foreach (config('translation.locales') as $locale) {
            $texts['comment_'.$locale] = $result->texts[$locale] ?? null;
        }

        return $this->store($report, $hash, [
            'status' => ReportTranslationStatus::Done,
            'source_locale' => $result->sourceLocale,
            'model' => $result->model,
            ...$texts,
        ]);
    }

    /**
     * What the model is told about the report besides its comment: the kind of source
     * and the conditions the visitor marked.
     */
    public function about(Report $report): ?string
    {
        $type = $report->spring()->value('type');

        $facts = array_filter([
            'Source type' => is_string($type) ? $type : null,
            'Reported state' => match ($report->state) {
                ReportState::Running => 'water is running',
                ReportState::Dripping => 'water is dripping',
                ReportState::Dry => 'dry',
                ReportState::NotFound => 'the source was not found',
                null => null,
            },
            'Reported water quality' => $report->quality?->value,
        ]);

        if ($facts === []) {
            return null;
        }

        return implode(' ', array_map(
            fn (string $name, string $fact): string => "{$name}: {$fact}.",
            array_keys($facts),
            $facts,
        ));
    }

    /**
     * Remember that the comment with this hash could not be translated, so that
     * translations:sync retries it later instead of at once.
     */
    public function recordFailure(int $reportId, string $hash, string $error): void
    {
        $report = Report::find($reportId);

        if ($report === null || $report->commentHash() !== $hash) {
            return;
        }

        $existing = $report->currentTranslation();

        // A failed redo (after a prompt change) keeps the translation that is already shown.
        if ($existing !== null && $existing->status !== ReportTranslationStatus::Failed) {
            return;
        }

        $this->store($report, $hash, [
            'status' => ReportTranslationStatus::Failed,
            'attempts' => ($existing->attempts ?? 0) + 1,
            'last_error' => mb_substr($error, 0, 2000),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function store(Report $report, string $hash, array $attributes): ?ReportTranslation
    {
        // The comment may have been edited while the model was working; its translation is another job's.
        $comment = Report::query()->whereKey($report->id)->value('comment');

        if (! is_string($comment) || hash('sha256', $comment) !== $hash) {
            return null;
        }

        $empty = ['source_locale' => null, 'model' => null, 'attempts' => 0, 'last_error' => null];

        foreach (config('translation.locales') as $locale) {
            $empty['comment_'.$locale] = null;
        }

        $translation = ReportTranslation::updateOrCreate(['report_id' => $report->id], [
            ...$empty,
            ...$attributes,
            'source_hash' => $hash,
            'prompt_version' => (int) config('translation.prompt_version'),
        ]);

        $report->setRelation('translation', $translation);

        return $translation;
    }
}
