@php
    $trim = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    $fixed = $stage->choose_count === null;
@endphp
{{-- Thêm đề vào chặng (ADR-0036 D5): published single quizzes, not practice, not in the composite yet. --}}
<form class="ui-modal__form" method="POST" novalidate data-modal-columns="2"
      action="{{ route($routePrefix.'.stages.quizzes.add', [$quizId, $stage->id]) }}"
      x-data="{ q: '', chosen: 0, show(text) { return this.q.trim() === '' || text.includes(this.q.trim().toLowerCase()); } }"
      x-on:change="chosen = $el.querySelectorAll('input[name=&quot;quiz_ids[]&quot;]:checked').length">
    @csrf
    <header class="ui-modal__header">
        <div>
            <h3 id="assessment-composite-picker-title">{{ __('lf.LF_assessment_composite_add_quizzes') }}</h3>
            <p class="ui-caption">{{ $stage->title }} · {{ $stage->stage_mode === 'interview' ? __('lf.LF_assessment_composite_picker_interview') : ($fixed ? __('lf.LF_assessment_composite_picker_fixed') : __('lf.LF_assessment_composite_picker_elective', ['max' => \App\Services\Assessment\AssessmentCompositeService::MAX_ELECTIVE])) }}</p>
            {{-- ADR-0039 D1.4, D6: a quiz that draws each attempt is left out, and the picker says so. --}}
            <p class="ui-caption" data-draw-composite-note>{{ __('lf.LF_assessment_draw_composite_note') }}</p>
        </div>
        <button class="ui-modal__close cursor-interaction" type="button" data-ui-dialog-form-cancel
                aria-label="{{ __('lf.LF_common_button_close') }}">×</button>
    </header>
    <div class="ui-modal__body">
        <div class="ui-modal__grid">
            <div class="ui-field ui-field--full">
                <label class="ui-field__label" for="assessment-composite-picker-search">{{ __('lf.LF_common_button_search') }}</label>
                <input id="assessment-composite-picker-search" type="search" x-model="q" placeholder="{{ __('lf.LF_assessment_quiz_search_placeholder') }}">
            </div>
            <div class="ui-field ui-field--full" data-ui-error-for="quiz_ids">
                <span class="ui-field__label" id="assessment-composite-picker-list">
                    {{ __('lf.LF_navigation_menu_assessment_quizzes') }}
                    <span class="ui-caption" x-show="chosen > 0" x-text="@js(__('lf.LF_assessment_registration_chosen')).replace(':count', chosen)"></span>
                </span>
                <div class="ui-pick-list" role="group" aria-labelledby="assessment-composite-picker-list">
                    @forelse ($quizzes as $quiz)
                        <label class="ui-pick-row cursor-interaction" data-search="{{ mb_strtolower($quiz->title) }}" x-show="show($el.dataset.search)">
                            <input type="{{ $fixed ? 'radio' : 'checkbox' }}" class="ui-bulk-box" name="quiz_ids[]" value="{{ $quiz->id }}">
                            <span>
                                <span>{{ $quiz->title }}</span>
                                <span class="ui-caption">
                                    {{ __('lf.LF_assessment_quiz_type_'.$quiz->assessment_type) }}
                                    · {{ trans_choice('lf.LF_assessment_quiz_totals', (int) $quiz->question_count, ['count' => $quiz->question_count, 'points' => $trim($quiz->total_points)]) }}
                                </span>
                            </span>
                        </label>
                    @empty
                        <p class="ui-caption ui-pick-empty">{{ __('lf.LF_assessment_composite_picker_empty') }}</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
    <footer class="ui-modal__footer">
        <span class="ui-caption ui-field__error" role="alert" data-ui-dialog-form-feedback></span>
        <button type="button" class="ui-button cursor-interaction" data-ui-dialog-form-cancel>{{ __('lf.LF_common_button_cancel') }}</button>
        <button type="submit" class="ui-button ui-button--primary cursor-interaction" data-ui-dialog-form-submit :disabled="chosen === 0">
            <x-backend-icon name="check" class="ui-icon" />
            {{ __('lf.LF_assessment_composite_add_quizzes') }}
        </button>
    </footer>
</form>
