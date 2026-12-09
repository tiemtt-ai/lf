@php
    $isEdit = $stage !== null;
    $type = match (true) {
        $isEdit && $stage->stage_mode === 'interview' => 'interview',
        $isEdit && $stage->choose_count !== null => 'elective',
        default => 'fixed',
    };
    $composites = \App\Services\Assessment\AssessmentCompositeService::class;
    $points = $stage?->converted_points !== null && $isEdit ? rtrim(rtrim((string) $stage->converted_points, '0'), '.') : '';
    $scoring = \App\Services\Assessment\CompositeScoring::class;
    // Cách tính điểm (ADR-0036 Amendment 1.20, D5.11): raw, proportional or a table; an elective stage cannot be raw.
    $method = $stage->score_method ?? ($points !== '' ? 'proportional' : ($type === 'elective' ? 'proportional' : 'raw'));
    $eliminatory = $isEdit && $stage->eliminatory_score !== null ? $scoring::show((float) $stage->eliminatory_score) : '';
    $copies = $tables->map(fn ($row) => ['label' => $row->quiz_title.' · '.$row->title, 'text' => $scoring::text($row->score_table)])->values();
@endphp
{{-- Chặng of a Bài thi tổ hợp (ADR-0036 D5): its own clock, one quiz or K of N, and the points it is worth; or a chặng
     Nói hẹn giờ (ADR-0038 D1), outside the clock, taken with an examiner at a booked ca. --}}
