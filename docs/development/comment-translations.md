# Comment translations

Report comments are kept as written and get simplified machine translations into the
interface languages (`ru`, `en`). Pages show the translation for the page language, or
the original when there is none; "Translated · Show original" under a comment switches
every translated comment on the site to its original.

## How it works

- `reports.comment` is never changed. Translations live in `report_translations`, one row per
  report, tied to the comment by `source_hash` (sha256). A row made from an older text is ignored.
- A comment already written in an interface language is not reworded: that column stays `null`
  and the original is shown without a badge.
- `ReportObserver` queues `TranslateReportComment` when a visible report gets a new or edited
  comment. `translations:sync` (hourly) queues whatever was missed: comments older than the
  feature, failures (retried a day apart, `translation.max_attempts` times), and translations
  made with an older `translation.prompt_version`.
- The model is called through OpenRouter (`App\Services\Translation`). Besides the comment it
  is told the kind of source and the state and quality marked in the report, so that a terse
  comment ("not working") is read correctly. Its answer is checked before it is stored: every
  number and hashtag of the comment must be there, the text must be in the right script and of
  a plausible length. A rejected answer goes back to the model once.
- The visitor's choice is `users.prefers_original_text` for accounts and the
  `rodnik.showOriginalText` localStorage key otherwise; the account wins. It sets
  `data-show-original` on `<html>`, and CSS picks the text. Server output is always the translation.

## Setup

```
OPENROUTER_API_KEY=...
OPENROUTER_HTTP_PROXY=        # empty: TELEGRAM_HTTP_PROXY is used
TRANSLATION_ENABLED=true
```

Run a worker for the queue (the job's own timeout is 80 seconds, below the database queue's
`retry_after`):

```
php artisan queue:work database --queue=translation
```

## Commands

```
php artisan translations:eval --limit=20        # translate random comments now and print them; stores nothing
php artisan translations:eval --report=123 --save
php artisan translations:sync --dry-run          # how many comments need a translation
php artisan translations:sync --limit=500        # queue them, newest first
```

`translations:sync` queues nothing while jobs are still waiting, so run it again (or leave it
to the scheduler) until `--dry-run` reports 0.

## Changing the prompt or the model

The prompt is in `OpenRouterCommentTranslator::instructions()`. Check a change with
`translations:eval`, then raise `translation.prompt_version`: the scheduler redoes older
translations, and the current ones stay on screen until they are replaced. A new
`TRANSLATION_MODEL` alone only affects comments translated from then on.

Admins can redo one comment from the Reports table in Filament ("Translate again").
