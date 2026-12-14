<?php

declare(strict_types=1);

use App\Contracts\CommentTranslator;
use App\Enums\ReportTranslationStatus;
use App\Jobs\TranslateReportComment;
use App\Livewire\Reports\Show as ShowReport;
use App\Models\Report;
use App\Models\ReportTranslation;
use App\Models\Spring;
use App\Models\User;
use App\Services\Translation\ReportTranslator;
use App\Services\Translation\TranslationFailed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config([
        'translation.enabled' => true,
        'translation.model' => 'vendor/primary',
        'translation.fallback_models' => ['vendor/fallback'],
        'translation.prompt_version' => 3,
        'services.openrouter.key' => 'test-key',
        'services.openrouter.proxy' => null,
    ]);

    Http::preventStrayRequests();
});

/** The body OpenRouter returns for a model answer. */
function openRouterAnswer(array $answer): array
{
    return [
        'model' => 'vendor/primary',
        'choices' => [['message' => ['content' => json_encode($answer, JSON_UNESCAPED_UNICODE)]]],
        'usage' => ['cost' => 0.002],
    ];
}

/** A report saved without the observer, so nothing is queued for it. */
function reportWithComment(?string $comment, array $attributes = []): Report
{
    return Report::withoutEvents(fn (): Report => Report::factory()->create(['comment' => $comment, ...$attributes]));
}

function storedTranslation(Report $report, array $attributes = []): ReportTranslation
{
    return ReportTranslation::create([
        'report_id' => $report->id,
        'source_hash' => $report->commentHash(),
        'source_locale' => 'ru',
        'comment_ru' => null,
        'comment_en' => 'There is water.',
        'status' => ReportTranslationStatus::Done,
        'prompt_version' => 3,
        ...$attributes,
    ]);
}

test('a request to the model carries the key, the model list, the schema and the proxy', function () {
    config(['services.openrouter.proxy' => 'http://user:secret@proxy.test:3128']);
    $proxy = null;

    Http::fake(function (Request $request, array $options) use (&$proxy) {
        $proxy = $options['proxy'] ?? null;

        return Http::response(openRouterAnswer(['source_language' => 'ru', 'ru' => null, 'en' => 'There is water.']));
    });

    app(CommentTranslator::class)->translate('Вода есть');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://openrouter.ai/api/v1/chat/completions'
        && $request->hasHeader('Authorization', 'Bearer test-key')
        && $request['models'] === ['vendor/primary', 'vendor/fallback']
        && $request['response_format']['json_schema']['strict'] === true
        && array_keys($request['response_format']['json_schema']['schema']['properties']) === ['source_language', 'ru', 'en']
        && str_contains($request['messages'][1]['content'], 'Вода есть'));

    expect($proxy)->toBe('http://user:secret@proxy.test:3128');
});

test('the model is reached directly when no proxy is configured', function () {
    $options = null;

    Http::fake(function (Request $request, array $requestOptions) use (&$options) {
        $options = $requestOptions;

        return Http::response(openRouterAnswer(['source_language' => 'en', 'ru' => 'Вода есть.', 'en' => null]));
    });

    app(CommentTranslator::class)->translate('There is water');

    expect($options)->not->toHaveKey('proxy');
});

test('a comment is never reworded in its own language', function () {
    Http::fake(['*' => Http::response(openRouterAnswer([
        'source_language' => 'RU',
        'ru' => 'Вода есть, проще говоря.',
        'en' => 'There is water.',
    ]))]);

    $result = app(CommentTranslator::class)->translate('Водичка имеется!');

    expect($result->sourceLocale)->toBe('ru')
        ->and($result->texts)->toBe(['ru' => null, 'en' => 'There is water.'])
        ->and($result->model)->toBe('vendor/primary')
        ->and($result->cost)->toBe(0.002);
});

test('a comment in a third language is translated into both interface languages', function () {
    Http::fake(['*' => Http::response(openRouterAnswer([
        'source_language' => 'de',
        'ru' => 'Вода чистая.',
        'en' => 'The water is clean.',
    ]))]);

    $result = app(CommentTranslator::class)->translate('Das Wasser ist sauber');

    expect($result->sourceLocale)->toBe('de')
        ->and($result->texts)->toBe(['ru' => 'Вода чистая.', 'en' => 'The water is clean.']);
});

