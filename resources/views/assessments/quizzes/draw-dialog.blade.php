@php
    $selectLabels = 'data-ui-empty-label="'.e(__('lf.LF_assessment_category_no_options')).'" data-ui-clear-label="'.e(__('lf.LF_assessment_category_clear_selection')).'"';
    $trim = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    $rows = collect($lines)->values()->map(fn (array $line, int $i) => [
        'uid' => $i + 1,
        'category_id' => $line['category_id'] === null ? '' : (string) $line['category_id'],
        'difficulty' => $line['difficulty'] ?? '',
        'skill' => $line['skill'] ?? '',
        'count' => (string) $line['count'],
        'points' => $trim($line['points']),
    ]);
    $max = \App\Services\Assessment\AssessmentDrawRules::MAX_PER_ATTEMPT;
    $maxLines = \App\Services\Assessment\AssessmentDrawRules::MAX_LINES;
@endphp
{{--
    Sửa luật of Bốc câu mỗi lượt (ADR-0039 D2): one line "lấy bao nhiêu câu, từ đâu" a row (Danh mục, Độ khó, Kỹ năng,
    Số câu, Điểm/câu); each row says how many questions the bank lets it draw now, asked again (nothing saved) as the
    row changes. A field left at Tất cả is not filtered: a school sets chapters and levels, a language centre skills too.
--}}
<form class="ui-modal__form ui-draw-dialog" method="POST" novalidate data-modal-columns="3"
      action="{{ route($routePrefix.'.draw-rules.update', $quizId) }}"
      data-draw-counts-url="{{ route($routePrefix.'.draw-rules.counts', $quizId) }}"
      x-data="{
          url: $el.dataset.drawCountsUrl,
          lines: @js($rows),
          counts: @js($counts),
          next: {{ $rows->count() + 1 }},
          max: {{ $max }},
          maxLines: {{ $maxLines }},
          timer: null,
          total() { return this.lines.reduce((sum, line) => sum + Math.max(0, parseInt(line.count, 10) || 0), 0); },
          points() {
              const value = this.lines.reduce((sum, line) => sum + Math.max(0, parseInt(line.count, 10) || 0) * (parseFloat(String(line.points).replace(',', '.')) || 0), 0);
              return String(Math.round(value * 100) / 100).replace('.', ',');
          },
          short(index) { return this.counts[index] !== undefined && this.counts[index] < (parseInt(this.lines[index].count, 10) || 0); },
          add() {
              if (this.lines.length >= this.maxLines) return;
              this.lines.push({ uid: this.next++, category_id: '', difficulty: '', skill: '', count: '10', points: '1' });
              this.counts.push(undefined);
              this.refresh();
          },
          remove(index) {
              this.lines.splice(index, 1);
              this.counts.splice(index, 1);
              this.refresh();
          },
          // Asked again a moment after the last change, so typing a count does not send one request a key.
          refresh() {
              clearTimeout(this.timer);
              this.timer = setTimeout(async () => {
                  const data = new FormData($root);
                  data.delete('_method');
                  const response = await fetch(this.url, { method: 'POST', body: data, credentials: 'same-origin',
                      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }).catch(() => null);
                  const result = response?.ok ? await response.json().catch(() => null) : null;
                  if (result?.counts) this.counts = result.counts;
              }, 300);
          },
      }">
    @csrf
    @method('PUT')
    <header class="ui-modal__header">
        <div>
            <h3 id="assessment-quiz-draw-title">{{ __('lf.LF_assessment_draw_edit') }}</h3>
            <p class="ui-caption">{{ __('lf.LF_assessment_draw_edit_help') }}</p>
        </div>
        <button class="ui-modal__close cursor-interaction" type="button" data-ui-dialog-form-cancel
                aria-label="{{ __('lf.LF_common_button_close') }}">×</button>
    </header>
    <div class="ui-modal__body">
        <div class="ui-modal__grid">
            <p class="ui-caption ui-field--full ui-draw-kinds">
                {{ __('lf.LF_assessment_draw_kinds') }}
                <x-info-tip :text="__('lf.LF_assessment_draw_kinds_tip')" :label="__('lf.LF_assessment_draw_kinds_label')" />
            </p>
            <div class="ui-field ui-field--full" data-ui-error-for="draw_rules">
                <div class="ui-table-wrap">
                    <table class="ui-table ui-draw-table" aria-labelledby="assessment-quiz-draw-title">
                        <thead>
                            <tr>
                                <th scope="col" class="mk-sequence">{{ __('lf.table_no') }}</th>
                                <th scope="col">{{ __('lf.LF_assessment_question_category') }}</th>
                                <th scope="col">{{ __('lf.LF_assessment_question_level') }}</th>
                                <th scope="col">{{ __('lf.LF_assessment_question_skill') }}</th>
                                <th scope="col">{{ __('lf.LF_assessment_draw_count') }}</th>
                                <th scope="col">{{ __('lf.LF_assessment_draw_points') }}</th>
                                <th scope="col">
                                    {{ __('lf.LF_assessment_draw_bank') }}
                                    <x-info-tip :text="__('lf.LF_assessment_draw_bank_tip')" :label="__('lf.LF_assessment_draw_bank')" />
                                </th>
                                <th scope="col"><span class="ui-sr-only">{{ __('lf.table_actions') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="(line, index) in lines" :key="line.uid">
                                <tr>
                                    <td class="mk-sequence" x-text="index + 1"></td>
                                    <td data-label="{{ __('lf.LF_assessment_question_category') }}">
                                        <div class="ui-field" :data-ui-error-for="'draw_rules.' + index + '.category_id'">
                                            <label class="ui-sr-only" :for="'draw-category-' + line.uid" x-text="@js(__('lf.LF_assessment_question_category')) + ' ' + (index + 1)"></label>
                                            <select :id="'draw-category-' + line.uid" :name="'draw_rules[' + index + '][category_id]'" x-model="line.category_id"
                                                    data-ui-kit-select {!! $selectLabels !!} x-init="$nextTick(() => window.LFUiKitSelect?.($el))" @change="refresh()">
                                                <option value="">{{ __('lf.LF_assessment_draw_all_categories') }}</option>
                                                @foreach ($categories as $category)
                                                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </td>
                                    <td data-label="{{ __('lf.LF_assessment_question_level') }}">
                                        <div class="ui-field" :data-ui-error-for="'draw_rules.' + index + '.difficulty'">
                                            <label class="ui-sr-only" :for="'draw-level-' + line.uid" x-text="@js(__('lf.LF_assessment_question_level')) + ' ' + (index + 1)"></label>
                                            <select :id="'draw-level-' + line.uid" :name="'draw_rules[' + index + '][difficulty]'" x-model="line.difficulty"
                                                    data-ui-kit-select {!! $selectLabels !!} x-init="$nextTick(() => window.LFUiKitSelect?.($el))" @change="refresh()">
                                                <option value="">{{ __('lf.LF_assessment_draw_all') }}</option>
                                                @foreach (\App\Services\Assessment\AssessmentQuestionService::LEVELS as $level)
                                                    <option value="{{ $level }}">{{ __('lf.LF_assessment_question_level_'.$level) }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </td>
                                    <td data-label="{{ __('lf.LF_assessment_question_skill') }}">
                                        <div class="ui-field" :data-ui-error-for="'draw_rules.' + index + '.skill'">
                                            <label class="ui-sr-only" :for="'draw-skill-' + line.uid" x-text="@js(__('lf.LF_assessment_question_skill')) + ' ' + (index + 1)"></label>
                                            <select :id="'draw-skill-' + line.uid" :name="'draw_rules[' + index + '][skill]'" x-model="line.skill"
                                                    data-ui-kit-select {!! $selectLabels !!} x-init="$nextTick(() => window.LFUiKitSelect?.($el))" @change="refresh()">
                                                <option value="">{{ __('lf.LF_assessment_draw_all') }}</option>
                                                @foreach (\App\Services\Assessment\AssessmentQuestionService::SKILLS as $skill)
                                                    <option value="{{ $skill }}">{{ __('lf.LF_assessment_question_skill_'.$skill) }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </td>
                                    <td data-label="{{ __('lf.LF_assessment_draw_count') }}">
                                        <div class="ui-field" :data-ui-error-for="'draw_rules.' + index + '.count'">
                                            <input type="number" min="1" max="{{ $max }}" step="1" inputmode="numeric" required
                                                   :name="'draw_rules[' + index + '][count]'" x-model="line.count" @input="refresh()"
                                                   :aria-label="@js(__('lf.LF_assessment_draw_count')) + ' ' + (index + 1)">
                                        </div>
                                    </td>
                                    <td data-label="{{ __('lf.LF_assessment_draw_points') }}">
                                        <div class="ui-field" :data-ui-error-for="'draw_rules.' + index + '.points'">
                                            <input type="text" inputmode="decimal" required
                                                   :name="'draw_rules[' + index + '][points]'" x-model="line.points"
                                                   :aria-label="@js(__('lf.LF_assessment_draw_points')) + ' ' + (index + 1)">
                                        </div>
                                    </td>
                                    <td class="ui-draw-bank" data-label="{{ __('lf.LF_assessment_draw_bank') }}" :class="short(index) && 'is-short'">
                                        <span x-text="counts[index] === undefined ? '…' : @js(__('lf.LF_assessment_draw_bank_count')).replace(':count', counts[index])"></span>
                                    </td>
                                    <td>
                                        <button type="button" class="ux-row-edit cursor-interaction" @click="remove(index)"
                                                :aria-label="@js(__('lf.LF_assessment_draw_remove')) + ' ' + (index + 1)" data-tooltip="{{ __('lf.LF_assessment_draw_remove') }}">
                                            <x-backend-icon name="trash-2" class="ui-icon" />
                                        </button>
                                    </td>
                                </tr>
                            </template>
                            <tr class="mk-empty-row" x-show="lines.length === 0">
                                <td class="mk-empty" colspan="8"><p class="ui-caption">{{ __('lf.LF_assessment_draw_empty_dialog') }}</p></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="ui-auto-actions">
                    <span class="ui-caption" :class="total() > max && 'ui-field__error'"
                          x-text="@js(__('lf.LF_assessment_draw_per_attempt')).replace(':count', total()).replace(':points', points())"></span>
                    <button type="button" class="ui-button ui-button--outline cursor-interaction" @click="add()" :disabled="lines.length >= maxLines">
                        <x-backend-icon name="plus" class="ui-icon" />
                        {{ __('lf.LF_assessment_draw_add') }}
                    </button>
                </div>
                <p class="ui-caption">{{ __('lf.LF_assessment_draw_unseen_note') }}</p>
                <p class="ui-caption ui-field__error" role="status" x-show="lines.some((line, index) => short(index))" x-cloak>{{ __('lf.LF_assessment_draw_short_note') }}</p>
            </div>
        </div>
    </div>
    <footer class="ui-modal__footer">
        <span class="ui-caption ui-field__error" role="alert" data-ui-dialog-form-feedback></span>
        <button type="button" class="ui-button cursor-interaction" data-ui-dialog-form-cancel>{{ __('lf.LF_common_button_cancel') }}</button>
        <button type="submit" class="ui-button ui-button--primary cursor-interaction" data-ui-dialog-form-submit>
            <x-backend-icon name="check" class="ui-icon" />
            {{ __('lf.LF_common_button_confirm') }}
        </button>
    </footer>
</form>
