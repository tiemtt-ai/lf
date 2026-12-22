{{-- Dùng cho việc gì? (Owner 2026-12-08), opened from the link after the description of Đề / Bài tập: which format fits
     which job, learner and exam, only what the module does today (Lưu ý says what it does not). Same content as
     docs/guide/LF-Assessment-Business-Guide.md mục 2.1: change both together. --}}
@php
    $usesTabs = [
        'forms' => [
            'columns' => ['form', 'use', 'example'],
            'rows' => collect([
                'practice' => __('lf.LF_assessment_quiz_type_practice'),
                'exercise' => __('lf.LF_assessment_quiz_type_exercise'),
                // Bốc câu mỗi lượt (ADR-0039 D6): a way of a Luyện tập or Bài tập, not a mode of its own.
                'draw' => __('lf.LF_assessment_draw_mode_draw'),
                'exam' => __('lf.LF_assessment_quiz_type_exam'),
                'composite' => __('lf.LF_assessment_composite'),
                'course' => __('lf.LF_assessment_uses_form_course_name'),
            ])->map(fn (string $name, string $key) => [$name, __('lf.LF_assessment_uses_form_'.$key.'_use'), __('lf.LF_assessment_uses_form_'.$key.'_example')])->values(),
        ],
        'audiences' => [
            'columns' => ['audience', 'tasks', 'tools'],
            'rows' => collect(['primary', 'secondary', 'prep', 'university', 'language'])
                ->map(fn (string $key) => collect(['name', 'tasks', 'tools'])->map(fn (string $part) => __('lf.LF_assessment_uses_audience_'.$key.'_'.$part))->all()),
        ],
        'exams' => [
            'columns' => ['exam', 'how', 'note'],
            'rows' => collect(['periodic', 'thpt', 'aptitude', 'grade10', 'ielts', 'toeic', 'placement', 'gifted'])
                ->map(fn (string $key) => collect(['name', 'how', 'note'])->map(fn (string $part) => __('lf.LF_assessment_uses_exam_'.$key.'_'.$part))->all()),
        ],
    ];
@endphp
<dialog id="assessment-quiz-uses" class="ui-modal ui-quiz-uses" aria-labelledby="assessment-quiz-uses-title"
        x-data="{ tab: 'forms' }" x-on:click.self="$el.close()">
    <div class="ui-quiz-uses__frame">
        <header class="ui-modal__header">
            <div>
                <h3 id="assessment-quiz-uses-title">{{ __('lf.LF_assessment_uses_title') }}</h3>
                <p class="ui-caption">{{ __('lf.LF_assessment_uses_intro') }}</p>
            </div>
            <button type="button" class="ui-modal__close cursor-interaction" aria-label="{{ __('lf.LF_common_button_close') }}" x-on:click="$root.close()">×</button>
        </header>
        <div class="ui-modal__body ui-quiz-uses__body">
            <div class="ui-tabs" role="tablist" aria-label="{{ __('lf.LF_assessment_uses_tabs_label') }}">
                @foreach (array_keys($usesTabs) as $key)
                    <button type="button" role="tab" id="assessment-quiz-uses-tab-{{ $key }}" class="ui-tabs__tab cursor-interaction"
                            aria-controls="assessment-quiz-uses-panel-{{ $key }}" x-on:click="tab = @js($key)"
                            x-bind:aria-selected="(tab === @js($key)).toString()" @if ($key === 'forms') aria-selected="true" @else aria-selected="false" @endif>
                        {{ __('lf.LF_assessment_uses_tab_'.$key) }}
                    </button>
                @endforeach
            </div>
            @foreach ($usesTabs as $key => $usesTab)
                <div id="assessment-quiz-uses-panel-{{ $key }}" role="tabpanel" aria-labelledby="assessment-quiz-uses-tab-{{ $key }}"
                     x-show="tab === @js($key)">
                    <div class="ui-table-wrap">
                        <table class="ui-table ui-quiz-uses__table">
                            <thead>
                                <tr>
                                    @foreach ($usesTab['columns'] as $column)
                                        <th scope="col">{{ __('lf.LF_assessment_uses_col_'.$column) }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($usesTab['rows'] as $row)
                                    <tr>
                                        <td class="ui-quiz-uses__name">{{ $row[0] }}</td>
                                        <td data-label="{{ __('lf.LF_assessment_uses_col_'.$usesTab['columns'][1]) }}">{{ $row[1] }}</td>
                                        <td @class(['mk-na' => $row[2] === '']) data-label="{{ __('lf.LF_assessment_uses_col_'.$usesTab['columns'][2]) }}">{{ $row[2] === '' ? '—' : $row[2] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($key === 'exams')
                        <p class="ui-caption ui-quiz-uses__note">{{ __('lf.LF_assessment_uses_proctoring') }}</p>
                    @endif
                </div>
            @endforeach
        </div>
        <footer class="ui-modal__footer">
            <button type="button" class="ui-button cursor-interaction" x-on:click="$root.close()">{{ __('lf.LF_common_button_close') }}</button>
        </footer>
    </div>
</dialog>
