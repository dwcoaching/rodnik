@props(['report', 'short' => false])

@php
    // Server output follows the page's language; the visitor's "show original" choice is applied by CSS.
    $original = $short ? $report->shortComment : $report->comment;
    $translated = $report->translatedComment();
    $translated = $short ? \App\Models\Report::excerpt($translated) : $translated;
    $sourceLocale = $translated === null ? null : $report->translation?->source_locale;
@endphp

@if ($translated === null)
    <div {{ $attributes }}>{!! nl2br(e($original)) !!}</div>
@else
    <div {{ $attributes }}>
        <div class="translated-text__translation">{!! nl2br(e($translated)) !!}</div>
        <div class="translated-text__original" @if ($sourceLocale && $sourceLocale !== 'und') lang="{{ $sourceLocale }}" @endif>{!! nl2br(e($original)) !!}</div>
        <div class="mt-1.5 flex">
            <div class="inline-flex flex-wrap items-center gap-x-1 rounded-sm bg-gray-200/70 px-2 py-0.5 text-xs text-gray-600">
                <span class="translated-text__translation">{{ __('ui.report.translated') }}</span><span class="translated-text__original">{{ __('ui.report.original') }}</span>
                <span aria-hidden="true">·</span>
                <button type="button" data-original-text-toggle class="cursor-pointer text-left text-blue-600 hover:text-blue-700 hover:underline">
                    <span class="translated-text__translation">{{ __('ui.report.show_original') }}</span><span class="translated-text__original">{{ __('ui.report.show_translation') }}</span>
                </button>
            </div>
        </div>
    </div>
@endif
