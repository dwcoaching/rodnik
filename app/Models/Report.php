<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ReportQuality;
use App\Enums\ReportState;
use App\Enums\ReportTranslationStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class Report extends Model
{
    use HasFactory;

    /** @var list<string> Columns required to evaluate getWaterScore()/hasConditionSignals(). */
    public const CONDITION_COLUMNS = ['state', 'quality', 'access_limited', 'littered', 'broken'];

    protected $casts = [
        'visited_at' => 'date',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'hidden_at' => 'datetime',
        'state' => ReportState::class,
        'quality' => ReportQuality::class,
        'from_osm' => 'boolean',
        'spring_edit' => 'boolean',
        'access_limited' => 'boolean',
        'littered' => 'boolean',
        'broken' => 'boolean',
    ];

    public static function excerpt(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        return mb_strlen($text) > 150
            ? mb_trim(mb_substr($text, 0, 150)).'...'
            : $text;
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function photos()
    {
        return $this->hasMany(Photo::class)->orderBy('order', 'asc');
    }

    public function spring()
    {
        return $this->belongsTo(Spring::class);
    }

    /** @return HasOne<ReportTranslation, $this> */
    public function translation(): HasOne
    {
        return $this->hasOne(ReportTranslation::class);
    }

    public function getShortCommentAttribute()
    {
        return self::excerpt($this->comment);
    }

    public function hasComment(): bool
    {
        return is_string($this->comment) && $this->comment !== '';
    }

    /** Identifies the exact comment a translation was made from. Matches MySQL's SHA2(comment, 256). */
    public function commentHash(): ?string
    {
        return $this->hasComment() ? hash('sha256', $this->comment) : null;
    }

    /** The stored translation, unless the comment has changed since it was made. */
    public function currentTranslation(): ?ReportTranslation
    {
        if (! $this->hasComment()) {
            return null;
        }

        $translation = $this->translation;

        return $translation !== null && $translation->source_hash === $this->commentHash()
            ? $translation
            : null;
    }

    /**
     * The comment in the given interface language, or null when the original is what
     * should be shown: no translation yet, or the comment is already in that language.
     */
    public function translatedComment(?string $locale = null): ?string
    {
        $translation = $this->currentTranslation();

        if ($translation === null || $translation->status !== ReportTranslationStatus::Done) {
            return null;
        }

        $text = $translation->text($locale ?? app()->getLocale());

        return $text === null || $text === $this->comment ? null : $text;
    }

    /** Only reports the public can see are sent for translation. */
    public function isVisible(): bool
    {
        return $this->hidden_at === null && $this->from_osm === null;
    }

    public function getWaterScore(): ?int
    {
        if ($this->state === ReportState::NotFound) {
            return null;
        }

        if (
            $this->quality === ReportQuality::Bad
            || $this->state === ReportState::Dry
        ) {
            return -1;
        }

        if ($this->quality === ReportQuality::Good) {
            return $this->access_limited ? 0 : 1;
        }

        return $this->hasConditionSignals() ? 0 : null;
    }

    public function confirmsSpringFound(): bool
    {
        return $this->state !== ReportState::NotFound
            && $this->hasConditionSignals();
    }

    public function hasConditionSignals(): bool
    {
        return $this->state !== null
            || $this->quality !== null
            || $this->access_limited
            || $this->littered
            || $this->broken;
    }

    public function scopeVisible(Builder $query): void
    {
        $query->whereNull('reports.from_osm')
            ->whereNull('reports.hidden_at');
    }
}
