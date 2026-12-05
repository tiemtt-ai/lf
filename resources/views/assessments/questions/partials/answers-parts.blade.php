{{--
    Answer parts of the question form for the types answered part by part (ADR-0036 D8): Đúng / Sai statements,
    Điền chỗ trống blanks, Nối cặp pairs and Sắp xếp items. Each block keeps its own rows and reads `type` from the
    form; a hidden block's inputs are disabled so they are not sent.
--}}
<div class="ui-field ui-field--full" :data-ui-error-for="type === 'true_false' ? 'options' : null" x-show="type === 'true_false'" x-cloak
     x-data="{
         rows: @js($trueFalseStatements->values()).map((row, i) => ({ ...row, uid: i })),
         next: 100,
         label(index) { return String.fromCharCode(97 + index); },
     }" x-effect="statementCount = rows.length; if (rows.length !== 4 && scoring === 'thpt_true_false') scoring = null">
    {{-- rà Kiểm tra 2026-12-05: the hint in ⓘ (it also says 4 statements open Lũy tiến), the count on the add button. --}}
    <span class="ui-field__label ui-field__label--tip">
        <span>{{ __('lf.LF_assessment_question_statements') }}</span>
        <x-info-tip :text="__('lf.LF_assessment_question_statements_hint')" />
    </span>
    <div class="ui-question-answers__error" data-ui-error-slot></div>
    <div class="ui-question-answers" role="group" aria-label="{{ __('lf.LF_assessment_question_statements') }}">
        <template x-for="(row, index) in rows" :key="row.uid">
            <div class="ui-question-answers__row ui-question-parts__statement">
                <span class="ui-question-choice__letter" aria-hidden="true" x-text="label(index)"></span>
                <input type="text" :name="'statements[' + index + '][text]'" x-model="row.text" maxlength="2000" data-markup-field data-ui-error-focus
                       :disabled="type !== 'true_false'" :aria-label="@js(__('lf.LF_assessment_question_statement_text', ['label' => ''])) + label(index)"
                       :placeholder="rows.length > 1 ? @js(__('lf.LF_assessment_question_statement_text', ['label' => ''])) + label(index) : @js(__('lf.LF_assessment_question_statement_single_placeholder'))">
                <span class="ui-radio-group__options ui-question-parts__truth" role="radiogroup" :aria-label="@js(__('lf.LF_assessment_question_correct_answer')) + ' ' + label(index)">
                    <label class="ui-check"><input type="radio" :name="'statements[' + index + '][answer]'" value="true" x-model="row.answer" :disabled="type !== 'true_false'"> {{ __('lf.LF_assessment_question_true') }}</label>
                    <label class="ui-check"><input type="radio" :name="'statements[' + index + '][answer]'" value="false" x-model="row.answer" :disabled="type !== 'true_false'"> {{ __('lf.LF_assessment_question_false') }}</label>
                </span>
                <button type="button" class="ux-row-delete cursor-interaction" x-on:click="rows.splice(index, 1)" :disabled="rows.length <= 1"
                        :aria-label="@js(__('lf.LF_assessment_question_statement_remove')) + ' ' + label(index)">
                    <x-backend-icon name="trash" class="ui-icon" />
                </button>
            </div>
        </template>
    </div>
    <div>
        <button type="button" class="ui-button ui-button--outline cursor-interaction" x-on:click="rows.push({ text: '', answer: '', uid: next++ })" :disabled="rows.length >= 6">
            <x-backend-icon name="plus" class="ui-icon" />
            {{ __('lf.LF_assessment_question_statement_add') }}
            <span class="ui-question-parts__count" x-text="rows.length + '/6'"></span>
        </button>
    </div>
</div>

{{-- An answers block's error (rà UI 2026-12-03) shows under its caption ([data-ui-error-slot]) and puts the cursor in
     its first empty box ([data-ui-error-focus]), not in the first control of the block. --}}
{{-- Điền chỗ trống: the blanks are [[n]] in the prompt; "Chèn ô trống" on the toolbar adds one at the caret, and a [[n]]
     typed in the prompt gets its row. Removing a blank here takes its [[n]] out of the prompt and numbers the later ones
     down, so the blanks stay 1, 2, 3… (rà UI 2026-12-03). --}}
