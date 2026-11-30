{{-- Chặng Nói hẹn giờ of one composite attempt in the back office (ADR-0038 D3.6, D5.3): the booking and its history;
     admins and the exam's author book or cancel for the student at any time, admins reopen a stage closed absent or
     past its due time. Needs $interview, $attempt, $managesInterview, $interviewRoute. --}}
@php
    $at = fn ($value) => \Illuminate\Support\Carbon::parse($value)->format('d/m/Y H:i');
    $hour = fn ($value) => \Illuminate\Support\Carbon::parse($value)->format('H:i');
    $stage = $interview->stage;
    $booking = $interview->booking;
    $place = fn ($row) => $row->place_type === 'online' ? __('lf.LF_assessment_interview_place_online') : $row->place;
    $selectLabels = 'data-ui-empty-label="'.e(__('lf.LF_assessment_category_no_options')).'" data-ui-clear-label="'.e(__('lf.LF_assessment_category_clear_selection')).'"';
    $reopenable = $stage->status === 'submitted' && in_array($stage->submit_reason, ['absent', 'timeout'], true) && auth()->user()->role === 'customer_admin';
@endphp
<section class="mk-section" aria-labelledby="assessment-result-interview-title" data-result-interview>
    <div class="ui-summary-head">
        <div>
            <h2 id="assessment-result-interview-title">{{ __('lf.LF_assessment_composite_stage_type_interview') }}</h2>
            <p class="ui-caption">
                @if ($stage->status === 'pending')
                    {{ __('lf.LF_assessment_interview_due_at', ['time' => $at($stage->interview_due_at)]) }}
                @elseif ($stage->status === 'in_progress')
                    {{ __('lf.LF_assessment_interview_state_running') }}
                @else
                    {{ __('lf.LF_assessment_interview_reason_'.$stage->submit_reason) }} · {{ $at($stage->submitted_at) }}
                @endif
            </p>
        </div>
        @if ($reopenable)
            <div class="mk-table-top__actions">
                <form method="POST" action="{{ route($interviewRoute.'.reopen', $attempt->id) }}">
                    @csrf
                    <button type="submit" class="ui-button ui-button--outline cursor-interaction">
                        <x-backend-icon name="rotate-ccw" class="ui-icon" />
                        {{ __('lf.LF_assessment_interview_reopen') }}
                    </button>
                </form>
            </div>
        @endif
    </div>

    <dl class="ui-summary ui-quiz-summary">
        <div class="ui-summary__item">
            <dt>{{ __('lf.LF_assessment_interview_booking') }}</dt>
            <dd>
                @if ($booking)
                    {{ $hour($booking->starts_at) }}–{{ $hour($booking->ends_at) }} {{ \Illuminate\Support\Carbon::parse($booking->starts_at)->format('d/m/Y') }}
                    <span class="ui-caption ui-framework-description">{{ $booking->examiner_name }} · {{ $place($booking) }}</span>
                @else
                    —
                @endif
            </dd>
        </div>
        @if ($interview->history->isNotEmpty())
            <div class="ui-summary__item">
                <dt>{{ __('lf.LF_assessment_interview_history') }}</dt>
                <dd>
                    @foreach ($interview->history as $old)
                        <span class="ui-caption ui-framework-description">
                            {{ $hour($old->starts_at) }} {{ \Illuminate\Support\Carbon::parse($old->starts_at)->format('d/m/Y') }} · {{ $old->examiner_name }}
                            · {{ __('lf.LF_assessment_interview_booking_status_'.$old->status) }}@if ($old->cancel_reason) ({{ __('lf.LF_assessment_interview_cancel_reason_'.$old->cancel_reason) }})@endif
                        </span>
                    @endforeach
                </dd>
            </div>
        @endif
    </dl>

    @if ($managesInterview && $interview->can_change)
        <div class="mk-tablebar">
            <form method="POST" action="{{ route($interviewRoute.'.book', $attempt->id) }}" class="mk-filter-form">
                @csrf
                <div class="ui-field mk-search">
                    <label class="ui-field__label ui-sr-only" for="assessment-result-interview-slot">{{ __('lf.LF_assessment_interview_booking') }}</label>
                    <select id="assessment-result-interview-slot" name="slot_id" data-ui-kit-select required {!! $selectLabels !!}>
                        <option value="">{{ __('lf.LF_assessment_interview_choose_slot') }}</option>
                        @foreach ($interview->slots as $slot)
                            @continue($booking && (int) $booking->slot_id === (int) $slot->id)
                            <option value="{{ $slot->id }}">{{ $hour($slot->starts_at) }}–{{ $hour($slot->ends_at) }} {{ \Illuminate\Support\Carbon::parse($slot->starts_at)->format('d/m/Y') }} · {{ $slot->examiner_name }} · {{ $place($slot) }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="ui-button ui-button--primary cursor-interaction" @disabled($interview->slots->isEmpty())>
                    <x-backend-icon name="check" class="ui-icon" />
                    {{ $booking ? __('lf.LF_assessment_interview_change_for') : __('lf.LF_assessment_interview_book_for') }}
                </button>
            </form>
            @if ($booking)
                <form method="POST" action="{{ route($interviewRoute.'.cancel', $attempt->id) }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="ui-button ui-button--danger-outline cursor-interaction">{{ __('lf.LF_assessment_interview_cancel_for') }}</button>
                </form>
            @endif
        </div>
        @if ($interview->slots->isEmpty())
            <p class="ui-caption">{{ __('lf.LF_assessment_interview_no_open_slots') }}</p>
        @endif
    @endif
</section>
