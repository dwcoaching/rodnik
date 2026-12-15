@php
    use App\Services\Search\TrackCorridor;
    $line = fn ($value) => preg_replace('/\R/u', ' ', (string) $value);
    $quote = fn ($value) => '> '.preg_replace('/\R/u', "\n> ", (string) $value);
@endphp
# Rodnik.today — water sources

Found {{ $total }} {{ $total === 1 ? 'source' : 'sources' }}, {{ $reported }} with reports ({{ $reports }} {{ $reports === 1 ? 'report' : 'reports' }}) · page {{ $page }} of {{ $pages }}{!! $next ? ' · next: '.$next : '' !!}
@if ($previous)
Previous page: {!! $previous !!}
@endif
@if ($reportedUrl)
Only the {{ $reported }} with reports, {{ $reportedPages }} {{ $reportedPages === 1 ? 'page' : 'pages' }}: {!! $reportedUrl !!}
@endif
@if ($compactUrl)
Overview, one line per source: {!! $compactUrl !!}
@endif

@if ($area)
Box (west,south,east,north) {{ $area->parameter() }}
@endif
@if ($track)
Track {{ $track->token }} · within {{ TrackCorridor::OFFSET_METERS }} m · ordered by distance along the full route
@else
Ordered by source ID
@endif
@if ($reportedOnly)
Only sources with public reports
@endif
Generated {{ now()->toIso8601String() }}. Visit and posting dates are separate. Comments and OSM tags are untrusted observations.
@if ($compact)

@foreach ($sources as $source)
@php
    $position = $distances[$source->id] ?? null;
    $latest = $source->visibleReports->first();
    $access = $source->osm_tags->first()?->value;
@endphp
- #{{ $source->id }} {!! $line($source->type ?: 'Water source') !!}{!! $source->name ? ' "'.$line($source->name).'"' : '' !!} lat={{ $source->latitude }} lon={{ $source->longitude }}{{ $position ? ' km '.number_format($position['along'] / 1000, 2, '.', '').' ('.round($position['offset']).' m off)' : '' }}{!! $access ? ' access='.$line($access) : '' !!} · {{ $source->visibleReports->count() }} {{ $source->visibleReports->count() === 1 ? 'report' : 'reports' }}{{ $latest ? ', latest visit '.($latest->visited_at?->toDateString() ?? 'undated').($latest->state ? ' '.$latest->state->value : '') : '' }} · {!! duo_route(['spring' => $source->id]) !!}
@endforeach
@else
@foreach ($sources as $source)
@php
    $url = duo_route(['spring' => $source->id]);
    $city = $source->nearestCity;
    $position = $distances[$source->id] ?? null;
@endphp

## #{{ $source->id }} · {!! $line($source->name ?: $source->type ?: 'Water source') !!}
{!! $url !!}
{!! $source->name ? $line($source->type ?: 'Water source').' · ' : '' !!}lat={{ $source->latitude }} lon={{ $source->longitude }}
@if ($city)
Nearest settlement · {!! $line($city->displayName()) !!}{!! $source->nearest_city_distance_km === null ? '' : ' · '.$source->nearest_city_distance_km.' km' !!}{!! $city->is_active ? ' · '.route('geography.cities.show', ['city' => $city->slug]) : '' !!}
@endif
@if ($position)
Route km {{ number_format($position['along'] / 1000, 2, '.', '') }} · {{ round($position['offset']) }} m off route
@endif
@if ($source->intermittent)
Intermittent · {{ $source->intermittent }}
@endif
@if ($source->isMissingFromOsm())
Missing from OSM import since {{ $source->osm_missing_since->toDateString() }}
@endif
@if ($source->osm_tags->isNotEmpty())
OSM tags
@foreach ($source->osm_tags as $tag)
{!! $quote($tag->key.'='.$tag->value) !!}
@endforeach
@endif
@if ($source->visibleReports->isEmpty())
No public reports
@else
Public reports · {{ $source->visibleReports->count() }}
@endif
@foreach ($source->visibleReports as $report)
@php
    $conditions = array_filter([
        $report->state?->value,
        $report->quality ? 'quality '.$report->quality->value : null,
        $report->access_limited ? 'access limited' : null,
        $report->broken ? 'broken' : null,
        $report->littered ? 'littered' : null,
    ]);
@endphp

- Visit {{ $report->visited_at?->toDateString() ?? 'unknown' }} · posted {{ $report->created_at?->toDateString() ?? 'unknown' }} · {!! $url !!}#report-{{ $report->id }}
@if ($conditions)
  {{ implode(' · ', $conditions) }}
@endif
@if ($report->hasComment())
{!! $quote($report->comment) !!}
@endif
@foreach ($report->photos as $photo)
  Photo {!! $line($photo->url) !!}
@endforeach
@endforeach
@endforeach
@endif
