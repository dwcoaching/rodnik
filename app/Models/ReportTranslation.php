<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ReportTranslationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Machine translations of one report's comment, made from the comment whose hash is source_hash.
 */
final class ReportTranslation extends Model
{
    protected $guarded = [];

    protected $casts = [
        'status' => ReportTranslationStatus::class,
        'attempts' => 'integer',
        'prompt_version' => 'integer',
    ];

    /** @return BelongsTo<Report, $this> */
    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }

    public function text(string $locale): ?string
    {
        if (! in_array($locale, config('translation.locales'), true)) {
            return null;
        }

        $text = $this->getAttribute('comment_'.$locale);

        return is_string($text) && $text !== '' ? $text : null;
    }
}
