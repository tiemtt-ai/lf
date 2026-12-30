{{-- Trang cần đọc of a PDF or DOCX. --}}
<div class="ui-capture-range">
    @foreach (['from', 'to'] as $edge)
        <div class="ui-field">
            <label class="ui-field__label" for="capture-{{ $edge }}">{{ __('lf.LF_assessment_capture_'.$edge) }}</label>
            <input id="capture-{{ $edge }}" type="number" name="{{ $edge }}" min="1" max="9999" step="1" inputmode="numeric" value="{{ $values[$edge] ?? '' }}">
        </div>
    @endforeach
</div>
