@extends('layouts.plain')
@section('main')
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 mt-6 pb-20"
        id="photos"
        x-data="{}"
        x-init="window.initPhotoSwipe('#photos');">

        <div class="flex items-center justify-between">
            <div class="flex-1 min-w-0 flex">
                <a href="{{ duo_route(['spring' => $spring->id]) }}" data-rodnik-navigate aria-label="{{ __('ui.maps.back') }}" class="ui-button ui-button-sm text-base font-semibold text-blue-600 hover:text-blue-700">
                   <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="w-5 h-5">
                        <path fill-rule="evenodd" d="M17 10a.75.75 0 01-.75.75H5.612l4.158 3.96a.75.75 0 11-1.04 1.08l-5.5-5.25a.75.75 0 010-1.08l5.5-5.25a.75.75 0 111.04 1.08L5.612 9.25H16.25A.75.75 0 0117 10z" clip-rule="evenodd" />
                    </svg>
                </a>
            </div>
        </div>

        <h1 class="mt-4 mb-2 text-3xl font-bold">{{ __('ui.history.title') }}</h1>
        <div class="grid grid-cols-1 gap-1">
            @foreach($events as $event)
                @if (get_class($event) == 'App\Models\Report')
                    <div class="relative flex flex-col rounded-lg bg-stone-50 shadow-xl">
                        <div class="flex flex-auto flex-col gap-2 p-4 text-sm leading-normal">
                            <div class="md:flex">
                                <div class="md:w-64 shrink-0 flex flex-row md:flex-col items-stretch justify-between">
                                    <div class="flex items-center md:block">
                                        <div class="font-extrabold mr-2">{{ $event->created_at }}</div>
                                        <div class="text-sm font-semibold text-gray-600">
                                            @if ($event->user)
                                                <a class="block flex flex-wrap items-center text-sm text-blue-600 cursor-pointer hover:text-blue-700"
                                                    href="{{ duo_route(['user' => $event->user_id]) }}" data-rodnik-navigate>
                                                    <div class="mr-1">{{ $event->user->name }}</div>
                                                    <div class="text-xs font-semibold text-gray-600">{{ $event->user->rating }}</div>
                                                </a>
                                            @else
                                                <span class="text-sm">
                                                    {{ __('ui.common.anonymous') }}
                                                </span>
                                            @endif
                                        </div>
                                    </div>
                                    <div>
                                        <span class="inline-flex h-6 w-fit items-center justify-center gap-2 rounded-[1.9rem] border border-[#f3f4f6] bg-stone-600 px-[11px] align-middle text-xs text-white">{{ __('ui.history.report') }}</span>
                                    </div>
                                </div>
                                <div class="">
                                    @if ($event->visited_at)
                                        {{ __('ui.history.visit_date', ['date' => $event->visited_at->translatedFormat('d F Y')]) }}<br>
                                    @endif
                                    @if ($event->quality)
                                        {{ __('ui.history.quality') }} {{ __('ui.report.conditions.' . $event->quality->value) }}<br>
                                    @endif
                                    @if ($event->state)
                                        {{ __('ui.history.state') }} {{ __('ui.report.conditions.' . $event->state->value) }}<br>
                                    @endif
                                    @if ($event->access_limited)
                                        {{ __('ui.report.badges.access_limited') }}<br>
                                    @endif
                                    @if ($event->comment)
                                        {{ __('ui.history.comment') }}
                                        <x-report-comment :report="$event" class="break-normal wrap-anywhere" />
                                    @endif
                                    @if ($event->photos->count())
                                        <div class="mt-1">
                                            <ul role="list" class="pswp-gallery mt-3 flex gap-2">
                                                @foreach ($event->photos as $photo)
                                                    <li class="h-24 w-24">
                                                        <div style="padding-bottom: 100%;" class="relative group block w-full h-0 rounded-lg bg-gray-100 overflow-hidden">
                                                            <a href="{{ $photo->url }}"
                                                                data-pswp-width="{{ $photo->width }}"
                                                                data-pswp-height="{{ $photo->height }}"
                                                                data-cropped="true"
                                                                target="blank" class="photoswipeImage">
                                                                <img style="" src="{{ $photo->url }}" alt="" class="object-cover absolute h-full w-full">
                                                            </a>
                                                        </div>
                                                    </li>
                                                @endforeach
                                            </ul>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                @endif
                @if  (get_class($event) == 'App\Models\SpringRevision')
                    <div class="relative flex flex-col rounded-lg shadow-xl
                        {{ $event->revision_type == 'from_osm' ? 'bg-amber-50' : 'bg-indigo-50' }}
                        ">
                        <div class="flex flex-auto flex-col gap-2 p-4 text-sm leading-normal">
                            <div class="md:flex">
                                <div class="md:w-64 shrink-0 flex flex-row md:flex-col items-stretch justify-between">
                                    <div class="flex items-center md:block">
                                        <div class="font-extrabold mr-2">{{ $event->created_at }}</div>
                                        <div class="text-sm font-semibold text-gray-600">
                                            @if ($event->revision_type == 'from_osm')

                                            @else
                                                @if ($event->user)
                                                    <a class="block flex flex-wrap items-center text-sm text-blue-600 cursor-pointer hover:text-blue-700"
                                                        href="{{ duo_route(['user' => $event->user_id]) }}" data-rodnik-navigate>
                                                        <div class="mr-1">{{ $event->user->name }}</div>
                                                        <div class="text-xs font-semibold text-gray-600">{{ $event->user->rating }}</div>
                                                    </a>
                                                @else
                                                    <span class="text-sm">
                                                        {{ __('ui.common.anonymous') }}
                                                    </span>
                                                @endif
                                            @endif
                                        </div>
                                    </div>
                                    <div>
                                        @if ($event->revision_type == 'from_osm')
                                            <span class="inline-flex h-6 w-fit items-center justify-center gap-2 rounded-[1.9rem] border border-[#f3f4f6] bg-amber-600 px-[11px] align-middle text-xs text-white">{{ __('ui.history.osm_update') }}</span>
                                        @else
                                            <span class="inline-flex h-6 w-fit items-center justify-center gap-2 rounded-[1.9rem] border border-[#f3f4f6] bg-indigo-600 px-[11px] align-middle text-xs text-white">{{ __('ui.history.edit') }}</span>
                                        @endif
                                    </div>
                                </div>
                                <div>
                                    @if (!
                                            (
                                                $event->old_latitude === $event->new_latitude
                                                && $event->old_longitude === $event->old_longitude
                                            )
                                        )
                                        @include('springs.history.change', [
                                            'key' => __('ui.history.fields.location'),
                                            'old' => $event->old_latitude . ', ' . $event->old_longitude,
                                            'new' => $event->new_latitude . ', ' . $event->new_longitude,
                                        ])
                                    @endif
                                    @if ($event->old_name !== $event->new_name)
                                        @include('springs.history.change', [
                                            'key' => __('ui.history.fields.name'),
                                            'old' => $event->old_name,
                                            'new' => $event->new_name,
                                        ])
                                    @endif
                                    @if ($event->old_type !== $event->new_type)
                                        @include('springs.history.change', [
                                            'key' => __('ui.history.fields.type'),
                                            'old' => $event->old_type ? __('ui.spring.types.' . \Illuminate\Support\Str::snake($event->old_type)) : '',
                                            'new' => $event->new_type ? __('ui.spring.types.' . \Illuminate\Support\Str::snake($event->new_type)) : '',
                                        ])
                                    @endif
                                    @if ($event->old_intermittent !== $event->new_intermittent)
                                        @include('springs.history.change', [
                                            'key' => __('ui.history.fields.intermittent'),
                                            'old' => $event->old_intermittent,
                                            'new' => $event->new_intermittent,
                                        ])
                                    @endif
                                    {{--
                                        @if (!
                                                (
                                                    $event->old_osm_latitude === $event->new_osm_latitude
                                                    && $event->old_osm_longitude === $event->new_osm_longitude
                                                )
                                            )
                                            Coordinates: {{ $event->old_osm_longitude }}, {{ $event->old_osm_longitude }} – {{ $event->new_osm_latitude }}, {{ $event->new_osm_longitude }}<br>
                                        @endif
                                        @if (! $event->old_osm_name === $event->new_osm_name)
                                            Name: {{ $event->old_osm_name }} – {{ $event->new_osm_name }}<br>
                                        @endif
                                        @if (! $event->old_osm_type === $event->new_osm_type)
                                            Name: {{ $event->old_osm_type }} – {{ $event->new_osm_type }}<br>
                                        @endif
                                        @if (! $event->old_osm_intermittent === $event->new_osm_intermittent)
                                            Name: {{ $event->old_osm_intermittent }} – {{ $event->new_osm_intermittent }}<br>
                                        @endif
                                    --}}
                                </div>
                            </div>
                        </div>
                    </div>
                @endif
            @endforeach
        </div>
    </div>
@endsection
