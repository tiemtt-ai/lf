{{-- UI Kit foldable filter bar (Owner decision 2026-12-12; every admin and teacher list since 2026-12-21): the last child of the filter
     form of a `.mk-tablebar--fold` bar. Row 1 holds the fields that fit on one line, this "Thêm bộ lọc (N)" link when some do not, then
     "Xóa bộ lọc"; row 2 holds the list buttons when they do not fit on row 1. resources/js/admin-ui-kit-filterbar.js (inlined once, run here, before
     the first paint) folds and unfolds the fields; hidden fields still filter. --}}
<button type="button" class="mk-filter-more cursor-interaction" data-ui-filter-more hidden aria-expanded="false"
        data-text-more="{{ __('lf.LF_common_filter_more') }}" data-text-less="{{ __('lf.LF_common_filter_less') }}">
    <span data-ui-filter-more-label>{{ __('lf.LF_common_filter_more') }}</span>
    <x-backend-icon name="chevron-down" class="ui-icon" />
</button>
@once
    <script>{!! file_get_contents(resource_path('js/admin-ui-kit-filterbar.js')) !!}</script>
@endonce
<script>window.LFUiKitFilterBar.init(document.currentScript.closest('.mk-tablebar'));</script>
