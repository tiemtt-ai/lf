@props(['previewUrl'])
{{--
    Thanh công cụ văn bản có đánh dấu (ADR-0036 D7, Amendment 1.6). It acts on the field of its form that was focused
    last (any [data-markup-field]: prompt, choices, explanation, reference answer, passage content) and previews that
    field as the page will show it. resources/js/assessment-markup.js does the work.
--}}
@php
    // Marks wrap the selection; the other tools open a popup (ADR-0036 Amendment 1.6): ∑, a⁄b and √ the visual formula
    // editor, H₂O its LaTeX mode, Bảng and Ảnh their own. Bảng and Ảnh work only in the fields that take blocks
    // (data-markup-blocks on the field).
    $marks = [
        ['bold', '**', '**', 'chữ', 'B'],
        ['italic', '*', '*', 'chữ', 'I'],
        ['underline', '__', '__', 'chữ', 'U'],
        ['sup', '^{', '}', '2', 'x²'],
        ['sub', '_{', '}', '2', 'x₂'],
    ];
    $tools = ['formula' => '∑', 'fraction' => 'a⁄b', 'sqrt' => '√', 'chem' => 'H₂O', 'table' => null, 'image' => null];
    $palette = ['frac', 'sqrt', 'root', 'power', 'sub', 'pi', 'pm', 'times', 'div', 'le', 'ge', 'ne', 'approx', 'infty',
        'degree', 'vector', 'cases', 'sum', 'integral', 'log'];
    $label = fn (string $key) => __('lf.LF_assessment_markup_'.$key);
    $labels = collect([
        'formula_title', 'formula_visual', 'formula_latex', 'formula_latex_only', 'formula_empty', 'formula_invalid',
        'formula_loading', 'formula_load_error', 'formula_help', 'insert', 'update', 'table_title', 'table_rows',
        'table_columns', 'table_header', 'table_help', 'table_limit', 'image_title', 'image_number', 'image_none',
        'image_size', 'image_small', 'image_medium', 'image_wide', 'image_help', 'blocks_only', 'image_only',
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
            <button type="button" class="ui-markup-toolbar__button cursor-interaction" title="{{ $label($key) }}"
                    aria-label="{{ $label($key) }}"
                    data-markup-before="{{ $before }}" data-markup-after="{{ $after }}" data-markup-sample="{{ $sample }}">{{ $face }}</button>
        @endforeach
        @foreach ($tools as $key => $face)
            <button type="button" class="ui-markup-toolbar__button cursor-interaction" title="{{ $label($key) }}"
                    aria-label="{{ $label($key) }}" aria-haspopup="dialog" data-markup-tool="{{ $key }}">{{ $face ?? $label($key) }}</button>
        @endforeach
        {{ $slot }}
        <button type="button" class="ui-markup-toolbar__button ui-markup-toolbar__preview cursor-interaction" aria-pressed="false" data-markup-preview-toggle>
            {{ __('lf.LF_assessment_markup_preview') }}
        </button>
    </div>
    <p class="ui-caption">{{ __('lf.LF_assessment_markup_help') }}</p>
    <div class="ui-markup-toolbar__preview-box ui-passage-content" data-markup-preview hidden aria-live="polite"></div>
</div>
