@props(['previewUrl', 'compact' => false])
{{--
    Thanh công cụ văn bản có đánh dấu (ADR-0036 D7, Amendment 1.6). It acts on the field of its form that was focused
    last (any [data-markup-field]: prompt, choices, explanation, reference answer, passage content) and previews that
    field as the page will show it. resources/js/assessment-markup.js does the work.

    `compact` puts the help behind an ⓘ.
--}}
@php
    // Marks wrap the selection (số mũ and chỉ số dưới are written in Công thức, ADR-0036 rà UI 2026-12-03; text that
    // already holds ^{…} / _{…} still shows them); the other tools open a popup: Công thức the formula editor (H₂O on its palette writes
    // chemistry), Bảng and Ảnh their own. Bảng and Ảnh go into a field that takes blocks
    // (data-markup-blocks): the one in use, else the prompt / passage content (assessment-markup.js, rà UI 2026-12-03).
    $marks = [
        ['bold', '**', '**', 'chữ', 'B'],
        ['italic', '*', '*', 'chữ', 'I'],
        ['underline', '__', '__', 'chữ', 'U'],
    ];
    // B, I, U show the mark they make; the insert tools carry an icon beside their name, after a divider (rà UI 2026-12-03).
    $tools = ['image' => 'image', 'formula' => 'sigma', 'table' => 'table'];
    $palette = ['frac', 'sqrt', 'root', 'power', 'sub', 'pi', 'pm', 'times', 'div', 'le', 'ge', 'ne', 'approx', 'infty',
        'degree', 'vector', 'cases', 'sum', 'integral', 'log', 'chem'];
    $label = fn (string $key) => __('lf.LF_assessment_markup_'.$key);
    $labels = collect([
        'formula_title', 'formula_empty', 'formula_invalid',
        'formula_loading', 'formula_load_error', 'formula_help', 'formula_help_latex', 'insert', 'update', 'table_title', 'table_rows',
        'table_columns', 'table_header', 'table_help', 'table_limit', 'table_empty', 'image_title', 'image_number', 'image_none',
        'image_size', 'image_small', 'image_medium', 'image_wide', 'image_help', 'image_empty', 'image_upload', 'image_placed',
        'image_processing', 'image_choose', 'image_library', 'image_full', 'where_field', 'where_edit', 'where_start', 'where_end', 'where_after',
    ])->mapWithKeys(fn (string $key) => [$key => $label($key)])->all() + [
        'cancel' => __('lf.LF_common_button_cancel'),
        'close' => __('lf.LF_common_button_close'),
        'cell' => __('lf.LF_assessment_markup_table_cell', ['row' => ':row', 'column' => ':column']),
        'image_n' => __('lf.LF_assessment_markup_image_alt', ['number' => ':number']),
        'palette' => collect($palette)->mapWithKeys(fn (string $key) => [$key => $label('palette_'.$key)])->all(),
    ];
@endphp
<div class="ui-markup-toolbar" data-markup-editor data-markup-preview-url="{{ $previewUrl }}" data-markup-labels="{{ json_encode($labels, JSON_UNESCAPED_UNICODE) }}"
     data-markup-empty="{{ __('lf.LF_assessment_markup_preview_empty') }}" data-markup-error="{{ __('lf.LF_assessment_markup_preview_error') }}">
    <div class="ui-markup-toolbar__buttons" role="toolbar" aria-label="{{ __('lf.LF_assessment_markup_toolbar') }}">
        @foreach ($marks as [$key, $before, $after, $sample, $face])
            <button type="button" class="ui-markup-toolbar__button ui-markup-toolbar__button--{{ $key }} cursor-interaction" data-tooltip="{{ $label($key) }}" data-tooltip-placement="bottom" data-tooltip-align="start"
                    aria-label="{{ $label($key) }}"
                    data-markup-before="{{ $before }}" data-markup-after="{{ $after }}" data-markup-sample="{{ $sample }}">{{ $face }}</button>
        @endforeach
        <span class="ui-markup-toolbar__divider" aria-hidden="true"></span>
        @foreach ($tools as $key => $icon)
            <button type="button" class="ui-markup-toolbar__button ui-markup-toolbar__button--tool cursor-interaction"
                    aria-haspopup="dialog" data-markup-tool="{{ $key }}"><x-backend-icon :name="$icon" class="ui-icon" />{{ $label($key) }}</button>
        @endforeach
        {{ $slot }}
        @if ($compact)
            <x-info-tip class="lf-info-tip--lines" :text="__('lf.LF_assessment_markup_help')" />
        @endif
        {{-- Xem trước opens the rendered text below the toolbar; the chevron turns up while it is open. --}}
        <button type="button" class="ui-markup-toolbar__button ui-markup-toolbar__preview cursor-interaction" aria-expanded="false" data-markup-preview-toggle>
            <x-backend-icon name="eye" class="ui-icon" />
            <span>{{ __('lf.LF_assessment_markup_preview') }}</span>
            <x-backend-icon name="chevron-down" class="ui-icon ui-markup-toolbar__preview-chevron" />
        </button>
    </div>
    @unless ($compact)
        {{-- A tab ends a tool's name in the tip (bold there); here it reads "Công thức: …" (rà Kiểm tra 2026-12-09). --}}
        <p class="ui-caption ui-markup-toolbar__help-text">{{ str_replace("\t", ': ', __('lf.LF_assessment_markup_help')) }}</p>
    @endunless
    <div class="ui-markup-toolbar__preview-box ui-passage-content" data-markup-preview hidden aria-live="polite"></div>
    {{-- The icons of the Ảnh popup's Tải lên | Thư viện, the same pair as the form's file slots. --}}
    <template data-markup-icons>
        <span data-icon="upload"><x-backend-icon name="upload" class="ui-icon" /></span>
        <span data-icon="folder"><x-backend-icon name="folder" class="ui-icon" /></span>
    </template>
</div>
