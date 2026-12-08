@props(['title', 'text', 'tip' => null])

{{-- UI Kit list page title and description, above the list card. The layout's h1 stays hidden for screen readers. --}}
<header class="ui-page-head">
    <h2 class="ui-page-head__title">
        {{ $title }}
        @if (filled($tip))
            <span class="ui-source-icon ui-page-head__tip" tabindex="0" role="img" data-tooltip-align="start" data-tooltip-placement="bottom"
                  data-tooltip="{{ $tip }}" aria-label="{{ $tip }}">
                <x-backend-icon name="info" class="ui-icon" />
            </span>
        @endif
    </h2>
    {{-- `after`: an optional link that ends the description line, e.g. "Dùng cho việc gì?" of Đề / Bài tập. --}}
    <p class="ui-page-head__text">{{ $text }}@isset($after) {{ $after }}@endisset</p>
    {{ $slot }}
</header>
