{{-- Xem bộ tiêu chí (rà Kiểm tra 2026-12-05): read only, for a rubric the user may pick on a question but not edit. --}}
@php
    $points = fn ($value) => \App\Services\Assessment\AssessmentRubricService::points((float) $value);
    $meta = array_filter([
        $categoryPath,
        $rubric->skill_type ? __('lf.LF_assessment_question_skill_'.$rubric->skill_type) : null,
        __('lf.LF_assessment_rubric_total_short').': '.$points($rubric->total_points),
        __('lf.LF_assessment_rubric_status_label_'.$rubric->status),
    ]);
@endphp
<form class="ui-modal__form" novalidate>
    <header class="ui-modal__header">
        <div>
            <h3 id="assessment-rubric-dialog-title">{{ $rubric->title }}</h3>
            <p class="ui-caption">{{ implode(' · ', $meta) }}</p>
        </div>
        <button class="ui-modal__close cursor-interaction" type="button" data-ui-dialog-form-cancel
                aria-label="{{ __('lf.LF_common_button_close') }}">×</button>
    </header>
    <div class="ui-modal__body ui-rubric-view">
        @if (filled($rubric->description))
            <section>
                <h4>{{ __('lf.LF_assessment_rubric_description') }}</h4>
                <p class="ui-rubric-view__text">{{ $rubric->description }}</p>
            </section>
        @endif
        <section>
            <h4>{{ __('lf.LF_assessment_rubric_items') }}</h4>
            <ol class="ui-rubric-view__items">
                @foreach ($items as $item)
                    <li>
                        <div class="ui-rubric-view__head">
                            <strong>{{ $item->title }}</strong>
                            <span>{{ __('lf.LF_assessment_rubric_points', ['points' => $points($item->max_points)]) }}</span>
                        </div>
                        @if (filled($item->description))
                            <p class="ui-rubric-view__text ui-caption">{{ $item->description }}</p>
                        @endif
                    </li>
                @endforeach
            </ol>
            <p class="ui-caption">{{ __('lf.LF_assessment_rubric_total_help', ['total' => $points($rubric->total_points)]) }}</p>
        </section>
    </div>
    <footer class="ui-modal__footer">
        <button type="button" class="ui-button cursor-interaction" data-ui-dialog-form-cancel>
            {{ __('lf.LF_common_button_close') }}
        </button>
    </footer>
</form>