test('a translation that loses a number goes back to the model with the reason', function () {
    Http::fakeSequence()
        ->push(openRouterAnswer(['source_language' => 'ru', 'ru' => null, 'en' => 'The well is seven meters deep.']))
        ->push(openRouterAnswer(['source_language' => 'ru', 'ru' => null, 'en' => 'The well is 7 meters deep.']));

    $result = app(CommentTranslator::class)->translate('Глубина колодца 7 метров');

    expect($result->texts['en'])->toBe('The well is 7 meters deep.');

    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request): bool => count($request['messages']) === 4
        && str_contains($request['messages'][3]['content'], 'lost these numbers from the comment: 7'));
});

test('an answer rejected twice fails for good', function (array $answer, string $reason) {
    Http::fake(['*' => Http::response(openRouterAnswer($answer))]);

    try {
        app(CommentTranslator::class)->translate('Вода есть, но напор слабый, набирать долго');
        $this->fail('The translation was accepted.');
    } catch (TranslationFailed $exception) {
        expect($exception->retryable)->toBeFalse()
            ->and($exception->getMessage())->toContain($reason);
    }

    Http::assertSentCount(2);
})->with([
    'missing translation' => [['source_language' => 'ru', 'ru' => null, 'en' => null], 'The English translation is missing.'],
    'wrong script' => [['source_language' => 'ru', 'ru' => null, 'en' => 'Вода есть, но напор слабый'], 'is not written in English.'],
    'far too short' => [['source_language' => 'ru', 'ru' => null, 'en' => 'Water.'], 'is much shorter than the comment'],
    'far too long' => [['source_language' => 'ru', 'ru' => null, 'en' => str_repeat('There is water. ', 20)], 'is much longer than the comment'],
]);

test('a translation that rewrites a hashtag goes back to the model', function () {
    Http::fakeSequence()
        ->push(openRouterAnswer(['source_language' => 'ru', 'ru' => null, 'en' => 'Flow: 1 l in 3 seconds. Flow monitoring.']))
        ->push(openRouterAnswer(['source_language' => 'ru', 'ru' => null, 'en' => "Flow: 1 l in 3 seconds.\n#monitoringdebit"]));

    $result = app(CommentTranslator::class)->translate("Дебит 1 л за 3 секунды\n#monitoringdebit");

    expect($result->texts['en'])->toBe("Flow: 1 l in 3 seconds.\n#monitoringdebit");

    Http::assertSent(fn (Request $request): bool => count($request['messages']) === 4
        && str_contains($request['messages'][3]['content'], 'lost or changed these hashtags: #monitoringdebit'));
});

test('hashtags and links do not count against the language of a translation', function () {
    $answer = ['source_language' => 'fr', 'ru' => "Дебит: 1 л за 3 с\n#monitoringdebit #monitoringEC #monitoringpH https://example.test/measurements", 'en' => "Flow: 1 l in 3 s\n#monitoringdebit #monitoringEC #monitoringpH https://example.test/measurements"];
    Http::fake(['*' => Http::response(openRouterAnswer($answer))]);

    $result = app(CommentTranslator::class)->translate("Debit 1l en 3sec\n#monitoringdebit #monitoringEC #monitoringpH https://example.test/measurements");

    expect($result->texts['ru'])->toBe($answer['ru']);
    Http::assertSentCount(1);
});

test('the model is told what kind of source and report the comment belongs to', function () {
    $spring = Spring::factory()->create(['type' => 'Fountain']);
    $report = reportWithComment('Наконец-то работает', ['spring_id' => $spring->id, 'state' => 'running', 'quality' => 'good']);
    Http::fake(['*' => Http::response(openRouterAnswer(['source_language' => 'ru', 'ru' => null, 'en' => 'It works at last.']))]);

    app(ReportTranslator::class)->translate($report);

    Http::assertSent(fn (Request $request): bool => $request['messages'][1]['content']
        === "<about>Source type: Fountain. Reported state: water is running. Reported water quality: good.</about>\n<comment>\nНаконец-то работает\n</comment>");
});

