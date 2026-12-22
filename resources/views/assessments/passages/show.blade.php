@extends('layouts.backend')

@section('title', $passage->title)
@section('page_title', $passage->title)

@section('page_title_hidden', '1')

@section('page_back')
    <x-page-back-link :href="route($routePrefix.'.index')" :label="__('lf.LF_assessment_passage_back')" />
@endsection

@section('vite')
    @parent
    @vite(['resources/css/admin/admin-ui-kit.css', 'resources/js/admin-ui-kit-controls.js', 'resources/js/admin-ui-kit-dialog-form.js', 'resources/js/assessment-markup.js', 'resources/js/admin-ui-kit-row-actions.js'])
@endsection

@section('content')
@php
    $statusClass = ['draft' => 'ui-status--draft', 'published' => 'ui-status--active', 'archived' => 'ui-status--archived'];
    $archived = $passage->status === 'archived';
    // Image n of the content is the n-th image slot (ADR-0036 D7.11).
    $imageSlots = collect(array_keys($media))->filter(fn (string $slot) => str_starts_with($slot, 'prompt_image'))->values();
    $figures = $imageSlots->mapWithKeys(fn (string $slot, int $i) => [$i + 1 => $media[$slot] ? ['url' => $media[$slot]['url']] : null])->filter()->all();
    $placedSlots = collect(\App\Services\Assessment\AssessmentMarkup::placed($passage->content, $passage->content_format ?? 'plain'))
        ->map(fn (int $n) => $imageSlots->get($n - 1))->filter()->all();
