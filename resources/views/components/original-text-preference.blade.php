{{--
    Whether translated comments show their original text. The account's saved choice wins and is
    copied to this browser; without one, the browser's own choice applies. Runs before the page
    is painted, so the other text never flashes.
--}}
@php
    $saved = auth()->user()?->prefers_original_text;
@endphp
@auth
    <meta name="original-text-url" content="{{ route('preferences.original-text') }}" data-saved="{{ $saved === null ? 'false' : 'true' }}">
@endauth
<script>
    (function () {
        var saved = @json($saved);
        var show = saved === true;

        try {
            if (saved === null) {
                show = localStorage.getItem('rodnik.showOriginalText') === '1';
            } else {
                localStorage.setItem('rodnik.showOriginalText', saved ? '1' : '0');
            }
        } catch (error) {}

        document.documentElement.toggleAttribute('data-show-original', show);
    })();
</script>