test('nothing to translate is an accepted answer', function () {
    Http::fake(['*' => Http::response(openRouterAnswer(['source_language' => 'und', 'ru' => null, 'en' => null]))]);

    $result = app(CommentTranslator::class)->translate('Garmin');

    expect($result->sourceLocale)->toBe('und')
        ->and($result->texts)->toBe(['ru' => null, 'en' => null]);
});

test('provider errors say whether a retry can help', function (int $status, array $headers, bool $retryable, ?int $retryAfter) {
    Http::fake(['*' => Http::response(['error' => ['code' => $status, 'message' => 'Nope']], $status, $headers)]);

    try {
        app(CommentTranslator::class)->translate('Вода есть');
        $this->fail('The request succeeded.');
    } catch (TranslationFailed $exception) {
        expect($exception->retryable)->toBe($retryable)
            ->and($exception->retryAfter)->toBe($retryAfter)
            ->and($exception->getMessage())->toBe("OpenRouter answered {$status}: Nope");
    }
})->with([
    'rate limited' => [429, ['Retry-After' => '17'], true, 17],
    'provider down' => [502, [], true, null],
    'out of credits' => [402, [], false, null],
    'bad key' => [401, [], false, null],
]);

test('an error inside a successful response is still an error', function () {
    Http::fake(['*' => Http::response(['error' => ['code' => 503, 'message' => 'No provider']])]);

    expect(fn () => app(CommentTranslator::class)->translate('Вода есть'))
        ->toThrow(TranslationFailed::class, 'OpenRouter answered 503: No provider');
});

test('no request is made without an api key', function () {
    config(['services.openrouter.key' => null]);
    Http::fake();

    expect(fn () => app(CommentTranslator::class)->translate('Вода есть'))
        ->toThrow(TranslationFailed::class, 'The OpenRouter API key is not configured.');

    Http::assertNothingSent();
});

test('a new report with a comment is queued for translation on the translation queue', function () {
    Queue::fake();

    $report = Report::factory()->create(['comment' => 'Вода есть']);

    Queue::assertPushed(TranslateReportComment::class, fn (TranslateReportComment $job): bool => $job->reportId === $report->id
        && $job->sourceHash === hash('sha256', 'Вода есть')
        && $job->connection === 'database'
        && $job->queue === 'translation');
});

test('reports that need no translation are not queued', function (array $attributes, bool $enabled) {
    config(['translation.enabled' => $enabled]);
    Queue::fake();

    Report::factory()->create($attributes);

    Queue::assertNothingPushed();
})->with([
    'no comment' => [['comment' => null], true],
    'empty comment' => [['comment' => ''], true],
    'hidden report' => [['comment' => 'Вода есть', 'hidden_at' => '2026-01-01 00:00:00'], true],
    'imported from OSM' => [['comment' => 'Вода есть', 'from_osm' => true], true],
    'translation switched off' => [['comment' => 'Вода есть'], false],
]);

test('editing the comment drops its translation and queues the new text', function () {
    $report = reportWithComment('Вода есть');
    storedTranslation($report);
    Queue::fake();

    $report->comment = 'Воды нет';
    $report->save();

    expect(ReportTranslation::count())->toBe(0)
        ->and($report->translatedComment('en'))->toBeNull();

    Queue::assertPushed(TranslateReportComment::class, fn (TranslateReportComment $job): bool => $job->sourceHash === hash('sha256', 'Воды нет'));
});

test('saving a report without touching the comment keeps its translation', function () {
    $report = reportWithComment('Вода есть');
    storedTranslation($report);
    Queue::fake();

    $report->littered = true;
    $report->save();

    expect($report->fresh()->translatedComment('en'))->toBe('There is water.');
    Queue::assertNothingPushed();
});

test('a report that becomes visible again is queued', function () {
    $report = reportWithComment('Вода есть', ['hidden_at' => now()]);
    Queue::fake();

    $report->hidden_at = null;
    $report->save();

    Queue::assertPushed(TranslateReportComment::class, 1);
});

