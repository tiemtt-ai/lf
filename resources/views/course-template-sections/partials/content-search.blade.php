{{-- Client-side search and fold-all of one structure panel; the panel holds courseTemplateContentTools().
     `canArrange`: the panel has rows to drag, so the button that shows and hides their handles is offered. --}}
<div class="course-template-content-tools">
    <label class="course-template-content-search">
        <x-backend-icon name="search" class="ui-icon" />
        <span class="ui-sr-only">{{ __('lf.LF_course_template_content_search_label') }}</span>
        <input type="search"
               x-model="query"
               x-on:input="filter()"
               placeholder="{{ $placeholder }}">
    </label>
    <button type="button"
            class="admin-link-button admin-text-action ui-row-action course-template-content-fold-all"
            x-on:click="toggleAll()"
            aria-label="{{ __('lf.LF_course_template_content_toggle_all') }}"
            data-tooltip="{{ __('lf.LF_course_template_content_toggle_all') }}">
        <x-backend-icon name="chevrons-up-down" class="ui-icon" />
    </button>
    @if ($canArrange ?? false)
        <button type="button"
                class="admin-link-button admin-text-action course-template-content-arrange"
                x-bind:class="{ 'is-active': ordering }"
                x-on:click="toggleOrdering($refs.orderGuide)">
            <span x-show="! ordering"><x-backend-icon name="grip-vertical" class="ui-icon" />{{ __('lf.LF_course_content_order_action') }}</span>
            <span x-show="ordering" x-cloak><x-backend-icon name="check" class="ui-icon" />{{ __('lf.LF_course_content_order_done') }}</span>
        </button>
    @endif
</div>
