{{-- What reordering does and how, shown before the drag handles appear (courseTemplateOrderMode()). `scope`: template or cohort. --}}
<dialog x-ref="orderGuide" class="ui-modal ui-order-guide" data-columns="1" aria-labelledby="course-order-guide-title"
        x-on:click="if ($event.target === $el) $el.close()">
    <div class="ui-modal__form">
        <header class="ui-modal__header">
            <div><h3 id="course-order-guide-title">{{ __('lf.LF_course_content_order_guide_title') }}</h3></div>
            <button type="button" class="ui-modal__close cursor-interaction" x-on:click="$refs.orderGuide.close()" aria-label="{{ __('lf.LF_common_button_close') }}">×</button>
        </header>
        <div class="ui-modal__body">
            <p>{{ __('lf.LF_course_content_order_guide_intro_'.$scope) }}</p>
            <ol>
                <li>{{ __('lf.LF_course_content_order_guide_step_start') }} <span class="ui-order-guide__grip" aria-hidden="true"><x-backend-icon name="grip-vertical" class="ui-icon" /></span></li>
                <li>{{ __('lf.LF_course_content_order_guide_step_drag') }}</li>
                <li>{{ __('lf.LF_course_content_order_guide_step_done') }}</li>
            </ol>
            <div class="ui-note-card">
                <p class="ui-note-card__title">{{ __('lf.LF_course_content_order_guide_note_title') }}</p>
                <p class="ui-note-card__text">{{ __('lf.LF_course_content_order_guide_note_'.$scope) }}</p>
            </div>
        </div>
        <footer class="ui-modal__footer">
            <button type="button" class="ui-button cursor-interaction" x-on:click="$refs.orderGuide.close()">{{ __('lf.LF_common_button_cancel') }}</button>
            <button type="button" class="ui-button ui-button--primary cursor-interaction" x-on:click="startOrdering($refs.orderGuide)">
                <x-backend-icon name="check" class="ui-icon" />
                {{ __('lf.LF_course_content_order_start') }}
            </button>
        </footer>
    </div>
</dialog>