test('the job stores the translation with the model and prompt version', function () {
    $report = reportWithComment('Вода есть');
    Http::fake(['*' => Http::response(openRouterAnswer(['source_language' => 'ru', 'ru' => null, 'en' => 'There is water.']))]);

    TranslateReportComment::dispatchSync($report->id, $report->commentHash());

    $translation = $report->fresh()->translation;

    expect($translation->status)->toBe(ReportTranslationStatus::Done)
        ->and($translation->source_hash)->toBe(hash('sha256', 'Вода есть'))
        ->and($translation->source_locale)->toBe('ru')
        ->and($translation->comment_ru)->toBeNull()
        ->and($translation->comment_en)->toBe('There is water.')
        ->and($translation->model)->toBe('vendor/primary')
        ->and($translation->prompt_version)->toBe(3);
});

test('the job does nothing for a stale, hidden, translated or switched-off comment', function (Closure $arrange) {
    $report = reportWithComment('Вода есть');
    $hash = $report->commentHash();
    $arrange($report);
    Http::fake();

    TranslateReportComment::dispatchSync($report->id, $hash);

    Http::assertNothingSent();
})->with([
    'comment edited meanwhile' => [fn (Report $report) => Report::whereKey($report->id)->update(['comment' => 'Воды нет'])],
    'report hidden meanwhile' => [fn (Report $report) => Report::whereKey($report->id)->update(['hidden_at' => now()])],
    'already translated' => [fn (Report $report) => storedTranslation($report)],
    'translation switched off' => [fn () => config(['translation.enabled' => false])],
    'report deleted' => [fn (Report $report) => Report::whereKey($report->id)->delete()],
]);

test('a comment without letters is marked as skipped without asking the model', function () {
    $report = reportWithComment('👍 10/10 !!!');
    Http::fake();

    TranslateReportComment::dispatchSync($report->id, $report->commentHash());

    Http::assertNothingSent();
    expect($report->fresh()->translation->status)->toBe(ReportTranslationStatus::Skipped)
        ->and($report->fresh()->translatedComment('en'))->toBeNull();
});

test('a failure that a retry cannot fix is recorded at once', function () {
    $report = reportWithComment('Вода есть');
    Http::fake(['*' => Http::response(['error' => ['code' => 402, 'message' => 'Insufficient credits']], 402)]);

    TranslateReportComment::dispatchSync($report->id, $report->commentHash());

    $translation = $report->fresh()->translation;

    expect($translation->status)->toBe(ReportTranslationStatus::Failed)
        ->and($translation->attempts)->toBe(1)
        ->and($translation->last_error)->toBe('OpenRouter answered 402: Insufficient credits')
        ->and($report->fresh()->translatedComment('en'))->toBeNull();

    Http::assertSentCount(1);
});

test('a failed redo keeps the translation that is already shown', function () {
    $report = reportWithComment('Вода есть');
    storedTranslation($report, ['prompt_version' => 2]);
    Http::fake(['*' => Http::response(['error' => ['code' => 402, 'message' => 'Insufficient credits']], 402)]);

    TranslateReportComment::dispatchSync($report->id, $report->commentHash());

    expect($report->fresh()->translation->status)->toBe(ReportTranslationStatus::Done)
        ->and($report->fresh()->translatedComment('en'))->toBe('There is water.');
});

test('a translation is not stored for a comment edited while the model was working', function () {
    $report = reportWithComment('Вода есть');

    Http::fake(function () use ($report) {
        Report::whereKey($report->id)->update(['comment' => 'Воды нет']);

        return Http::response(openRouterAnswer(['source_language' => 'ru', 'ru' => null, 'en' => 'There is water.']));
    });

    expect(app(ReportTranslator::class)->translate($report))->toBeNull()
        ->and(ReportTranslation::count())->toBe(0);
});