<div class="ui-field ui-field--full" :data-ui-error-for="type === 'fill_blank' ? 'options' : null" x-show="type === 'fill_blank'" x-cloak
     x-data="{
         rows: @js($fillBlanks->values()).map((row, i) => ({ ...row, uid: i,
             accepted: (row.accepted || []).filter((text) => text !== '').length ? row.accepted.filter((text) => text !== '') : [''],
             choices: row.choices.map((choice, j) => ({ ...choice, uid: j })) })),
         next: 100,
         inPrompt: [],
         prompt() { return document.getElementById('assessment-question-form-prompt'); },
         {{-- Blanks the prompt uses, read as AssessmentMarkup does: [[n]] outside \( … \), a backslash escapes the next character (\[[n]] is text, \\[[n]] a blank). --}}
         marks() { return /\\\(.*?\\\)|\\[\s\S]|\[\[([1-9][0-9]?)\]\]/gs; },
         read() {
             const text = this.prompt()?.value ?? '';
             this.inPrompt = [...text.matchAll(this.marks())].filter((m) => m[1] !== undefined).map((m) => Number(m[1]));
         },
         blankRow(no) {
             return { no, kind: 'input', accepted: [''], uid: this.next++,
                 {{-- No choice starts marked: a teacher who forgets to tick one is told so on making it Sẵn sàng, instead of the
                      first choice quietly being the answer (rà UI 2026-12-03). --}}
                 choices: [{ text: '', correct: false, uid: 0 }, { text: '', correct: false, uid: 1 }] };
         },
         {{-- Every blank of the prompt has its row: on opening (a draft keeps no rows for an empty blank) and as the prompt changes. --}}
         fill() {
             this.read();
             [...new Set(this.inPrompt)].filter((no) => no <= 20 && ! this.rows.some((row) => row.no === no))
                 .forEach((no) => this.rows.push(this.blankRow(no)));
             this.rows.sort((a, b) => a.no - b.no);
         },
         {{-- At the caret the prompt last had; a prompt not yet clicked into takes the blank at its end. The button under the
              list leaves the view where it is; the toolbar's returns to the prompt. --}}
         touched: false,
         insert(focus = true) {
             const field = this.prompt();
             if (! field) return;
             this.read();
             const no = Math.max(0, ...this.inPrompt, ...this.rows.map((row) => row.no)) + 1;
             if (no > 20) return;
             const start = this.touched ? (field.selectionStart ?? field.value.length) : field.value.length;
             const end = this.touched ? (field.selectionEnd ?? start) : start;
             const mark = '[[' + no + ']]';
             field.value = field.value.slice(0, start) + mark + field.value.slice(end);
             if (focus) field.focus();
             field.setSelectionRange(start + mark.length, start + mark.length);
             this.touched = true;
             field.dispatchEvent(new Event('input', { bubbles: true }));
         },
         {{-- "+" at the end of an answer row: a new empty row right under it, once this one holds something (rà UI 2026-12-03). --}}
         addAfter(list, j, blank, max, from) {
             const value = typeof list[j] === 'string' ? list[j] : list[j]?.text;
             if (! String(value ?? '').trim() || list.length >= max) return;
             list.splice(j + 1, 0, blank);
             this.$nextTick(() => from.closest('.ui-question-answers__row')?.nextElementSibling?.querySelector('input[type=text]')?.focus());
         },
         {{-- Leaving Điền chỗ trống takes the [[n]] out of the prompt, each left as "……" where the gap was, so another type
              never shows a raw [[1]]; coming back while the prompt is as it was then puts them back (rà UI 2026-12-03). --}}
         left: null,
         leave() {
             const field = this.prompt();
             if (! field) return;
             const before = field.value;
             const after = before.replace(this.marks(), (match, n) => n === undefined ? match : '……');
             if (after === before) return;
             field.value = after;
             this.left = { before, after };
             field.dispatchEvent(new Event('input', { bubbles: true }));
         },
         back() {
             const field = this.prompt();
             if (field && this.left && field.value === this.left.after) {
                 field.value = this.left.before;
                 field.dispatchEvent(new Event('input', { bubbles: true }));
             }
             this.left = null;
         },
         remove(index) {
             const no = this.rows[index].no;
             const field = this.prompt();
             this.rows.splice(index, 1);
             this.rows.forEach((row) => { if (row.no > no) row.no -= 1; });
             if (! field) return;
             field.value = field.value.replace(this.marks(), (match, n) => n === undefined || Number(n) < no ? match
                 : (Number(n) === no ? '' : '[[' + (Number(n) - 1) + ']]'));
             field.dispatchEvent(new Event('input', { bubbles: true }));
         },
     }"
     x-init="fill(); prompt()?.addEventListener('input', () => fill()); prompt()?.addEventListener('focus', () => touched = true);
             $watch('type', (now, was) => { if (was === 'fill_blank' && now !== 'fill_blank') leave(); else if (now === 'fill_blank') back(); })" x-on:lf-insert-blank.window="insert()">
    {{-- rà Kiểm tra 2026-12-05: the hints in ⓘ (here, and in each blank for its kind), the count on the add button; the
         red warnings of a blank stay captions. --}}
    <span class="ui-field__label ui-field__label--tip">
        <span>{{ __('lf.LF_assessment_question_blanks') }}</span>
        <x-info-tip :text="__('lf.LF_assessment_question_blanks_hint')" />
    </span>
    <div class="ui-question-answers__error" data-ui-error-slot></div>
    <div class="ui-question-parts__blanks">
        <template x-for="(row, index) in rows" :key="row.uid">
            <div class="ui-question-parts__blank">
                <div class="ui-question-parts__blank-head">
                    <b x-text="@js(__('lf.LF_assessment_question_blank_label', ['no' => ''])) + row.no"></b>
                    <input type="hidden" :name="'blanks[' + index + '][no]'" :value="row.no" :disabled="type !== 'fill_blank'">
                    <span class="ui-radio-group__options" role="radiogroup" :aria-label="@js(__('lf.LF_assessment_question_blank_label', ['no' => ''])) + row.no">
                        <label class="ui-check"><input type="radio" :name="'blanks[' + index + '][kind]'" value="input" x-model="row.kind" :disabled="type !== 'fill_blank'"> {{ __('lf.LF_assessment_question_blank_kind_input') }}</label>
                        <label class="ui-check"><input type="radio" :name="'blanks[' + index + '][kind]'" value="select" x-model="row.kind" :disabled="type !== 'fill_blank'"> {{ __('lf.LF_assessment_question_blank_kind_select') }}</label>
                    </span>
                    <x-info-tip :text="__('lf.LF_assessment_question_blank_accepted_help')" suffix="row.uid"
                                :expr="'row.kind === \'select\' ? '.\Illuminate\Support\Js::from(__('lf.LF_assessment_question_choices_help_single')).' : '.\Illuminate\Support\Js::from(__('lf.LF_assessment_question_blank_accepted_help'))" />
                    <button type="button" class="ux-row-delete cursor-interaction" x-on:click="remove(index)"
                            :aria-label="@js(__('lf.LF_assessment_question_blank_remove', ['no' => '#'])).replace('#', row.no)">
                        <x-backend-icon name="trash" class="ui-icon" />
                    </button>
                </div>
                <p class="ui-caption ui-field__error" x-show="! inPrompt.includes(row.no)" x-text="@js(__('lf.LF_assessment_question_blank_missing', ['no' => '#'])).replace('#', row.no)"></p>
                <p class="ui-caption ui-field__error" x-show="inPrompt.filter((no) => no === row.no).length > 1" x-text="@js(__('lf.LF_assessment_question_blank_repeated', ['no' => '#'])).replace('#', row.no)"></p>
                {{-- Học viên gõ: one accepted answer per line, as Đáp án ngắn. Inside a blank, "+" ends each row and adds the next
                     answer under it once the row holds one (rà UI 2026-12-03), so the box keeps no button of its own below. --}}
                <template x-if="row.kind === 'input'">
                    <div class="ui-question-answers">
                        <template x-for="(text, j) in row.accepted" :key="j">
                            <div class="ui-question-answers__row ui-question-answers__row--text">
                                <input type="text" :name="'blanks[' + index + '][accepted][]'" x-model="row.accepted[j]" maxlength="500" data-ui-error-focus :disabled="type !== 'fill_blank'"
                                       :placeholder="@js(__('lf.LF_assessment_question_accepted_answers'))"
                                       :aria-label="@js(__('lf.LF_assessment_question_accepted_answers')) + ' ' + (j + 1) + ', ' + @js(__('lf.LF_assessment_question_blank_label', ['no' => ''])) + row.no"
                                       x-on:keydown.enter.prevent="addAfter(row.accepted, j, '', 20, $el)">
                                <span class="ui-question-answers__actions">
                                    <button type="button" class="ux-row-add cursor-interaction" data-tooltip="{{ __('lf.LF_assessment_question_accepted_answer_add') }}"
                                            x-on:click="addAfter(row.accepted, j, '', 20, $el)" :disabled="! String(text ?? '').trim() || row.accepted.length >= 20"
                                            :aria-label="@js(__('lf.LF_assessment_question_accepted_answer_add')) + ' ' + (j + 2)">
                                        <x-backend-icon name="plus" class="ui-icon" />
                                    </button>
                                    <button type="button" class="ux-row-delete cursor-interaction" x-on:click="row.accepted.splice(j, 1)" :disabled="row.accepted.length <= 1"
                                            :aria-label="@js(__('lf.LF_assessment_question_choice_remove')) + ' ' + (j + 1)">
                                        <x-backend-icon name="trash" class="ui-icon" />
                                    </button>
                                </span>
                            </div>
                        </template>
                    </div>
                </template>
                {{-- Học viên chọn: the rows of a choice question, numbered 1, 2…, the right one marked on the left; "+" as above. --}}
                <template x-if="row.kind === 'select'">
                    <div class="ui-question-answers">
                        <template x-for="(choice, j) in row.choices" :key="choice.uid">
                            <div class="ui-question-answers__row ui-question-choice ui-question-parts__blank-choice" :class="{ 'is-correct': choice.correct }">
                                <label class="ui-question-choice__mark cursor-interaction">
                                    <input type="radio" class="ui-question-choice__marker" :name="'blank_correct_' + row.uid" :checked="choice.correct" :disabled="type !== 'fill_blank'"
                                           x-on:change="row.choices.forEach((other, k) => other.correct = k === j)"
                                           :aria-label="@js(__('lf.LF_assessment_question_correct')) + ' ' + (j + 1)">
                                    <span class="ui-question-choice__letter" aria-hidden="true" x-text="j + 1"></span>
                                </label>
                                <input type="hidden" :name="'blanks[' + index + '][choices][' + j + '][correct]'" :value="choice.correct ? 1 : 0" :disabled="type !== 'fill_blank'">
                                <input type="text" :name="'blanks[' + index + '][choices][' + j + '][text]'" x-model="choice.text" maxlength="500" data-ui-error-focus :disabled="type !== 'fill_blank'"
                                       :placeholder="@js(__('lf.LF_assessment_question_choice_label')) + ' ' + (j + 1)"
                                       :aria-label="@js(__('lf.LF_assessment_question_choice_label')) + ' ' + (j + 1)"
                                       x-on:keydown.enter.prevent="addAfter(row.choices, j, { text: '', correct: false, uid: next++ }, 10, $el)">
                                <span class="ui-question-answers__actions">
                                    <button type="button" class="ux-row-add cursor-interaction" data-tooltip="{{ __('lf.LF_assessment_question_blank_choice_add') }}"
                                            x-on:click="addAfter(row.choices, j, { text: '', correct: false, uid: next++ }, 10, $el)"
                                            :disabled="! String(choice.text ?? '').trim() || row.choices.length >= 10"
                                            :aria-label="@js(__('lf.LF_assessment_question_blank_choice_add')) + ' ' + (j + 2)">
                                        <x-backend-icon name="plus" class="ui-icon" />
                                    </button>
                                    <button type="button" class="ux-row-delete cursor-interaction" x-on:click="row.choices.splice(j, 1)" :disabled="row.choices.length <= 2"
                                            :aria-label="@js(__('lf.LF_assessment_question_choice_remove')) + ' ' + (j + 1)">
                                        <x-backend-icon name="trash" class="ui-icon" />
                                    </button>
                                </span>
                            </div>
                        </template>
                    </div>
                </template>
            </div>
        </template>
    </div>
    {{-- The same button as on the prompt's toolbar, under the list as "Thêm ý" / "Thêm đáp án" of the other types. --}}
    <div class="ui-question-choice__after">
        <button type="button" class="ui-button ui-button--outline cursor-interaction" x-on:click="insert(false)" :disabled="rows.length >= 20">
            <x-backend-icon name="plus" class="ui-icon" />
            {{ __('lf.LF_assessment_question_blank_insert') }}
            <span class="ui-question-parts__count" x-text="rows.length + '/20'"></span>
        </button>
        {{-- A quiz that shuffles choices shuffles each list too (rà UI 2026-12-03); as for a choice question, this one may keep its order. --}}
        <div class="ui-question-choice__keep" x-show="rows.some((row) => row.kind === 'select')" x-cloak>
            <label class="ui-check" for="assessment-question-form-keep-blank-order">
                <input id="assessment-question-form-keep-blank-order" type="checkbox" name="keep_option_order" value="1"
                       :disabled="type !== 'fill_blank' || ! rows.some((row) => row.kind === 'select')" @checked($question?->keep_option_order)>
                <span>{{ __('lf.LF_assessment_question_keep_blank_order') }}</span>
            </label>
            <x-info-tip :text="__('lf.LF_assessment_question_keep_option_order_help')" />
        </div>
    </div>
</div>

<div class="ui-field ui-field--full" :data-ui-error-for="type === 'matching' ? 'options' : null" x-show="type === 'matching'" x-cloak
     x-data="{
         pairs: @js($matchPairs->values()).map((pair, i) => ({ ...pair, uid: i })),
         extra: @js($matchDistractors->values()).map((text, i) => ({ text, uid: i })),
         next: 100,
     }">
    {{-- rà Kiểm tra 2026-12-05: column heads; distractors are right-hand items under the pairs, one row each with the
         left cell empty; both add buttons on one line with their counts. --}}
    <span class="ui-field__label ui-field__label--tip">
        <span>{{ __('lf.LF_assessment_question_pairs') }}</span>
        <x-info-tip :text="__('lf.LF_assessment_question_pairs_hint')" />
    </span>
    <p class="ui-caption">{{ __('lf.LF_assessment_question_form_only') }}</p>
    <div class="ui-question-answers__error" data-ui-error-slot></div>
    <div class="ui-question-answers" role="group" aria-label="{{ __('lf.LF_assessment_question_pairs') }}">
        <div class="ui-question-answers__row ui-question-parts__pair ui-question-parts__pair-head" aria-hidden="true">
            <span></span>
            <span>{{ trim(__('lf.LF_assessment_question_pair_left', ['no' => ''])) }}</span>
            <span>{{ trim(__('lf.LF_assessment_question_pair_right', ['no' => ''])) }}</span>
            <span class="ui-question-parts__pair-head-spacer"></span>
        </div>
        <template x-for="(pair, index) in pairs" :key="pair.uid">
            <div class="ui-question-answers__row ui-question-parts__pair">
                <span class="ui-question-parts__label" x-text="(index + 1) + '.'"></span>
                <input type="text" :name="'pairs[' + index + '][left]'" x-model="pair.left" maxlength="2000" data-markup-field data-ui-error-focus :disabled="type !== 'matching'"
                       :aria-label="@js(__('lf.LF_assessment_question_pair_left', ['no' => ''])) + (index + 1)" :placeholder="@js(__('lf.LF_assessment_question_pair_left', ['no' => ''])) + (index + 1)">
                <input type="text" :name="'pairs[' + index + '][right]'" x-model="pair.right" maxlength="2000" data-markup-field data-ui-error-focus :disabled="type !== 'matching'"
                       :aria-label="@js(__('lf.LF_assessment_question_pair_right', ['no' => ''])) + (index + 1)" :placeholder="@js(__('lf.LF_assessment_question_pair_right', ['no' => ''])) + (index + 1)">
                <button type="button" class="ux-row-delete cursor-interaction" x-on:click="pairs.splice(index, 1)" :disabled="pairs.length <= 2"
                        :aria-label="@js(__('lf.LF_assessment_question_pair_remove')) + ' ' + (index + 1)">
                    <x-backend-icon name="trash" class="ui-icon" />
                </button>
            </div>
        </template>
        <template x-for="(item, index) in extra" :key="item.uid">
            <div class="ui-question-answers__row ui-question-parts__pair">
                <span></span>
                <span class="ui-question-parts__distractor-tag">{{ __('lf.LF_assessment_question_distractors') }}</span>
                <input type="text" :name="'distractors[' + index + ']'" x-model="item.text" maxlength="2000" data-markup-field :disabled="type !== 'matching'"
                       :aria-label="@js(__('lf.LF_assessment_question_distractors')) + ' ' + (index + 1)" placeholder="{{ __('lf.LF_assessment_question_distractor_placeholder') }}">
                <button type="button" class="ux-row-delete cursor-interaction" x-on:click="extra.splice(index, 1)"
                        :aria-label="@js(__('lf.LF_assessment_question_choice_remove')) + ' ' + (index + 1)">
                    <x-backend-icon name="trash" class="ui-icon" />
                </button>
            </div>
        </template>
    </div>
    <div class="ui-question-parts__actions">
        <button type="button" class="ui-button ui-button--outline cursor-interaction" x-on:click="pairs.push({ left: '', right: '', uid: next++ })" :disabled="pairs.length >= 10">
            <x-backend-icon name="plus" class="ui-icon" />
            {{ __('lf.LF_assessment_question_pair_add') }}
            <span class="ui-question-parts__count" x-text="pairs.length + '/10'"></span>
        </button>
        <button type="button" class="ui-button ui-button--outline cursor-interaction" x-on:click="extra.push({ text: '', uid: next++ })" :disabled="extra.length >= 5">
            <x-backend-icon name="plus" class="ui-icon" />
            {{ __('lf.LF_assessment_question_distractor_add') }}
            <span class="ui-question-parts__count" x-text="extra.length + '/5'"></span>
        </button>
    </div>
</div>

<div class="ui-field ui-field--full" :data-ui-error-for="type === 'ordering' ? 'options' : null" x-show="type === 'ordering'" x-cloak
     x-data="{
         items: @js($orderItems->values()).map((text, i) => ({ text, uid: i })),
         next: 100,
     }">
    {{-- rà Kiểm tra 2026-12-05: the order is the answer, so each row moves up / down; hint in ⓘ, count on the add button. --}}
    <span class="ui-field__label ui-field__label--tip">
        <span>{{ __('lf.LF_assessment_question_order_items') }}</span>
        <x-info-tip :text="__('lf.LF_assessment_question_order_items_hint')" />
    </span>
    <p class="ui-caption">{{ __('lf.LF_assessment_question_form_only') }}</p>
    <div class="ui-question-answers__error" data-ui-error-slot></div>
    <div class="ui-question-answers" role="group" aria-label="{{ __('lf.LF_assessment_question_order_items') }}">
        <template x-for="(item, index) in items" :key="item.uid">
            <div class="ui-question-answers__row ui-question-parts__order">
                <span class="ui-question-parts__label" x-text="(index + 1) + '.'"></span>
                <input type="text" :name="'order_items[' + index + ']'" x-model="item.text" maxlength="2000" data-markup-field data-ui-error-focus :disabled="type !== 'ordering'"
                       :placeholder="@js(__('lf.LF_assessment_question_order_item', ['no' => ''])) + (index + 1)"
                       :aria-label="@js(__('lf.LF_assessment_question_order_item', ['no' => ''])) + (index + 1)">
                <span class="ui-question-parts__moves">
                    <button type="button" class="ui-question-parts__move ui-question-parts__move--up cursor-interaction" x-on:click="items.splice(index - 1, 0, items.splice(index, 1)[0])" :disabled="index === 0"
                            :aria-label="@js(__('lf.LF_assessment_question_order_item_up')) + ' ' + (index + 1)">
                        <x-backend-icon name="chevron-down" class="ui-icon" />
                    </button>
                    <button type="button" class="ui-question-parts__move cursor-interaction" x-on:click="items.splice(index + 1, 0, items.splice(index, 1)[0])" :disabled="index === items.length - 1"
                            :aria-label="@js(__('lf.LF_assessment_question_order_item_down')) + ' ' + (index + 1)">
                        <x-backend-icon name="chevron-down" class="ui-icon" />
                    </button>
                </span>
                <button type="button" class="ux-row-delete cursor-interaction" x-on:click="items.splice(index, 1)" :disabled="items.length <= 2"
                        :aria-label="@js(__('lf.LF_assessment_question_order_item_remove')) + ' ' + (index + 1)">
                    <x-backend-icon name="trash" class="ui-icon" />
                </button>
            </div>
        </template>
    </div>
    <div>
        <button type="button" class="ui-button ui-button--outline cursor-interaction" x-on:click="items.push({ text: '', uid: next++ })" :disabled="items.length >= 10">
            <x-backend-icon name="plus" class="ui-icon" />
            {{ __('lf.LF_assessment_question_order_item_add') }}
            <span class="ui-question-parts__count" x-text="items.length + '/10'"></span>
        </button>
    </div>
</div>
