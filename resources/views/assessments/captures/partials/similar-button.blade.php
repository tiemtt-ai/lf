{{-- AI tạo câu tương tự (ADR-0046 D9): shown only while the centre has it on. $from: questions, quizzes. --}}
@inject('captureGate', 'App\Services\Assessment\Capture\CaptureGate')
@if ($captureGate->enabled((int) \App\Support\TenantContext::customerId(), \App\Services\Assessment\Capture\CaptureGate::VARIANT))
    <button type="button" class="ui-button ui-button--outline cursor-interaction" data-similar-open data-ui-dialog-form-open data-ui-dialog-form-for="{{ $scope }}"
            data-url="{{ route((auth()->user()->role === 'customer_admin' ? 'admin' : 'teacher').'.assessments.quizzes.captures.similar', ['from' => $from, 'sourceId' => $sourceId]) }}"
            aria-haspopup="dialog" @disabled($disabled ?? false)>
        <x-backend-icon name="sparkles" class="ui-icon" />{{ __('lf.LF_assessment_similar_entry') }}
    </button>
@endif
