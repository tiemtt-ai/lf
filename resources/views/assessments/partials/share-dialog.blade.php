@php
    $selected = count($ids);
    // One row checked opens on its level; many rows, or every row of the filters, open with no level chosen, so that
    // Áp dụng never resets them to Chỉ mình tôi by default (rà UI 2026-12-12).
    $level = $state['scope'] ?? null;
    // A passage takes its questions with it ("3 ngữ liệu · 12 câu"); a quiz not yet published is not seen by recipients
    // ("29 đề · 6 chưa xuất bản").
    $childCounts ??= [];
    $unpublishedCounts ??= [];
    // Áp dụng names the questions that go with a passage, not the quizzes not yet published (the count beside the choice does).
    $countLabel = function (string $scope, int $count, bool $forButton = false) use ($kind, $childCounts, $unpublishedCounts) {
        $label = trans_choice('lf.LF_assessment_share_count_'.$kind, $count, ['count' => $count]);
        $extra = match (true) {
            $count > 0 && isset($childCounts[$scope]) => trans_choice('lf.LF_assessment_share_count_question', $childCounts[$scope], ['count' => $childCounts[$scope]]),
            ! $forButton && ($unpublishedCounts[$scope] ?? 0) > 0 => trans_choice('lf.LF_assessment_share_count_unpublished', $unpublishedCounts[$scope], ['count' => $unpublishedCounts[$scope]]),
            default => null,
        };

        return $extra === null ? $label : __('lf.LF_assessment_share_count_with', ['items' => $label, 'extra' => $extra]);
    };
    // Under the title: a short line on what sharing this kind means, with the rest (and who may change it) in an ⓘ.
    $lead = \Illuminate\Support\Facades\Lang::has('lf.LF_assessment_share_lead_'.$kind) ? __('lf.LF_assessment_share_lead_'.$kind) : null;
    $tip = implode("\n", array_filter([__('lf.LF_assessment_share_dialog_help'),
        \Illuminate\Support\Facades\Lang::has('lf.LF_assessment_share_tip_'.$kind) ? __('lf.LF_assessment_share_tip_'.$kind) : null]));
    $counts = ['selected' => $countLabel('selected', $selected), 'filter' => $countLabel('filter', $filterCount)];
    $applyCounts = ['selected' => $countLabel('selected', $selected, true), 'filter' => $countLabel('filter', $filterCount, true)];