test('translations:sync queues only the comments without an up-to-date translation', function () {
    $never = reportWithComment('Никогда не переводили');
    $current = reportWithComment('Перевод актуален');
    storedTranslation($current);
    $edited = reportWithComment('Комментарий поправили');
    storedTranslation($edited, ['source_hash' => hash('sha256', 'Старый текст')]);
    $oldPrompt = reportWithComment('Переведено старым промптом');
    storedTranslation($oldPrompt, ['prompt_version' => 2]);
    $failedLongAgo = reportWithComment('Сбой позавчера');
    storedTranslation($failedLongAgo, ['status' => ReportTranslationStatus::Failed, 'attempts' => 1, 'comment_en' => null]);
    ReportTranslation::where('report_id', $failedLongAgo->id)->update(['updated_at' => now()->subDays(2)]);
    $failedJustNow = reportWithComment('Сбой только что');
    storedTranslation($failedJustNow, ['status' => ReportTranslationStatus::Failed, 'attempts' => 1, 'comment_en' => null]);
    $gaveUp = reportWithComment('Сбой три раза');
    storedTranslation($gaveUp, ['status' => ReportTranslationStatus::Failed, 'attempts' => 3, 'comment_en' => null]);
    ReportTranslation::where('report_id', $gaveUp->id)->update(['updated_at' => now()->subDays(2)]);
    $skipped = reportWithComment('12345');
    storedTranslation($skipped, ['status' => ReportTranslationStatus::Skipped, 'comment_en' => null]);
    reportWithComment('Скрытый отчёт', ['hidden_at' => now()]);
    reportWithComment(null);
    Queue::fake();

    $this->artisan('translations:sync', ['--dry-run' => true])->expectsOutput('4 comments need a translation.')->assertSuccessful();
    Queue::assertNothingPushed();

    $this->artisan('translations:sync')->expectsOutput('Queued 4 comments for translation.')->assertSuccessful();

    $queued = Queue::pushed(TranslateReportComment::class)->map(fn (TranslateReportComment $job): int => $job->reportId)->sort()->values()->all();

    expect($queued)->toBe(collect([$never, $edited, $oldPrompt, $failedLongAgo])->map->id->sort()->values()->all());

    $this->artisan('translations:sync')->expectsOutput('4 translation jobs are still waiting; nothing queued.')->assertSuccessful();
});

test('translations:sync queues nothing while translation is switched off', function () {
    config(['translation.enabled' => false]);
    reportWithComment('Вода есть');
    Queue::fake();

    $this->artisan('translations:sync')->expectsOutput('Translation is switched off (TRANSLATION_ENABLED).')->assertSuccessful();

    Queue::assertNothingPushed();
});

test('a translated comment is rendered in the page language with the original alongside', function () {
    $report = reportWithComment("Вода есть.\nНапор слабый.");
    storedTranslation($report, ['comment_en' => "There is water.\nThe flow is weak."]);

    app()->setLocale('en');
    $html = Blade::render('<x-report-comment :report="$report" class="mt-2" />', ['report' => $report]);

    expect($html)
        ->toContain('<div class="translated-text__translation">There is water.<br />'."\n".'The flow is weak.</div>')
        ->toContain('<div class="translated-text__original"  lang="ru" >Вода есть.<br />'."\n".'Напор слабый.</div>')
        ->toContain('<span class="translated-text__translation">Translated</span><span class="translated-text__original">Original</span>')
        ->toContain('data-original-text-toggle')
        ->toContain('<span class="translated-text__translation">Show original</span><span class="translated-text__original">Show translation</span>');
});

test('a comment is rendered as written when there is nothing to show instead', function (Closure $arrange) {
    $report = reportWithComment('Вода есть');
    $arrange($report);

    app()->setLocale('en');
    $html = Blade::render('<x-report-comment :report="$report" class="mt-2" />', ['report' => $report->fresh()]);

    expect(mb_trim($html))->toBe('<div class="mt-2">Вода есть</div>');
})->with([
    'not translated yet' => [fn () => null],
    'translation of an older text' => [fn (Report $report) => storedTranslation($report, ['source_hash' => hash('sha256', 'Старый текст')])],
    'translation failed' => [fn (Report $report) => storedTranslation($report, ['status' => ReportTranslationStatus::Failed])],
    'translation equal to the comment' => [fn (Report $report) => storedTranslation($report, ['comment_en' => 'Вода есть'])],
]);

test('a comment already in the page language carries no badge', function () {
    $report = reportWithComment('Вода есть');
    storedTranslation($report);

    app()->setLocale('ru');
    $html = Blade::render('<x-report-comment :report="$report" />', ['report' => $report]);

    expect(mb_trim($html))->toBe('<div >Вода есть</div>');
});

