{{-- Tạo đề từ ảnh, tệp (ADR-0046): shown only while the centre has it on. --}}
@inject('captureGate', 'App\Services\Assessment\Capture\CaptureGate')
@if ($captureGate->enabled((int) \App\Support\TenantContext::customerId()))
    <a class="ui-button ui-button--outline cursor-interaction" data-capture-entry
       href="{{ route((auth()->user()->role === 'customer_admin' ? 'admin' : 'teacher').'.assessments.quizzes.captures.index') }}">
        <x-backend-icon name="camera" class="ui-icon" />
        {{ __('lf.LF_assessment_capture_entry') }}
    </a>
@endif