@endphp
{{--
    Chia sẻ hàng loạt (ADR-0040 D2.3, ADR-0041 D6): set the level of the rows checked that the user may change, or of every
    such row of the list's filters. Each choice shows how many rows it touches, and so does Áp dụng.
--}}
{{-- Its own width (data-modal-columns), so the popup looks the same in every list, the rubrics' 2-column host too. --}}
<form class="ui-modal__form ui-share-dialog" method="POST" novalidate data-modal-columns="3" action="{{ $action }}"
      x-data="{
          scope: @js($selected > 0 ? 'selected' : 'filter'),
          level: @js($level),
          people: {{ count($state['user_ids'] ?? []) }},
          // Áp dụng waits for a level, and for a teacher ticked under Người được chọn.
          get ready() {
              return this.counts[this.scope] > 0 && this.level !== null && !(this.level === 'teachers' && this.people === 0);
          },
          counts: { selected: {{ $selected }}, filter: {{ $filterCount }} },
          labels: @js(array_map(fn ($count) => __('lf.LF_assessment_share_apply', ['count' => $count]), $applyCounts)),
          setScope(scope) {
              this.scope = scope;
              // The level shown is the one row's own only while that row is what Áp dụng changes.
              this.level = scope === 'selected' ? @js($level) : null;
              this.$dispatch('share-audience-set', { scope: this.level, ids: this.level ? @js(array_values($state['user_ids'] ?? [])) : [] });
          },
      }"
      @share-audience-changed="level = $event.detail.scope; people = $event.detail.count">
    @csrf
    @method('PUT')
    @foreach ($ids as $id)
        <input type="hidden" name="ids[]" value="{{ $id }}">
    @endforeach
    @foreach ($filters as $name => $value)
        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
    @endforeach
    <header class="ui-modal__header">
        <div>
            <h3 id="assessment-share-dialog-title">{{ __('lf.LF_assessment_share_title_'.$kind) }}</h3>
            @if ($lead)
                {{-- Ngữ liệu, đề, tiêu chí chấm (rà UI 2026-12-12): one line says what sharing it means; the rest is in the ⓘ. --}}
                <p class="ui-caption ui-share-dialog__lead">{{ $lead }}
                    <x-info-tip class="lf-info-tip--lines lf-info-tip--wide" :text="$tip" /></p>
            @else
                <p class="ui-caption">{{ __('lf.LF_assessment_share_dialog_help') }}</p>
            @endif
        </div>
        <button class="ui-modal__close cursor-interaction" type="button" data-ui-dialog-form-cancel
                aria-label="{{ __('lf.LF_common_button_close') }}">×</button>
    </header>
    <div class="ui-modal__body">
        <div class="ui-modal__grid">
            <fieldset class="ui-field ui-field--full">
                <legend class="ui-field__label">{{ __('lf.LF_assessment_share_scope_'.$kind) }}</legend>
                <div class="ui-framework-setup__choices ui-share-dialog__scopes">
                    <label @class(['ui-framework-setup__choice', 'cursor-interaction' => $selected > 0, 'is-disabled' => $selected === 0])>
                        <input type="radio" name="scope" value="selected" :checked="scope === 'selected'" @change="setScope('selected')" @disabled($selected === 0)>
                        <span class="ui-share-dialog__copy">
                            <span class="ui-share-dialog__head">
                                <span class="ui-framework-setup__name">{{ __('lf.LF_assessment_share_scope_selected_'.$kind) }}</span>
                                <span class="ui-share-dialog__count">{{ $counts['selected'] }}</span>
                            </span>
                            <span class="ui-caption">{{ __('lf.LF_assessment_share_scope_selected_'.($selected === 0 ? 'none' : 'help').'_'.$kind) }}</span>
                        </span>
                    </label>
                    <label @class(['ui-framework-setup__choice', 'cursor-interaction' => $filterCount > 0, 'is-disabled' => $filterCount === 0])>
                        <input type="radio" name="scope" value="filter" :checked="scope === 'filter'" @change="setScope('filter')" @disabled($filterCount === 0)>
                        <span class="ui-share-dialog__copy">
                            <span class="ui-share-dialog__head">
                                <span class="ui-framework-setup__name">{{ __('lf.LF_assessment_share_scope_filter') }}</span>
                                <span class="ui-share-dialog__count">{{ $counts['filter'] }}</span>
                            </span>
                            <span class="ui-caption">{{ __('lf.LF_assessment_share_scope_filter_help_'.$kind) }}</span>
                        </span>
                    </label>
                </div>
            </fieldset>
            <x-share-audience id="assessment-share-dialog" :recipients="$recipients"
                              :scope="$level ?? ''" :user-ids="$state['user_ids'] ?? []" />
        </div>
    </div>
    <footer class="ui-modal__footer">
        <span class="ui-caption ui-field__error" role="alert" data-ui-dialog-form-feedback></span>
        <button type="button" class="ui-button cursor-interaction" data-ui-dialog-form-cancel>{{ __('lf.LF_common_button_cancel') }}</button>
        <button type="submit" class="ui-button ui-button--primary cursor-interaction" data-ui-dialog-form-submit
                :disabled="!ready">
            <x-backend-icon name="check" class="ui-icon" />
            <span x-text="labels[scope]">{{ __('lf.LF_assessment_share_apply', ['count' => $applyCounts[$selected > 0 ? 'selected' : 'filter']]) }}</span>
        </button>
    </footer>
</form>
