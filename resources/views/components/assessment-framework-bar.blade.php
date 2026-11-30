@props(['framework'])

@php
    // Bộ khung (ADR-0036 D6): "Trung tâm dạy gì?" the first time an admin opens the module, then "Đang soạn cho" while
    // the tenant has two or more frameworks. One framework: nothing shows.
    $frameworkService = app(\App\Services\Assessment\AssessmentFrameworkService::class);
    $frameworkCustomer = (int) \App\Support\TenantContext::customerId();
    $frameworkArea = auth()->user()?->role === 'customer_admin' ? 'admin' : 'teacher';
    $frameworkSetup = $frameworkService->needsSetup($frameworkCustomer, auth()->user());
    $frameworkEnabled = $frameworkService->enabled($frameworkCustomer);
@endphp
@if ($frameworkSetup)
    <form class="ui-framework-setup" method="POST" action="{{ route('admin.assessments.framework.setup') }}" aria-labelledby="assessment-framework-setup-title">
        @csrf
        <h3 id="assessment-framework-setup-title" class="ui-framework-setup__title">{{ __('lf.LF_assessment_framework_setup_title') }}</h3>
        <p class="ui-caption">{{ __('lf.LF_assessment_framework_setup_text') }}</p>
        <div class="ui-framework-setup__choices">
            @foreach (\App\Services\Assessment\Frameworks::KEYS as $key)
                <label class="ui-framework-setup__choice cursor-interaction">
                    <input type="checkbox" name="frameworks[]" value="{{ $key }}">
                    <span>
                        <span class="ui-framework-setup__name">{{ \App\Services\Assessment\Frameworks::label($key) }}</span>
                        <span class="ui-caption">{{ __('lf.LF_assessment_framework_help_'.$key) }}</span>
                    </span>
                </label>
            @endforeach
        </div>
        <div class="ui-framework-setup__actions">
            {{-- Bắt đầu comes first, so Enter never skips; the row is drawn right to left. --}}
            <button type="submit" class="ui-button ui-button--primary cursor-interaction">
                <x-backend-icon name="check" class="ui-icon" />
                {{ __('lf.LF_assessment_framework_setup_submit') }}
            </button>
            <button type="submit" name="skip" value="yes" class="ui-button cursor-interaction">{{ __('lf.LF_assessment_framework_setup_skip') }}</button>
        </div>
    </form>
@elseif (count($frameworkEnabled) > 1)
    <form class="ui-framework-switch" method="POST" action="{{ route($frameworkArea.'.assessments.framework.choose') }}"
          x-data x-on:change="$el.requestSubmit()">
        @csrf
        <label class="ui-field__label" for="assessment-framework-switch">{{ __('lf.LF_assessment_framework_current') }}</label>
        <select id="assessment-framework-switch" name="framework" data-ui-kit-select required
                data-ui-empty-label="{{ __('lf.LF_assessment_category_no_options') }}">
            @foreach ($frameworkEnabled as $key)
                <option value="{{ $key }}" @selected($framework === $key)>{{ \App\Services\Assessment\Frameworks::label($key) }}</option>
            @endforeach
        </select>
    </form>
@endif
