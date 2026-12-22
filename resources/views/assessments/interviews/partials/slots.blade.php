{{-- Ca hỏi thi of a Bài thi tổ hợp (ADR-0038 D2): the tab of the quiz page. Needs $quiz, $interviewStage, $slots,
     $pastSlots, $activeTab, $routePrefix (the quizzes prefix). --}}
@php
    $hour = fn ($value) => \Illuminate\Support\Carbon::parse($value)->format('H:i');
    $day = fn ($value) => \Illuminate\Support\Carbon::parse($value)->format('d/m/Y');
    $scheduleRoute = str_replace('.quizzes', '.interviews', $routePrefix).'.index';
@endphp
<section id="assessment-quiz-tab-interviews" class="mk-section" aria-labelledby="assessment-interview-slots-title" data-ui-live-region="interview-slots"
         @if ($activeTab !== 'interviews') hidden @endif>
    <div class="mk-tablebar">
        <div>
            {{-- What the slots are for, in a tip by the heading as the other pages explain a section (rà Kiểm tra 2026-12-09). --}}
            <h2 id="assessment-interview-slots-title" class="ui-passage-section-title ui-field__label--tip">
                <span>{{ __('lf.LF_assessment_interview_tab_slots') }}</span>
                <x-info-tip :text="__('lf.LF_assessment_interview_slots_help', ['stage' => $interviewStage->title, 'minutes' => $interviewStage->duration_minutes, 'hours' => \App\Services\Assessment\AssessmentInterviewService::CUTOFF_HOURS])" />
            </h2>
        </div>
        <div class="mk-table-top__actions">
            <a class="ui-button ui-button--outline cursor-interaction" href="{{ route($scheduleRoute, ['view' => 'upcoming', 'quiz_id' => $quiz->id]) }}">
                <x-backend-icon name="calendar" class="ui-icon" />
                {{ __('lf.LF_navigation_menu_assessment_interviews') }}
            </a>
            <button type="button" class="ui-button ui-button--primary cursor-interaction"
                    data-ui-dialog-form-open data-ui-dialog-form-for="assessment-quiz-page"
                    data-url="{{ route($routePrefix.'.interview-slots.create', $quiz->id) }}" aria-haspopup="dialog">
                <x-backend-icon name="plus" class="ui-icon" />
                {{ __('lf.LF_assessment_interview_slot_create') }}
            </button>
        </div>
    </div>

    <nav class="ui-chip-list ui-interview-views" aria-label="{{ __('lf.LF_assessment_interview_tab_slots') }}">
        @foreach (['upcoming' => false, 'past' => true] as $key => $past)
            <a href="{{ route($routePrefix.'.show', ['id' => $quiz->id, 'tab' => 'interviews'] + ($past ? ['slots' => 'past'] : [])) }}"
               @class(['ui-chip', 'cursor-interaction', 'is-active' => $pastSlots === $past]) @if ($pastSlots === $past) aria-current="page" @endif>
                {{ __('lf.LF_assessment_interview_slots_'.$key) }}
            </a>
        @endforeach
    </nav>

    <div class="mk-table-scroll" role="region" aria-label="{{ __('lf.LF_assessment_interview_tab_slots') }}" tabindex="0">
        <table class="ui-asm-table ui-asm-table--wide" aria-labelledby="assessment-interview-slots-title">
            <colgroup>
                <col class="mk-col-sequence">
                <col class="mk-col-date">
                <col>
                <col>
                <col>
                <col class="mk-col-status">
                <col class="mk-col-action-wide">
            </colgroup>
            <thead>
                <tr>
                    <th scope="col" class="mk-sequence">{{ __('lf.table_no') }}</th>
                    <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_interview_slot_time') }}</th>
                    <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_interview_examiner') }}</th>
                    <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_interview_place') }}</th>
                    <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_interview_students') }}</th>
                    {{-- Each slot status in the header's tip, names bold (rà Kiểm tra 2026-12-09). --}}
                    @php
                        $slotStatusHelp = collect(['open', 'cancelled'])->map(fn ($status) => '• '.__('lf.LF_assessment_interview_slot_status_'.$status)."\t"
                            .__('lf.LF_assessment_interview_slot_status_'.$status.'_help', ['hours' => \App\Services\Assessment\AssessmentInterviewService::CUTOFF_HOURS]))->implode("\n");
                    @endphp
                    <th scope="col" class="ux-action-cell">{{ __('lf.LF_assessment_category_status') }}
                        <x-info-tip class="lf-info-tip--wide" align="end" :text="$slotStatusHelp" /></th>
                    <th scope="col" class="ux-action-cell">{{ __('lf.table_actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($slots as $slot)
                    @php
                        $open = $slot->status === 'open';
                        $booked = $slot->bookings->where('status', 'booked')->count();
                        $label = $day($slot->starts_at).' '.$hour($slot->starts_at);
                    @endphp
                    <tr data-interview-slot="{{ $slot->id }}">
                        <td class="mk-sequence" data-label="{{ __('lf.table_no') }}">{{ $loop->iteration }}</td>
                        <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_interview_slot_time') }}">
                            <span class="mk-name-line"><strong>{{ $hour($slot->starts_at) }}–{{ $hour($slot->ends_at) }}</strong></span>
                            <p class="ui-caption">{{ $day($slot->starts_at) }}</p>
                        </td>
                        <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_interview_examiner') }}">{{ $slot->examiner_name }}</td>
                        <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_interview_place') }}">
                            {{ $slot->place_type === 'online' ? __('lf.LF_assessment_interview_place_online') : $slot->place }}
                            @if ($slot->note)<p class="ui-caption">{{ $slot->note }}</p>@endif
                        </td>
                        <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_interview_students') }}">
                            <span class="mk-name-line">{{ __('lf.LF_assessment_interview_seats', ['taken' => $slot->taken, 'capacity' => $slot->capacity]) }}</span>
                            @if ($slot->bookings->isNotEmpty())
                                <p class="ui-caption">{{ $slot->bookings->map(fn ($b) => $b->student_name.($b->status === 'booked' ? '' : ' ('.__('lf.LF_assessment_interview_booking_status_'.$b->status).')'))->implode(', ') }}</p>
                            @endif
                        </td>
                        <td class="ux-action-cell" data-label="{{ __('lf.LF_assessment_category_status') }}">
                            <span @class(['ui-status', 'ui-status--active' => $open, 'ui-status--archived' => ! $open])>{{ __('lf.LF_assessment_interview_slot_status_'.$slot->status) }}</span>
                        </td>
                        <td class="ux-action-cell" @if ($open && ! $pastSlots) data-label="{{ __('lf.table_actions') }}" @endif>
                            @if ($open && ! $pastSlots)
                                <button type="button" class="ux-row-edit cursor-interaction" data-ui-dialog-form-open
                                        data-url="{{ route($routePrefix.'.interview-slots.edit', [$quiz->id, $slot->id]) }}" aria-haspopup="dialog"
                                        aria-label="{{ __('lf.LF_assessment_interview_slot_edit') }}: {{ $label }}"
                                        data-tooltip="{{ __('lf.LF_assessment_interview_slot_edit') }}">
                                    <x-backend-icon name="square-pen" class="ui-icon" />
                                </button>
                                @if (! $slot->used)
                                    <button type="button" class="ux-row-edit cursor-interaction" data-ui-row-delete
                                            data-url="{{ route($routePrefix.'.interview-slots.destroy', [$quiz->id, $slot->id]) }}"
                                            data-confirm-title="{{ __('lf.LF_assessment_interview_slot_delete') }}"
                                            data-confirm-message="{{ __('lf.LF_assessment_interview_slot_delete_confirm', ['time' => $label]) }}"
                                            data-confirm-label="{{ __('lf.LF_assessment_category_bulk_delete') }}"
                                            aria-label="{{ __('lf.LF_assessment_interview_slot_delete') }}: {{ $label }}"
                                            data-tooltip="{{ __('lf.LF_assessment_interview_slot_delete') }}">
                                        <x-backend-icon name="trash-2" class="ui-icon" />
                                    </button>
                                @else
                                    <button type="button" class="ux-row-edit cursor-interaction" data-ui-confirm-post
                                            data-url="{{ route($routePrefix.'.interview-slots.cancel', [$quiz->id, $slot->id]) }}"
                                            data-confirm-title="{{ __('lf.LF_assessment_interview_slot_cancel') }}"
                                            data-confirm-message="{{ trans_choice('lf.LF_assessment_interview_slot_cancel_confirm', $booked, ['time' => $label, 'count' => $booked]) }}"
                                            data-confirm-label="{{ __('lf.LF_assessment_interview_slot_cancel') }}"
                                            aria-label="{{ __('lf.LF_assessment_interview_slot_cancel') }}: {{ $label }}"
                                            data-tooltip="{{ __('lf.LF_assessment_interview_slot_cancel') }}">
                                        <x-backend-icon name="x" class="ui-icon" />
                                    </button>
                                @endif
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr class="mk-empty-row">
                        <td class="mk-empty" colspan="7">
                            <div role="status">
                                <strong>{{ $pastSlots ? __('lf.LF_assessment_interview_no_past_slots') : __('lf.LF_assessment_interview_no_slots') }}</strong>
                                @unless ($pastSlots)<p class="ui-caption">{{ __('lf.LF_assessment_interview_no_slots_help') }}</p>@endunless
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
