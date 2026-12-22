{{-- Thêm học viên to a hand-picked Lượt giao (ADR-0036 D4.1): who holds one of its registrations, or has used it up, is not listed (ADR-0036 Amendment 1.19). --}}
<form class="ui-modal__form" method="POST" novalidate data-modal-columns="2" action="{{ route($routePrefix.'.students.store', $assignment->id) }}"
      x-data="{ q: '', chosen: 0, show(text) { return this.q.trim() === '' || text.includes(this.q.trim().toLowerCase()); } }"
      x-on:change="chosen = $el.querySelectorAll('input[name=&quot;student_ids[]&quot;]:checked').length">
    @csrf
    <header class="ui-modal__header">
        <div>
            <h3 id="assessment-assignment-students-title">{{ __('lf.LF_assessment_assignment_add_students') }}</h3>
        </div>
        <button class="ui-modal__close cursor-interaction" type="button" data-ui-dialog-form-cancel
                aria-label="{{ __('lf.LF_common_button_close') }}">×</button>
    </header>
    <div class="ui-modal__body">
        <div class="ui-modal__grid">
            {{-- The popup's note on a light card at the top of the body, as the other forms say their notes (rà Kiểm tra 2026-12-09). --}}
            <div class="ui-note-card ui-field--full">
                <p class="ui-note-card__text">{{ __('lf.LF_assessment_assignment_add_students_help') }}</p>
            </div>
            <div class="ui-field ui-field--full" data-ui-error-for="student_ids">
                <span class="ui-field__label" id="assessment-assignment-add-students">
                    <span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_registration_students') }}
                    <span class="ui-caption" x-show="chosen > 0" x-text="@js(__('lf.LF_assessment_registration_chosen')).replace(':count', chosen)"></span>
                </span>
                <input type="search" x-model="q" aria-label="{{ __('lf.LF_common_button_search') }}" placeholder="{{ __('lf.LF_assessment_registration_student_search') }}">
                <div class="ui-pick-list" role="group" aria-labelledby="assessment-assignment-add-students">
                    @forelse ($students as $student)
                        <label class="ui-pick-row cursor-interaction" data-search="{{ mb_strtolower($student->name.' '.$student->email) }}" x-show="show($el.dataset.search)">
                            <input type="checkbox" class="ui-bulk-box" name="student_ids[]" value="{{ $student->id }}">
                            <span>
                                <span>{{ $student->name }}</span>
                                <span class="ui-caption">{{ $student->email }}</span>
                            </span>
                            <span></span>
                        </label>
                    @empty
                        <p class="ui-caption ui-pick-empty">{{ __('lf.LF_assessment_registration_no_students') }}</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
    <footer class="ui-modal__footer">
        <span class="ui-caption ui-field__error" role="alert" data-ui-dialog-form-feedback></span>
        <button type="button" class="ui-button cursor-interaction" data-ui-dialog-form-cancel>{{ __('lf.LF_common_button_cancel') }}</button>
        <button type="submit" class="ui-button ui-button--primary cursor-interaction" data-ui-dialog-form-submit>
            <x-backend-icon name="check" class="ui-icon" />
            {{ __('lf.LF_assessment_assignment_add_students') }}
        </button>
    </footer>
</form>