@endphp
<div id="assessment-passage-page" class="lf-admin-ui lf-admin-ui--list" data-ui-dialog-form-scope data-ui-row-actions
     data-assessment-section="passages" data-assessment-passage="{{ $passage->id }}"
     data-csrf="{{ csrf_token() }}"
     data-msg-delete-error="{{ __('lf.LF_assessment_question_delete_error') }}"
     data-msg-session-expired="{{ __('lf.LF_assessment_category_session_expired') }}">
    <x-ui-list-toasts />

    @if ($errors->any())
        <div class="admin-alert admin-alert-danger">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Saving a dialog refetches this page and swaps the live regions below. --}}
    <form method="GET" action="{{ route($routePrefix.'.show', $passage->id) }}" data-ui-live-filter hidden></form>

    <x-ui-list-head :title="$passage->title" :text="__('lf.LF_assessment_passage_show_help')" />

    <section class="mk-section" aria-labelledby="assessment-passage-info-title" data-ui-live-region="info">
        <div class="ui-summary-head">
            <div>
                <h2 id="assessment-passage-info-title">{{ __('lf.LF_assessment_passage_info') }}</h2>
                {{-- Dùng chung của người khác (ADR-0040 D3.2): read-only; its ready questions are added from a quiz. --}}
                @unless ($canEdit)
                    <p class="ui-caption">{{ __('lf.LF_assessment_passage_view_shared', ['name' => $authorName]) }}</p>
                @endunless
                {{-- Ngữ liệu tương đương (ADR-0042 D2.3): whose equivalent, and whether it matches. --}}
                @if ($original)
                    <p class="ui-caption" data-variant-of>
                        <a class="ui-link-button cursor-interaction" href="{{ route($routePrefix.'.show', $original->id) }}">{{ __('lf.LF_assessment_variant_passage_of', ['title' => $original->title]) }}</a>
                        · <span @class(['ui-status', 'ui-status--active' => $matchesOriginal, 'ui-status--draft' => ! $matchesOriginal])>{{ __($matchesOriginal ? 'lf.LF_assessment_variant_passage_match' : 'lf.LF_assessment_variant_passage_mismatch') }}</span>
                        @if ($mismatch) <span data-variant-mismatch>{{ $mismatch }}</span> @endif
                    </p>
                @endif
            </div>
            @if ($canEdit)
                <div class="mk-table-top__actions">
                    @if ($original)
                        <button type="button" class="ui-button ui-button--outline cursor-interaction" data-ui-confirm-post data-confirm-tone="primary"
                                data-url="{{ route($routePrefix.'.variants.detach', $passage->id) }}"
                                data-confirm-title="{{ __('lf.LF_assessment_variant_detach') }}"
                                data-confirm-message="{{ __('lf.LF_assessment_variant_passage_detach_confirm') }}"
                                data-confirm-label="{{ __('lf.LF_assessment_variant_detach') }}">
                            <x-backend-icon name="unlink" class="ui-icon" />
                            {{ __('lf.LF_assessment_variant_detach') }}
                        </button>
                    @endif
                    <button type="button" class="ui-button ui-button--outline cursor-interaction" data-ui-dialog-form-open
                            data-ui-dialog-form-for="assessment-passage-page"
                            data-url="{{ route($routePrefix.'.edit', $passage->id) }}" aria-haspopup="dialog">
                        <x-backend-icon name="square-pen" class="ui-icon" />
                        {{ __('lf.LF_assessment_passage_edit') }}
                    </button>
                </div>
            @endif
        </div>
        <dl class="ui-summary">
            <div class="ui-summary__item">
                <dt>{{ __('lf.LF_assessment_category_status') }}</dt>
                <dd><span class="ui-status {{ $statusClass[$passage->status] ?? '' }}">{{ __('lf.LF_assessment_question_status_'.$passage->status) }}</span></dd>
            </div>
            <div class="ui-summary__item">
                <dt>{{ __('lf.LF_assessment_question_category') }}</dt>
                <dd @class(['mk-na' => ! $category])>{{ $category ?? __('lf.LF_assessment_question_no_category') }}</dd>
            </div>
            <div class="ui-summary__item">
                <dt>{{ __('lf.LF_assessment_question_skill') }}</dt>
                <dd @class(['mk-na' => ! $passage->skill_type])>{{ $passage->skill_type ? __('lf.LF_assessment_question_skill_'.$passage->skill_type) : __('lf.LF_assessment_passage_unset') }}</dd>
            </div>
            <div class="ui-summary__item">
                <dt>{{ __('lf.LF_assessment_share_title') }}</dt>
                <dd>{{ $shareLabel }}</dd>
            </div>
            <div class="ui-summary__item">
                <dt>{{ __('lf.LF_assessment_question_level') }}</dt>
                <dd @class(['mk-na' => ! $passage->difficulty_level])>{{ $passage->difficulty_level ? __('lf.LF_assessment_question_level_'.$passage->difficulty_level) : __('lf.LF_assessment_passage_unset') }}</dd>
            </div>
            <div class="ui-summary__item ui-summary__item--wide">
                <dt>{{ __('lf.LF_assessment_passage_content') }}</dt>
                <dd class="ui-passage-content">{{ filled($passage->content) ? \App\Services\Assessment\AssessmentMarkup::html($passage->content, $passage->content_format ?? 'plain', null, $figures) : __('lf.LF_assessment_passage_no_content') }}</dd>
            </div>
            {{-- Images the content places are drawn in it; the others are listed here (ADR-0036 D7.11). --}}
            @foreach ($media as $slot => $item)
                @continue (! $item || in_array($slot, $placedSlots, true))
                @php $role = str_starts_with($slot, 'prompt_image') ? 'prompt_image' : $slot; @endphp
                <div class="ui-summary__item ui-summary__item--wide">
                    <dt>{{ $role === 'prompt_image' ? __('lf.LF_assessment_markup_image_alt', ['number' => $imageSlots->search($slot) + 1]) : __('lf.LF_assessment_passage_'.$role) }}</dt>
                    <dd>
                        @if ($item['url'])
                            @if ($role === 'prompt_image')
                                <img class="ui-passage-media" src="{{ $item['url'] }}" alt="{{ $item['name'] }}">
                            @elseif ($role === 'prompt_audio')
                                <audio class="ui-passage-media" controls preload="metadata" src="{{ $item['url'] }}"></audio>
                            @else
                                <video class="ui-passage-media" controls preload="metadata" src="{{ $item['url'] }}"></video>
                            @endif
                        @else
                            <span class="ui-caption">{{ $item['name'] }} · {{ __('lf.LF_assessment_passage_media_processing') }}</span>
                        @endif
                    </dd>
                </div>
            @endforeach
        </dl>
    </section>

    {{-- Ngữ liệu tương đương (ADR-0042 D2, D3): the original's group, each with whether it matches (D2.3). --}}
    @unless ($original)
        <section class="mk-section ui-variant-group" aria-labelledby="assessment-passage-variants-title" data-passage-variants>
            <div class="ui-summary-head">
                <div>
                    <h2 id="assessment-passage-variants-title" class="ui-field__label--tip">
                        <span>{{ __('lf.LF_assessment_variant_passage_title', ['count' => $equivalents->count(), 'max' => $groupMax - 1]) }}</span>
                        <x-info-tip class="lf-info-tip--wide" :text="__('lf.LF_assessment_variant_passage_help')" />
                    </h2>
                </div>
                @if ($canEdit)
                    <div class="mk-table-top__actions">
                        <button type="button" class="ui-button ui-button--outline cursor-interaction" data-ui-dialog-form-open data-ui-dialog-form-for="assessment-passage-page"
                                data-url="{{ route($routePrefix.'.variants.attach.create', $passage->id) }}" aria-haspopup="dialog" @disabled($equivalents->count() >= $groupMax - 1)>
                            <x-backend-icon name="link" class="ui-icon" />{{ __('lf.LF_assessment_variant_passage_attach') }}
                        </button>
                        <button type="button" class="ui-button ui-button--primary cursor-interaction" data-ui-confirm-post data-confirm-tone="primary"
                                data-url="{{ route($routePrefix.'.variants.store', $passage->id) }}"
                                data-confirm-title="{{ __('lf.LF_assessment_variant_passage_create') }}"
                                data-confirm-message="{{ __('lf.LF_assessment_variant_passage_create_confirm') }}"
                                data-confirm-label="{{ __('lf.LF_assessment_variant_passage_create') }}" @disabled($equivalents->count() >= $groupMax - 1)>
                            <x-backend-icon name="copy-plus" class="ui-icon" />{{ __('lf.LF_assessment_variant_passage_create') }}
                        </button>
                    </div>
                @endif
            </div>
            @if ($equivalents->isEmpty())
                <p class="ui-caption ui-variant-group__empty">{{ __('lf.LF_assessment_variant_passage_empty') }}</p>
            @else
                <div class="mk-table-scroll" role="region" aria-labelledby="assessment-passage-variants-title" tabindex="0">
                    <table class="ui-asm-table" aria-labelledby="assessment-passage-variants-title">
                        <colgroup>
                            <col class="mk-col-sequence">
                            <col>
                            <col class="ui-variant-group__col-fit">
                            <col class="ui-asm-col-status">
                        </colgroup>
                        <thead>
                            <tr>
                                <th scope="col" class="mk-sequence">{{ __('lf.table_no') }}</th>
                                <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_passage_title') }}</th>
                                <th scope="col" class="ux-action-cell">{{ __('lf.LF_assessment_variant_passage_fit') }}</th>
                                <th scope="col" class="ux-action-cell">{{ __('lf.LF_assessment_category_status') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($equivalents as $equivalent)
                                <tr data-passage-variant="{{ $equivalent->id }}">
                                    <td class="mk-sequence" data-label="{{ __('lf.table_no') }}">{{ $loop->iteration }}</td>
                                    <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_passage_title') }}">
                                        <span class="mk-name-line"><a class="mk-name-text" href="{{ route($routePrefix.'.show', $equivalent->id) }}" title="{{ $equivalent->title }}">{{ $equivalent->title }}</a></span>
                                        <p class="ui-caption">{{ trans_choice('lf.LF_assessment_quiz_picker_ready_count', $equivalent->question_count, ['count' => $equivalent->question_count]) }}</p>
                                    </td>
                                    <td class="ux-action-cell" data-label="{{ __('lf.LF_assessment_variant_passage_fit') }}">
                                        <span @class(['ui-status', 'ui-status--active' => $equivalent->matches, 'ui-status--draft' => ! $equivalent->matches])>{{ __($equivalent->matches ? 'lf.LF_assessment_variant_passage_match' : 'lf.LF_assessment_variant_passage_mismatch') }}</span>
                                        @if ($equivalent->mismatch)
                                            <p class="ui-caption" data-variant-mismatch>{{ $equivalent->mismatch }}</p>
                                        @endif
                                    </td>
                                    <td class="ux-action-cell" data-label="{{ __('lf.LF_assessment_category_status') }}">
                                        <span class="ui-status {{ $statusClass[$equivalent->status] ?? '' }}">{{ __('lf.LF_assessment_question_status_'.$equivalent->status) }}</span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endunless

    {{-- rà Kiểm tra 2026-12-05: its own card under the info (16px apart, same head), the order hint in ⓘ, a warning when a child
         is not Sẵn sàng (a passage brings only its ready children into a quiz, and with none it is not offered at all), and
         ↑ ↓ move a child in place: the table is fetched again, the page does not reload. --}}
    @php
        $notReady = $children->where('status', '!=', 'published')->count();
    @endphp
    <section class="mk-section ui-passage-questions" aria-labelledby="assessment-passage-questions-title"
             x-data="{
                 async move(form) {
                     const row = form.closest('[data-passage-question]');
                     const id = row?.dataset.passageQuestion;
                     const direction = form.querySelector('[name=direction]').value;
                     const response = await fetch(form.action, { method: 'POST', body: new FormData(form), credentials: 'same-origin',
                         headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }).catch(() => null);
                     if (! response?.ok) { form.submit(); return; }
                     const page = this.$root.closest('.lf-admin-ui');
                     page.addEventListener('ui-live-filter-updated', () => {
                         const moved = page.querySelector('[data-passage-question=&quot;' + id + '&quot;]');
                         const same = moved?.querySelector('input[name=direction][value=' + direction + ']')?.form.querySelector('button');
                         (same && ! same.disabled ? same : moved?.querySelector('button:not(:disabled)'))?.focus();
                     }, { once: true });
                     page.querySelector('form[data-ui-live-filter]').requestSubmit();
                 },
             }">
        <div class="mk-tablebar ui-passage-questions__head">
            <div>
                <h2 id="assessment-passage-questions-title" class="ui-passage-section-title ui-field__label--tip">
                    <span>{{ __('lf.LF_assessment_passage_questions') }}</span>
                    <x-info-tip :text="__('lf.LF_assessment_passage_questions_help')" />
                </h2>
                <div data-ui-live-region="questions-note">
                    @if (! $archived && $children->isNotEmpty() && $notReady > 0)
                        <p class="ui-caption ui-caption--warning" role="status">
                            {{ $notReady === $children->count() ? __('lf.LF_assessment_passage_none_ready') : trans_choice('lf.LF_assessment_passage_not_ready', $notReady, ['count' => $notReady]) }}
                        </p>
                    @endif
                </div>
            </div>
            @if ($canEdit)
            <x-ui-list-toolbar :url="route($questionRoute.'.bulk-destroy')" name="ids[]"
                :label="__('lf.LF_assessment_category_bulk_delete')"
                :confirm-title="__('lf.LF_assessment_question_bulk_delete_title')"
                :confirm-message="__('lf.LF_assessment_question_bulk_delete_confirm', ['count' => ':count'])"
                :confirm-label="__('lf.LF_assessment_category_bulk_delete')">
                <x-slot:create>
                    @unless ($archived)
                        <button type="button" class="ui-button ui-button--outline cursor-interaction"
                                data-ui-dialog-form-open data-ui-dialog-form-for="assessment-passage-page"
                                data-url="{{ route($questionRoute.'.create', ['passage_id' => $passage->id]) }}" aria-haspopup="dialog">
                            <x-backend-icon name="plus" class="ui-icon" />
                            {{ __('lf.LF_assessment_passage_add_question') }}
                        </button>
                    @endunless
                </x-slot:create>
            </x-ui-list-toolbar>
            @endif
        </div>

        <div class="mk-table-scroll" data-ui-live-region="questions" role="region" aria-label="{{ __('lf.LF_assessment_passage_questions') }}" tabindex="0">
            <table class="ui-passage-items" aria-labelledby="assessment-passage-questions-title">
                <colgroup>
                    <col class="ui-col-check">
                    <col class="mk-col-sequence">
                    <col>
                    <col class="mk-col-count">
                    <col class="mk-col-status">
                    <col class="mk-col-action-wide">
                </colgroup>
                <thead>
                    <tr>
                        <th scope="col" class="ui-check-cell">
                            <input type="checkbox" class="ui-bulk-box" data-ui-bulk-select-all aria-label="{{ __('lf.LF_assessment_question_select_all') }}">
                        </th>
                        <th scope="col" class="mk-sequence">{{ __('lf.table_no') }}</th>
                        <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_question_prompt') }}</th>
                        <th scope="col" class="mk-count-cell">{{ __('lf.LF_assessment_question_points') }}</th>
                        <th scope="col" class="ux-action-cell">{{ __('lf.LF_assessment_category_status') }}</th>
                        <th scope="col" class="ux-action-cell">{{ __('lf.table_actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($children as $question)
                        @php
                            $deleteBlocker = match (true) {
                                (int) $question->version_count > 0 => trans_choice('lf.LF_assessment_question_delete_blocked_versions', (int) $question->version_count, ['count' => $question->version_count]),
                                (int) $question->quiz_count > 0 => trans_choice('lf.LF_assessment_question_delete_blocked_quizzes', (int) $question->quiz_count, ['count' => $question->quiz_count]),
                                default => null,
                            };
                            $label = \Illuminate\Support\Str::limit((string) $question->prompt, 60);
                        @endphp
                        <tr data-passage-question="{{ $question->id }}">
                            <td class="ui-check-cell" data-label="{{ __('lf.LF_assessment_question_select') }}">
                                @if ($deleteBlocker || ! $canEdit)
                                    <span class="ui-bulk-lock" tabindex="0" data-tooltip="{{ $canEdit ? $deleteBlocker : __('lf.LF_assessment_share_not_yours') }}" data-tooltip-align="start">
                                        <input type="checkbox" class="ui-bulk-box" disabled aria-label="{{ $canEdit ? $deleteBlocker : __('lf.LF_assessment_share_not_yours') }}">
                                    </span>
                                @else
                                    <input type="checkbox" class="ui-bulk-box" data-ui-bulk-item value="{{ $question->id }}"
                                           aria-label="{{ __('lf.LF_assessment_question_select') }}: {{ $label }}">
                                @endif
                            </td>
                            <td class="mk-sequence" data-label="{{ __('lf.table_no') }}">{{ $loop->iteration }}</td>
                            <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_question_prompt') }}">
                                <span class="mk-name-line"><span class="mk-name-text ui-passage-prompt">{{ $question->prompt }}</span></span>
                                <p class="ui-caption">{{ __('lf.LF_assessment_question_type_'.$question->question_type) }}</p>
                            </td>
                            <td class="mk-count-cell" data-label="{{ __('lf.LF_assessment_question_points') }}">{{ \App\Support\ScoreNumber::format($question->default_points) }}</td>
                            <td class="ux-action-cell" data-label="{{ __('lf.LF_assessment_category_status') }}">
                                <span class="ui-status {{ $statusClass[$question->status] ?? '' }}">{{ __('lf.LF_assessment_question_status_'.$question->status) }}</span>
                            </td>
                            <td class="ux-action-cell" data-label="{{ __('lf.table_actions') }}">
                                @php $openLabel = $canEdit ? __('lf.LF_assessment_question_edit') : __('lf.LF_assessment_question_view'); @endphp
                                @if ($canEdit)
                                <span class="ui-passage-move">
                                    @foreach (['up' => ! $loop->first, 'down' => ! $loop->last] as $direction => $enabled)
                                        <form method="POST" action="{{ route($routePrefix.'.questions.move', [$passage->id, $question->id]) }}" x-on:submit.prevent="move($el)">
                                            @csrf
                                            <input type="hidden" name="direction" value="{{ $direction }}">
                                            <button type="submit" class="ux-row-edit cursor-interaction" @disabled(! $enabled)
                                                    aria-label="{{ __('lf.LF_assessment_passage_move_'.$direction) }}: {{ $label }}"
                                                    data-tooltip="{{ __('lf.LF_assessment_passage_move_'.$direction) }}">
                                                <x-backend-icon name="chevron-down" @class(['ui-icon', 'ui-icon--flip' => $direction === 'up']) />
                                            </button>
                                        </form>
                                    @endforeach
                                </span>
                                @endif
                                <button type="button" class="ux-row-edit cursor-interaction" data-ui-dialog-form-open
                                        data-url="{{ route($questionRoute.'.edit', $question->id) }}" aria-haspopup="dialog"
                                        aria-label="{{ $openLabel }}: {{ $label }}" data-tooltip="{{ $openLabel }}">
                                    <x-backend-icon :name="$canEdit ? 'square-pen' : 'eye'" class="ui-icon" />
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr class="mk-empty-row">
                            <td class="mk-empty" colspan="6">
                                <div role="status">
                                    <strong>{{ __('lf.LF_assessment_passage_questions_empty') }}</strong>
                                    <p class="ui-caption">{{ $archived ? __('lf.LF_assessment_passage_error_archived') : __('lf.LF_assessment_passage_questions_empty_help') }}</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @include('assessments.passages.partials.dialog-host', ['dialogTitleId' => 'assessment-passage-dialog-title assessment-question-dialog-title'])
</div>
@endsection
