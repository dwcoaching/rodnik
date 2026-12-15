<?php

declare(strict_types=1);

namespace App\Services\Geography;

use Illuminate\Database\Eloquent\Relations\Relation;

final class SourceEvidence
{
    /** @return array<string, callable> */
    public static function relations(bool $full = true): array
    {
        return [
            'visibleReports' => function (Relation $reports) use ($full): void {
                $reports->orderByDesc('visited_at')->orderByDesc('created_at')->orderByDesc('id');
                if ($full) {
                    $reports->with('photos');
                } else {
                    $reports->select(['id', 'spring_id', 'visited_at', 'state']);
                }
            },
            'osm_tags' => function (Relation $tags) use ($full): void {
                $tags->orderBy('key');
                if (! $full) {
                    $tags->where('key', 'access');
                }
            },
        ];
    }
}