test('report cards and teasers show the translation for the page language', function () {
    $long = str_repeat('Очень длинный комментарий. ', 10);
    $report = reportWithComment($long);
    storedTranslation($report, ['comment_en' => str_repeat('A very long comment. ', 10)]);
    app()->setLocale('en');

    Livewire::test(ShowReport::class, ['report' => $report])
        ->assertSee(mb_trim(str_repeat('A very long comment. ', 10)))
        ->assertSee('Show original');

    $teaser = Blade::render('<x-last-reports.teaser :report="$report" />', [
        'report' => $report->load(['spring', 'user', 'photos', 'translation']),
    ]);

    expect($teaser)
        ->toContain(Report::excerpt(str_repeat('A very long comment. ', 10)))
        ->toContain(Report::excerpt($long))
        ->not->toContain(mb_trim($long))
        ->toContain('Show original');
});

test('the spring history shows the translation for the page language', function () {
    $report = reportWithComment('Вода есть');
    storedTranslation($report);

    $this->actingAs(User::factory()->create())
        ->get(route('springs.history', $report->spring))
        ->assertSuccessful()
        ->assertSee('There is water.')
        ->assertSee('Show original');
});

test('the api returns the original comment with its language and translations', function () {
    $spring = Spring::factory()->create(['latitude' => '55.755800', 'longitude' => '37.617300']);
    $translated = reportWithComment('Вода есть', ['spring_id' => $spring->id, 'visited_at' => '2026-08-15']);
    storedTranslation($translated);
    reportWithComment('Not translated yet', ['spring_id' => $spring->id, 'visited_at' => '2026-08-10']);

    $this->getJson("/api/v1/springs/{$spring->id}")
        ->assertOk()
        ->assertJsonPath('data.reports.0.comment', 'Вода есть')
        ->assertJsonPath('data.reports.0.comment_language', 'ru')
        ->assertJsonPath('data.reports.0.comment_translations', ['ru' => null, 'en' => 'There is water.'])
        ->assertJsonPath('data.reports.1.comment', 'Not translated yet')
        ->assertJsonPath('data.reports.1.comment_language', null)
        ->assertJsonPath('data.reports.1.comment_translations', ['ru' => null, 'en' => null]);
});

test('a signed-in user saves the choice between original and translation', function () {
    $user = User::factory()->create();

    expect($user->prefers_original_text)->toBeNull();

    $this->actingAs($user)->postJson(route('preferences.original-text'), ['show_original' => true])->assertNoContent();
    expect($user->fresh()->prefers_original_text)->toBeTrue();

    $this->actingAs($user)->postJson(route('preferences.original-text'), ['show_original' => false])->assertNoContent();
    expect($user->fresh()->prefers_original_text)->toBeFalse();
});

test('the choice is validated and needs an account', function () {
    $this->postJson(route('preferences.original-text'), ['show_original' => true])->assertUnauthorized();

    $user = User::factory()->create();

    $this->actingAs($user)->postJson(route('preferences.original-text'), ['show_original' => 'sometimes'])
        ->assertJsonValidationErrors('show_original');
    $this->actingAs($user)->postJson(route('preferences.original-text'), [])
        ->assertJsonValidationErrors('show_original');

    expect($user->fresh()->prefers_original_text)->toBeNull();
});

test('pages hand the saved choice to the browser before anything is painted', function (?bool $saved, string $script, ?string $metaState) {
    $user = User::factory()->create(['locale' => 'en']);
    $user->forceFill(['prefers_original_text' => $saved])->save();

    $html = $this->actingAs($user)->get('/docs/about')->assertOk()->getContent();

    expect($html)->toContain($script)
        ->toContain('<meta name="original-text-url" content="'.route('preferences.original-text').'" data-saved="'.$metaState.'">');
})->with([
    'original' => [true, 'var saved = true;', 'true'],
    'translation' => [false, 'var saved = false;', 'true'],
    'never chosen' => [null, 'var saved = null;', 'false'],
]);

test('guests get the translated page and no account endpoint', function () {
    $html = $this->get('/docs/about')->assertOk()->getContent();

    expect($html)->toContain('var saved = null;')
        ->not->toContain('original-text-url');
});
