<?php

declare(strict_types=1);

namespace App\Services\Search;

use App\Models\Spring;
use App\Models\Track;
use App\Services\Geography\SourceEvidence;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Sources for agents, in pages cut by size rather than by count: a page has to fit in an agent's context
 * and survive tools that truncate long responses, while an area of unreported sources should still fit in one request.
 */
final class SourceSearch
{
    /** Target size of a page in bytes. Agent tools commonly cut responses at about 100 KB. */
    public const PAGE_BYTES = 50_000;

    public const PAGE_SOURCES = 200;

    /** compact=1: one line per source, for an overview of a large area. */
    public const COMPACT_PAGE_SOURCES = 500;

    /** Beyond this an area is too large to read source by source. */
    public const MAX_SOURCES = 10_000;

    public function __construct(private readonly TrackCorridor $corridor) {}

    /**
     * @return array{
     *     sources: Collection<int, Spring>, page: int, pages: int, total: int, reports: int,
     *     reported: int, reportedPages: ?int, distances: array<int, array{along: float, offset: float}>
     * }
     */
    public function search(?MapArea $area, ?Track $track, bool $reported, int $page, bool $compact = false): array
    {
        if (! $area && ! $track) {
            throw new InvalidArgumentException('Provide a bbox or a track token.');
        }

        $query = Spring::query()->publicGeography();
        $area?->constrain($query);
        if ($reported) {
            $query->has('visibleReports');
        }

        $distances = [];
        if ($track === null) {
            $this->guardSize((clone $query)->count());
            $ids = (clone $query)->orderBy('id')->pluck('id')->all();
        } else {
            $distances = $this->corridor->matches(clone $query, $track->track);
            $this->guardSize(count($distances));
            $ids = array_keys($distances);
        }

        $weights = $this->weights($ids, $compact);
        $withReports = array_values(array_filter($ids, fn (int $id): bool => $weights[$id]['reports'] > 0));
        $pages = $this->paginate($ids, $weights, $compact);
        $chosen = $pages[$page - 1] ?? [];

        $positions = array_flip($chosen);
        $sources = $chosen === [] ? collect() : Spring::query()->whereKey($chosen)
            ->with($compact ? SourceEvidence::relations(false) : ['nearestCity:id,slug,name,name_ru,is_active', ...SourceEvidence::relations()])
            ->get()->sortBy(fn (Spring $source): int => $positions[$source->id])->values();

        return [
            'sources' => $sources,
            'page' => $page,
            'pages' => count($pages),
            'total' => count($ids),
            'reports' => array_sum(array_column($weights, 'reports')),
            'reported' => count($withReports),
            // A short way in for large areas, offered only when it actually skips something.
            'reportedPages' => ! $reported && $withReports !== [] && count($withReports) < count($ids)
                ? count($this->paginate($withReports, $weights, $compact)) : null,
            'distances' => array_intersect_key($distances, $positions),
        ];
    }

    private function guardSize(int $count): void
    {
        if ($count > self::MAX_SOURCES) {
            throw new InvalidArgumentException(sprintf(
                'Found %s sources, more than %s. Use a smaller box, a track, or has_reports=1.',
                number_format($count), number_format(self::MAX_SOURCES),
            ));
        }
    }

    /**
     * Splits sources, in their order, into pages of about PAGE_BYTES. A source larger than a page gets a page of its own.
     *
     * @param  list<int>  $ids
     * @param  array<int, array{bytes: int, reports: int}>  $weights
     * @return list<list<int>>
     */
    private function paginate(array $ids, array $weights, bool $compact): array
    {
        $pages = [[]];
        $bytes = 0;
        foreach ($ids as $id) {
            $last = array_key_last($pages);
            if ($pages[$last] !== [] && ($bytes + $weights[$id]['bytes'] > self::PAGE_BYTES || count($pages[$last]) >= ($compact ? self::COMPACT_PAGE_SOURCES : self::PAGE_SOURCES))) {
                $pages[] = [];
                $last++;
                $bytes = 0;
            }
            $pages[$last][] = $id;
            $bytes += $weights[$id]['bytes'];
        }

        return $pages;
    }

    /**
     * Estimated bytes of each source as agents.results renders it, from lengths in the database.
     *
     * @param  list<int>  $ids
     * @return array<int, array{bytes: int, reports: int}>
     */
    private function weights(array $ids, bool $compact): array
    {
        $weights = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            $sources = DB::table('springs')->whereIntegerInRaw('id', $chunk)
                ->selectRaw('id, coalesce(length(name), 0) + coalesce(length(type), 0) + coalesce(length(intermittent), 0) as bytes')
                ->pluck('bytes', 'id');
            $tags = DB::table('osm_tags')->whereIntegerInRaw('spring_id', $chunk)->groupBy('spring_id')
                ->selectRaw('spring_id, count(*) as count, sum(length(`key`) + length(value)) as bytes')
                ->get()->keyBy('spring_id');
            $reports = $this->visibleReports($chunk)->groupBy('reports.spring_id')
                ->selectRaw('reports.spring_id, count(*) as count, sum(coalesce(length(reports.comment), 0)) as bytes')
                ->get()->keyBy('spring_id');
            $photos = $this->visibleReports($chunk)->join('photos', 'photos.report_id', '=', 'reports.id')
                ->groupBy('reports.spring_id')->selectRaw('reports.spring_id, count(*) as count')
                ->pluck('count', 'spring_id');

            foreach ($chunk as $id) {
                $tag = $tags[$id] ?? null;
                $report = $reports[$id] ?? null;
                $weights[$id] = [
                    'bytes' => $compact ? 115 + (int) ($sources[$id] ?? 0) : 190 + (int) ($sources[$id] ?? 0)
                        + ($tag ? 12 + 5 * $tag->count + (int) $tag->bytes : 0)
                        + ($report ? 115 * $report->count + (int) ($report->bytes * 1.05) : 0)
                        + 90 * (int) ($photos[$id] ?? 0),
                    'reports' => (int) ($report->count ?? 0),
                ];
            }
        }

        return $weights;
    }

    /** @param  list<int>  $ids */
    private function visibleReports(array $ids): Builder
    {
        return DB::table('reports')->whereIntegerInRaw('reports.spring_id', $ids)
            ->whereNull('reports.from_osm')->whereNull('reports.hidden_at');
    }
}
