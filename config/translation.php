<?php

declare(strict_types=1);

return [
    // Off: no comment is sent for translation. Translations already stored are still shown.
    'enabled' => (bool) env('TRANSLATION_ENABLED', false),

    // Interface languages every comment is translated into; each has a report_translations.comment_{locale} column.
    'locales' => ['ru', 'en'],

    // OpenRouter model ids. The fallbacks are tried in order when the first one is down or refuses.
    'model' => env('TRANSLATION_MODEL') ?: 'anthropic/claude-sonnet-5.5',
    'fallback_models' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('TRANSLATION_FALLBACK_MODELS', 'openai/gpt-6.1-terra')),
    ))),
    'reasoning_effort' => env('TRANSLATION_REASONING_EFFORT') ?: 'low',

    // Raise after changing the prompt: translations:sync then redoes the older translations.
    'prompt_version' => 1,

    // Longer comments are left untranslated.
    'max_length' => 6000,

    // Seconds for one request to the model. A translation takes at most two requests, and the
    // job that makes them must finish before the queue connection's retry_after (90 seconds).
    'request_timeout' => 30,

    // A comment whose translation keeps failing is retried by translations:sync this many times, a day apart.
    'max_attempts' => 3,

    'queue_connection' => env('TRANSLATION_QUEUE_CONNECTION') ?: 'database',
    'queue' => env('TRANSLATION_QUEUE') ?: 'translation',
];
