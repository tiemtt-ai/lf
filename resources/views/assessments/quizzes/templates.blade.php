{{-- Tạo đề từ mẫu (ADR-0036 D11): the templates of the framework being authored, Đề trống first. Each opens the quiz
     form with the template's settings; nothing is saved before that form is. --}}
<form class="ui-modal__form" method="GET" action="{{ route($routePrefix.'.create') }}">
    <header class="ui-modal__header">
        <div>
            <h3 id="assessment-quiz-template-title">{{ __('lf.LF_assessment_quiz_template_pick') }}</h3>
            <p class="ui-caption">{{ __('lf.LF_assessment_quiz_template_pick_help') }}</p>
        </div>
        <button class="ui-modal__close cursor-interaction" type="button" data-ui-dialog-form-cancel
                aria-label="{{ __('lf.LF_common_button_close') }}">×</button>
    </header>
    <div class="ui-modal__body">
        <ul class="ui-quiz-templates" aria-labelledby="assessment-quiz-template-title">
            @foreach ($templates as $key => $template)
                <li>
                    <button type="button" class="ui-quiz-template cursor-interaction" data-ui-dialog-form-open
                            data-url="{{ route($routePrefix.'.create', ['template' => $key]) }}">
                        <span class="ui-quiz-template__name">{{ __('lf.LF_assessment_quiz_template_'.$key) }}</span>
                        <span class="ui-caption">{{ \App\Services\Assessment\QuizTemplates::summary($key) }}</span>
                    </button>
                </li>
            @endforeach
        </ul>
    </div>
    <footer class="ui-modal__footer">
        <button type="button" class="ui-button cursor-interaction" data-ui-dialog-form-cancel>{{ __('lf.LF_common_button_cancel') }}</button>
    </footer>
</form>
