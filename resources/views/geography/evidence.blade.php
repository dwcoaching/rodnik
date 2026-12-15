@php
    $reports = $spring->visibleReports;
    $last = $reports->first();
    $flow = $reports->first(fn ($item) => $item->visited_at && $item->state);
    $access = $spring->osm_tags->firstWhere('key', 'access')?->value;
@endphp
<div class="w-full py-1 text-xs leading-5 text-zinc-600">
    #{{ $spring->id }} ·
    @if ($last)
        {{ trans_choice('geography.reports_count', $reports->count()) }}
        @if ($last->visited_at && $last !== $flow)
            · {{ __('geography.visited', ['date' => $last->visited_at->format('d.m.Y')]) }}
        @endif
        @if ($flow)
            · <a data-rodnik-exact-url href="{{ $springUrl($spring) }}#report-{{ $flow->id }}"><time datetime="{{ $flow->visited_at->toDateString() }}">{{ $flow->visited_at->format('d.m.Y') }}</time> — {{ __('geography.flow.'.$flow->state->value) }}</a>
        @endif
        @if (! $reports->last()->visited_at)
            · {{ __($last->visited_at ? 'geography.undated_included' : 'geography.undated') }}
        @endif
    @else
        {{ __('ui.report.no_reports_yet') }}
    @endif
    @if ($spring->intermittent)
        · {{ __($spring->intermittent === 'yes' ? 'geography.intermittent' : 'geography.permanent') }}
    @endif
    @if ($access && $access !== 'yes')
        · OSM access={{ $access }}
    @endif
    @if ($spring->isMissingFromOsm())
        · {{ __('geography.missing', ['date' => $spring->osm_missing_since->format('d.m.Y')]) }}
    @endif
</div>
@if ($expanded)
    @if ($spring->osm_tags->isNotEmpty())
        <p class="w-full text-xs leading-5 wrap-anywhere text-zinc-600">OSM ·
            @foreach ($spring->osm_tags as $tag)
                {{ $tag->key }}={{ $tag->value }}{{ $loop->last ? '' : ' · ' }}
            @endforeach
        </p>
    @endif
    @if ($reports->isNotEmpty())
        <div class="my-2 grid w-full gap-3 border-l-2 border-blue-100 pl-3">
            @foreach ($reports as $report)
                <article class="grid min-w-0 gap-1">
                    <div class="flex flex-wrap items-baseline gap-x-2 text-xs">
                        <a data-rodnik-exact-url href="{{ $springUrl($spring) }}#report-{{ $report->id }}">
                            {{ $report->visited_at ? __('geography.visited', ['date' => $report->visited_at->format('d.m.Y')]) : __('geography.undated') }}
                        </a>
                        @if ($report->created_at)
                            <span>{{ __('ui.report.created_on', ['date' => $report->created_at->format('d.m.Y')]) }}</span>
                        @endif
                    </div>
                    <x-report-condition-badges :report="$report" />
                    @if ($report->hasComment())
                        <blockquote class="whitespace-pre-wrap wrap-anywhere" dir="auto">{{ $report->comment }}</blockquote>
                    @endif
                    @if ($report->photos->isNotEmpty())
                        <div class="flex flex-wrap gap-3 text-xs">
                            @foreach ($report->photos as $photo)
                                <a href="{{ $photo->url }}">{{ __('geography.photo', ['number' => $loop->iteration]) }}</a>
                            @endforeach
                        </div>
                    @endif
                </article>
            @endforeach
        </div>
    @endif
@endif
