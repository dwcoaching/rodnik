<?php

declare(strict_types=1);

namespace App\Services\Translation;

final readonly class TranslatedComment
{
    /**
     * @param  string  $sourceLocale  Language the comment is written in: an ISO 639 code, or "und" when unknown.
     * @param  array<string, string|null>  $texts  Translation per interface language; null where the original should be shown.
     */
    public function __construct(
        public string $sourceLocale,
        public array $texts,
        public ?string $model = null,
        public ?float $cost = null,
    ) {}
}
