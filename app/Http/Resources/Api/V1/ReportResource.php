<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\Report;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $report = $this->resource;

        if (! $report instanceof Report) {
            return [];
        }

        return [
            'id' => (int) $report->id,
            'spring_id' => (int) $report->spring_id,
            'spring' => SpringSummaryResource::make($this->whenLoaded('spring')),
            'visited_at' => $report->visited_at?->format('Y-m-d'),
            'state' => $report->state?->value,
            'quality' => $report->quality?->value,
            'access_limited' => (bool) $report->access_limited,
            'littered' => (bool) $report->littered,
            'broken' => (bool) $report->broken,
            'comment' => $report->comment,
            'comment_language' => $this->commentLanguage($report),
            'comment_translations' => $this->commentTranslations($report),
            'author' => UserSummaryResource::make($this->whenLoaded('user')),
            'created_at' => $report->created_at?->toISOString(),
            'updated_at' => $report->updated_at?->toISOString(),
            'photos' => PhotoResource::collection($this->whenLoaded('photos')),
        ];
    }

    /** The language the comment is written in, once it has been detected. */
    private function commentLanguage(Report $report): ?string
    {
        $language = $report->currentTranslation()?->source_locale;

        return $language === 'und' ? null : $language;
    }

    /**
     * Simplified machine translations of the comment. Null for a language the comment
     * is already written in, and while no translation has been made.
     *
     * @return array<string, string|null>
     */
    private function commentTranslations(Report $report): array
    {
        $translations = [];

        foreach (config('translation.locales') as $locale) {
            $translations[$locale] = $report->translatedComment($locale);
        }

        return $translations;
    }
}