<form class="ui-modal__form" method="POST" novalidate data-modal-columns="2" x-data="{ type: @js($type), method: @js($method), copies: @js($copies) }"
      x-effect="if (type === 'elective' && method === 'raw') method = 'proportional'"
      action="{{ $isEdit ? route($routePrefix.'.stages.update', [$quizId, $stage->id]) : route($routePrefix.'.stages.store', $quizId) }}">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif
    <header class="ui-modal__header">
        <div>
            <h3 id="assessment-composite-stage-dialog-title">{{ $isEdit ? __('lf.LF_assessment_composite_stage_edit') : __('lf.LF_assessment_composite_stage_create') }}</h3>
        </div>
        <button class="ui-modal__close cursor-interaction" type="button" data-ui-dialog-form-cancel
                aria-label="{{ __('lf.LF_common_button_close') }}">×</button>
    </header>
    <div class="ui-modal__body">
        {{-- Rà Kiểm tra 2026-12-09: name and clock; the two choices side by side, each tip naming every option; then the numbers
             the choices ask for, sharing one row however many there are; the table, when chosen, last. --}}
        <div class="ui-modal__grid">
            <div class="ui-field">
                <label class="ui-field__label" for="assessment-composite-stage-title"><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_composite_stage_title') }}</label>
                <input id="assessment-composite-stage-title" type="text" name="title" value="{{ $stage?->title }}" required maxlength="255"
                       placeholder="{{ __('lf.LF_assessment_composite_stage_title_placeholder') }}">
            </div>
            <div class="ui-field">
                @php
                    $durationHelp = __('lf.LF_assessment_composite_stage_duration_help', ['max' => $composites::MAX_STAGE_MINUTES]);
                    $interviewHelp = __('lf.LF_assessment_composite_interview_minutes_help', ['max' => $composites::MAX_INTERVIEW_MINUTES]);
                @endphp
                <label class="ui-field__label ui-field__label--tip" for="assessment-composite-stage-duration"><span><span class="ui-field__required" aria-hidden="true">*</span><span x-text="type === 'interview' ? @js(__('lf.LF_assessment_composite_interview_minutes')) : @js(__('lf.LF_assessment_composite_stage_duration'))">{{ __($type === 'interview' ? 'lf.LF_assessment_composite_interview_minutes' : 'lf.LF_assessment_composite_stage_duration') }}</span></span>
                    <x-info-tip :text="$type === 'interview' ? $interviewHelp : $durationHelp"
                                :expr="'type === \'interview\' ? '.\Illuminate\Support\Js::from($interviewHelp).' : '.\Illuminate\Support\Js::from($durationHelp)" /></label>
                <input id="assessment-composite-stage-duration" type="number" name="duration_minutes" min="1" max="{{ $composites::MAX_STAGE_MINUTES }}"
                       x-bind:max="type === 'interview' ? {{ $composites::MAX_INTERVIEW_MINUTES }} : {{ $composites::MAX_STAGE_MINUTES }}"
                       {{-- Switched to Nói hẹn giờ with the box empty: the default length of a session, as a new interview stage opens
                            with (rà Kiểm tra 2026-12-09). Only a change of type runs it, so a box the user cleared stays empty. --}}
                       x-effect="if (type === 'interview' && $el.value === '') $el.value = {{ $composites::DEFAULT_INTERVIEW_MINUTES }}"
                       step="1" inputmode="numeric" required value="{{ $stage?->duration_minutes ?? ($type === 'interview' ? $composites::DEFAULT_INTERVIEW_MINUTES : '') }}">
            </div>
            <div class="ui-field">
                @php
                    $typeHelp = collect(['fixed', 'elective', 'interview'])->map(fn ($option) => '• '.__('lf.LF_assessment_composite_stage_type_'.$option)."\t".__('lf.LF_assessment_composite_stage_type_'.$option.'_help', ['max' => $composites::MAX_ELECTIVE]))->implode("\n");
                @endphp
                <span class="ui-field__label ui-field__label--tip"><span id="assessment-composite-stage-type">{{ __('lf.LF_assessment_composite_stage_type') }}</span>
                    <x-info-tip class="lf-info-tip--lines lf-info-tip--wide" :text="$typeHelp" /></span>
                <div class="ui-chip-list" role="radiogroup" aria-labelledby="assessment-composite-stage-type">
                    @foreach (['fixed', 'elective', 'interview'] as $option)
                        <label class="ui-chip cursor-interaction">
                            <input type="radio" name="stage_type" value="{{ $option }}" x-model="type" @checked($type === $option)>
                            <x-backend-icon name="check" class="ui-chip__check" />
                            {{ __('lf.LF_assessment_composite_stage_type_'.$option) }}
                        </label>
                    @endforeach
                </div>
            </div>
            <div class="ui-field">
                @php
                    // Every way of scoring in the tip; for a Tự chọn stage it first says why Điểm gốc is off.
                    $methodHelp = collect($scoring::METHODS)->map(fn ($option) => '• '.__('lf.LF_assessment_composite_score_method_'.$option)."\t".__('lf.LF_assessment_composite_score_method_'.$option.'_help'))->implode("\n");
                    $electiveNote = __('lf.LF_assessment_composite_score_method_elective_note')."\n";
                @endphp
                <span class="ui-field__label ui-field__label--tip"><span id="assessment-composite-stage-method">{{ __('lf.LF_assessment_composite_score_method') }}</span>
                    <x-info-tip class="lf-info-tip--lines lf-info-tip--wide" :text="($type === 'elective' ? $electiveNote : '').$methodHelp"
                                :expr="'(type === \'elective\' ? '.\Illuminate\Support\Js::from($electiveNote).' : \'\') + '.\Illuminate\Support\Js::from($methodHelp)" /></span>
                <div class="ui-chip-list" role="radiogroup" aria-labelledby="assessment-composite-stage-method">
                    @foreach ($scoring::METHODS as $option)
                        <label class="ui-chip cursor-interaction" @if ($option === 'raw') x-bind:class="{ 'is-disabled': type === 'elective' }" @endif>
                            <input type="radio" name="score_method" value="{{ $option }}" x-model="method" @checked($method === $option)
                                   @if ($option === 'raw') x-bind:disabled="type === 'elective'" @endif>
                            <x-backend-icon name="check" class="ui-chip__check" />
                            {{ __('lf.LF_assessment_composite_score_method_'.$option) }}
                        </label>
                    @endforeach
                </div>
            </div>
            <div class="ui-stage-numbers">
                <div class="ui-field" x-show="type === 'elective'" @if ($type !== 'elective') x-cloak @endif>
                    <label class="ui-field__label ui-field__label--tip" for="assessment-composite-stage-choose"><span><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_composite_stage_choose') }}</span>
                        <x-info-tip :text="__('lf.LF_assessment_composite_stage_choose_help')" /></label>
                    <input id="assessment-composite-stage-choose" type="number" name="choose_count" min="1" max="{{ $composites::MAX_ELECTIVE - 1 }}"
                           step="1" inputmode="numeric" value="{{ $stage?->choose_count }}" x-bind:disabled="type !== 'elective'">
                </div>
                <div class="ui-field" x-show="method === 'proportional'" @if ($method !== 'proportional') x-cloak @endif>
                    <label class="ui-field__label ui-field__label--tip" for="assessment-composite-stage-points"><span><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_composite_stage_points') }}</span>
                        <x-info-tip :text="__($type === 'elective' ? 'lf.LF_assessment_composite_stage_points_help_elective' : 'lf.LF_assessment_composite_stage_points_help')"
                                    :expr="'type === \'elective\' ? '.\Illuminate\Support\Js::from(__('lf.LF_assessment_composite_stage_points_help_elective')).' : '.\Illuminate\Support\Js::from(__('lf.LF_assessment_composite_stage_points_help'))" /></label>
                    <input id="assessment-composite-stage-points" type="number" name="converted_points" min="0.01" max="999999" step="0.01" inputmode="decimal"
                           value="{{ $points }}" x-bind:disabled="method !== 'proportional'">
                </div>
                <div class="ui-field">
                    <label class="ui-field__label ui-field__label--tip" for="assessment-composite-stage-eliminatory"><span>{{ __('lf.LF_assessment_composite_eliminatory') }}</span>
                        <x-info-tip :text="__('lf.LF_assessment_composite_eliminatory_help')" /></label>
                    <input id="assessment-composite-stage-eliminatory" type="number" name="eliminatory_score" min="0" max="999999" step="0.01" inputmode="decimal"
                           value="{{ $eliminatory !== '' ? str_replace(',', '.', $eliminatory) : '' }}" placeholder="{{ __('lf.LF_assessment_composite_eliminatory_none') }}">
                </div>
                <div class="ui-field" x-show="type === 'interview'" @if ($type !== 'interview') x-cloak @endif>
                    <label class="ui-field__label ui-field__label--tip" for="assessment-composite-stage-due"><span><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_composite_interview_due') }}</span>
                        <x-info-tip :text="__('lf.LF_assessment_composite_interview_due_help', ['max' => $composites::MAX_INTERVIEW_DUE_DAYS])" /></label>
                    <input id="assessment-composite-stage-due" type="number" name="interview_due_days" min="1" max="{{ $composites::MAX_INTERVIEW_DUE_DAYS }}"
                           step="1" inputmode="numeric" value="{{ $stage?->interview_due_days ?? $composites::DEFAULT_INTERVIEW_DUE_DAYS }}" x-bind:disabled="type !== 'interview'">
                </div>
                <div class="ui-field" x-show="type !== 'interview'" @if ($type === 'interview') x-cloak @endif>
                    <label class="ui-field__label ui-field__label--tip" for="assessment-composite-stage-break"><span>{{ __('lf.LF_assessment_composite_stage_break') }}</span>
                        <x-info-tip :text="__('lf.LF_assessment_composite_stage_break_help', ['max' => $composites::MAX_BREAK_MINUTES])" /></label>
                    <input id="assessment-composite-stage-break" type="number" name="break_minutes" min="0" max="{{ $composites::MAX_BREAK_MINUTES }}"
                           step="1" inputmode="numeric" value="{{ $isEdit ? (int) $stage->break_minutes : 0 }}" x-bind:disabled="type === 'interview'">
                </div>
            </div>
            {{-- Bảng quy đổi as rows of two boxes (rà Kiểm tra 2026-12-09), not one text box: each row "từ điểm gốc" and
                 "điểm chặng". Pasting two columns from Excel into any box fills the rows from there. The rows travel as the
                 text the server already reads (one row a line, a tab between), in a hidden input; fully blank rows are left out. --}}
            @php
                $tableRows = $isEdit && $stage->score_table !== null
                    ? collect($scoring::decode($stage->score_table))->map(fn ($row) => ['from' => $scoring::show($row['from']), 'score' => $scoring::show($row['score'])])->all()
                    : [['from' => '0', 'score' => ''], ['from' => '', 'score' => '']];
            @endphp
            <div class="ui-field ui-field--full" data-ui-error-for="score_table" x-show="method === 'table'" @if ($method !== 'table') x-cloak @endif
                 x-data="{
                     rows: @js($tableRows),
                     max: {{ $scoring::MAX_TABLE_ROWS }},
                     min: {{ $scoring::MIN_TABLE_ROWS }},
                     split(line) { return line.trim().split(/\s*[\t;]\s*|\s+/); },
                     fromText(text) {
                         const rows = String(text).split(/\r?\n/).filter(line => line.trim() !== '').slice(0, this.max)
                             .map(line => { const [from = '', score = ''] = this.split(line); return { from, score }; });
                         while (rows.length < this.min) rows.push({ from: '', score: '' });
                         return rows;
                     },
                     get text() {
                         return this.rows.filter(row => String(row.from).trim() !== '' || String(row.score).trim() !== '')
                             .map(row => String(row.from).trim() + '\t' + String(row.score).trim()).join('\n');
                     },
                     add() { this.rows.push({ from: '', score: '' }); this.$nextTick(() => [...this.$el.querySelectorAll('[data-table-row] input')].at(-2)?.focus()); },
                     paste(event, index, key) {
                         const text = event.clipboardData?.getData('text') ?? '';
                         if (! /[\t;\n]|\S\s+\S/.test(text.trim())) return;
                         event.preventDefault();
                         const lines = text.split(/\r?\n/).filter(line => line.trim() !== '');
                         lines.forEach((line, k) => {
                             const at = index + k;
                             if (at >= this.max) return;
                             while (this.rows.length <= at) this.rows.push({ from: '', score: '' });
                             const parts = this.split(line);
                             if (parts.length >= 2 && key === 'from') { this.rows[at].from = parts[0]; this.rows[at].score = parts[1]; }
                             else { this.rows[at][key] = parts[0]; }
                         });
                     },
                 }">
                <div class="ui-composite-table-head">
                    <span class="ui-field__label ui-field__label--tip" id="assessment-composite-stage-table"><span><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_composite_score_table') }}</span>
                        <x-info-tip :text="__('lf.LF_assessment_composite_score_table_help', ['max' => $scoring::MAX_TABLE_ROWS])" /></span>
                    @if ($copies->isNotEmpty())
                        <select class="ui-composite-table-copy" aria-label="{{ __('lf.LF_assessment_composite_score_table_copy') }}" data-ui-kit-select
                                x-on:change="if ($event.target.value !== '') rows = fromText(copies[$event.target.value].text)">
                            <option value="">{{ __('lf.LF_assessment_composite_score_table_copy') }}</option>
                            @foreach ($copies as $i => $copy)
                                <option value="{{ $i }}">{{ $copy['label'] }}</option>
                            @endforeach
                        </select>
                    @endif
                </div>
                <input type="hidden" name="score_table" :value="text" x-bind:disabled="method !== 'table'">
                <div class="ui-score-table" role="group" aria-labelledby="assessment-composite-stage-table">
                    <div class="ui-score-table__head" aria-hidden="true">
                        <span>#</span>
                        <span>{{ __('lf.LF_assessment_composite_score_table_from') }}</span>
                        <span>{{ __('lf.LF_assessment_composite_score_table_score') }}</span>
                        <span></span>
                    </div>
                    <div class="ui-score-table__body">
                        <template x-for="(row, index) in rows" :key="index">
                            <div class="ui-score-table__row" data-table-row>
                                <span class="ui-score-table__no" x-text="index + 1"></span>
                                <input type="text" inputmode="decimal" x-model="row.from" data-ui-error-focus x-on:paste="paste($event, index, 'from')"
                                       :placeholder="index === 0 ? '0' : ''"
                                       :aria-label="@js(__('lf.LF_assessment_composite_score_table_from')) + ' ' + (index + 1)">
                                <input type="text" inputmode="decimal" x-model="row.score" data-ui-error-focus x-on:paste="paste($event, index, 'score')"
                                       :aria-label="@js(__('lf.LF_assessment_composite_score_table_score')) + ' ' + (index + 1)">
                                <button type="button" class="ux-row-delete cursor-interaction" x-on:click="rows.splice(index, 1)" :disabled="rows.length <= min"
                                        :aria-label="@js(__('lf.LF_assessment_composite_score_table_remove')) + ' ' + (index + 1)">
                                    <x-backend-icon name="trash" class="ui-icon" />
                                </button>
                            </div>
                        </template>
                    </div>
                </div>
                <div class="ui-rubric-items__foot">
                    <button type="button" class="ui-button ui-button--outline cursor-interaction" x-on:click="add()" :disabled="rows.length >= max">
                        <x-backend-icon name="plus" class="ui-icon" />
                        {{ __('lf.LF_assessment_composite_score_table_add') }}
                        <span class="ui-question-parts__count" x-text="rows.length + '/' + max"></span>
                    </button>
                </div>
            </div>
        </div>
    </div>
    <footer class="ui-modal__footer">
        <span class="ui-caption ui-field__error" role="alert" data-ui-dialog-form-feedback></span>
        <button type="button" class="ui-button cursor-interaction" data-ui-dialog-form-cancel>{{ __('lf.LF_common_button_cancel') }}</button>
        <button type="submit" class="ui-button ui-button--primary cursor-interaction" data-ui-dialog-form-submit>
            <x-backend-icon name="check" class="ui-icon" />
            {{ __('lf.LF_common_button_confirm') }}
        </button>
    </footer>
</form>
