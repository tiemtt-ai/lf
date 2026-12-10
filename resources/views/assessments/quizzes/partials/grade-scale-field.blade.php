@php
    // Xếp loại (ADR-0036 Amendment 1.22, D9.8): rows "Từ điểm → Xếp loại", the same boxes as a stage's Bảng quy đổi.
    // A switch shows them; off, the hidden input is disabled and the quiz keeps no scale.
    $gradeRules = \App\Services\Assessment\GradeScale::class;
    $gradeShow = fn (float $value) => \App\Services\Assessment\CompositeScoring::show($value);
    $gradeRows = $quiz?->grade_scale !== null && $quiz !== null
        ? collect($gradeRules::decode($quiz->grade_scale))->map(fn ($row) => ['from' => $gradeShow($row['from']), 'label' => $row['label']])->all()
        : [['from' => '0', 'label' => ''], ['from' => '', 'label' => '']];
    $gradeCopies = $gradeScales->map(fn ($row) => ['label' => $row->title, 'text' => $gradeRules::text($row->grade_scale)])->values();
@endphp
<div class="ui-field ui-field--full" data-ui-error-for="grade_scale"
     x-data="{
         on: @js($quiz?->grade_scale !== null && $quiz !== null),
         rows: @js($gradeRows),
         copies: @js($gradeCopies),
         max: {{ $gradeRules::MAX_ROWS }},
         min: {{ $gradeRules::MIN_ROWS }},
         points: @js($gradeMax),
         split(line) {
             const parts = line.split(/\t|;/);
             if (parts.length >= 2) return [parts[0].trim(), parts.slice(1).join(' ').trim()];
             const match = line.trim().match(/^(\S+)\s+(.+)$/);
             return match ? [match[1], match[2].trim()] : [line.trim(), ''];
         },
         fromText(text) {
             const rows = String(text).split(/\r?\n/).filter(line => line.trim() !== '').slice(0, this.max)
                 .map(line => { const [from = '', label = ''] = this.split(line); return { from, label }; });
             while (rows.length < this.min) rows.push({ from: '', label: '' });
             return rows;
         },
         get text() {
             return this.rows.filter(row => String(row.from).trim() !== '' || String(row.label).trim() !== '')
                 .map(row => String(row.from).trim() + '\t' + String(row.label).trim()).join('\n');
         },
         percent(from) {
             const value = parseFloat(String(from).replace(',', '.'));
             if (! this.points || isNaN(value)) return '';
             return '≈ ' + (Math.round(value / this.points * 1000) / 10).toLocaleString('vi-VN') + '%';
         },
         add() { this.rows.push({ from: '', label: '' }); this.$nextTick(() => [...this.$el.querySelectorAll('[data-grade-row] input')].at(-2)?.focus()); },
         paste(event, index, key) {
             const text = event.clipboardData?.getData('text') ?? '';
             if (! /[\t;\n]/.test(text.trim()) && ! (key === 'from' && /\S\s+\S/.test(text.trim()))) return;
             event.preventDefault();
             const lines = text.split(/\r?\n/).filter(line => line.trim() !== '');
             lines.forEach((line, k) => {
                 const at = index + k;
                 if (at >= this.max) return;
                 while (this.rows.length <= at) this.rows.push({ from: '', label: '' });
                 const [first, second] = this.split(line);
                 if (second !== '' && key === 'from') { this.rows[at].from = first; this.rows[at].label = second; }
                 else { this.rows[at][key] = key === 'label' ? line.trim() : first; }
             });
         },
     }">
    <label class="ui-switch-row" for="assessment-quiz-form-grade-scale">
        <span class="ui-switch-row__text">
            <b>{{ __('lf.LF_assessment_grade_scale') }}</b>
            <small>{{ __('lf.LF_assessment_grade_scale_help') }}</small>
        </span>
        <span class="ui-switch">
            <input id="assessment-quiz-form-grade-scale" type="checkbox" role="switch" x-model="on" data-ui-focus-alias="grade_scale">
            <span></span>
        </span>
    </label>
    <input type="hidden" name="grade_scale" :value="on ? text : ''">
    <div class="ui-grade-scale" x-show="on" @if ($quiz?->grade_scale === null) x-cloak @endif>
        <div class="ui-composite-table-head">
            <span class="ui-field__label ui-field__label--tip" id="assessment-quiz-form-grade-scale-rows"><span>{{ __('lf.LF_assessment_grade_scale_rows') }}</span>
                <x-info-tip :text="__('lf.LF_assessment_grade_scale_rows_help', ['max' => $gradeRules::MAX_ROWS])" /></span>
            @if ($gradeCopies->isNotEmpty())
                <select class="ui-composite-table-copy" aria-label="{{ __('lf.LF_assessment_grade_scale_copy') }}" data-ui-kit-select
                        x-on:change="if ($event.target.value !== '') rows = fromText(copies[$event.target.value].text)">
                    <option value="">{{ __('lf.LF_assessment_grade_scale_copy') }}</option>
                    @foreach ($gradeCopies as $i => $copy)
                        <option value="{{ $i }}">{{ $copy['label'] }}</option>
                    @endforeach
                </select>
            @endif
        </div>
        <div class="ui-score-table ui-score-table--grade" role="group" aria-labelledby="assessment-quiz-form-grade-scale-rows">
            <div class="ui-score-table__head" aria-hidden="true">
                <span>#</span>
                <span>{{ __('lf.LF_assessment_grade_scale_from') }}</span>
                <span>{{ __('lf.LF_assessment_grade_scale_label') }}</span>
                <span></span>
                <span></span>
            </div>
            <div class="ui-score-table__body">
                <template x-for="(row, index) in rows" :key="index">
                    <div class="ui-score-table__row" data-grade-row>
                        <span class="ui-score-table__no" x-text="index + 1"></span>
                        <input type="text" inputmode="decimal" x-model="row.from" data-ui-error-focus x-on:paste="paste($event, index, 'from')"
                               :placeholder="index === 0 ? '0' : ''"
                               :aria-label="@js(__('lf.LF_assessment_grade_scale_from')) + ' ' + (index + 1)">
                        <input type="text" maxlength="{{ $gradeRules::MAX_LABEL }}" x-model="row.label" data-ui-error-focus x-on:paste="paste($event, index, 'label')"
                               :placeholder="@js(__('lf.LF_assessment_grade_scale_label_placeholder'))"
                               :aria-label="@js(__('lf.LF_assessment_grade_scale_label')) + ' ' + (index + 1)">
                        <span class="ui-score-table__hint" x-text="percent(row.from)"></span>
                        <button type="button" class="ux-row-delete cursor-interaction" x-on:click="rows.splice(index, 1)" :disabled="rows.length <= min"
                                :aria-label="@js(__('lf.LF_assessment_grade_scale_remove')) + ' ' + (index + 1)">
                            <x-backend-icon name="trash" class="ui-icon" />
                        </button>
                    </div>
                </template>
            </div>
        </div>
        <div class="ui-rubric-items__foot">
            <button type="button" class="ui-button ui-button--outline cursor-interaction" x-on:click="add()" :disabled="rows.length >= max">
                <x-backend-icon name="plus" class="ui-icon" />
                {{ __('lf.LF_assessment_grade_scale_add') }}
                <span class="ui-question-parts__count" x-text="rows.length + '/' + max"></span>
            </button>
        </div>
    </div>
</div>
