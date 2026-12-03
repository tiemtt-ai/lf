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
     }">
    <span class="ui-field__label">{{ __('lf.LF_assessment_question_statements') }}</span>
    <p class="ui-caption">{{ __('lf.LF_assessment_question_statements_hint') }}</p>
    <div class="ui-question-answers" role="group" aria-label="{{ __('lf.LF_assessment_question_statements') }}">
        <template x-for="(row, index) in rows" :key="row.uid">
            <div class="ui-question-answers__row ui-question-parts__statement">
                <span class="ui-question-parts__label" x-text="rows.length > 1 ? label(index) + ')' : ''"></span>
                <input type="text" :name="'statements[' + index + '][text]'" x-model="row.text" maxlength="2000" data-markup-field
                       :disabled="type !== 'true_false'" :aria-label="@js(__('lf.LF_assessment_question_statement_text', ['label' => ''])) + label(index)"
                       :placeholder="@js(__('lf.LF_assessment_question_statement_text', ['label' => ''])) + label(index)">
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
        </button>
    </div>
</div>

{{-- Điền chỗ trống: the blanks are [[n]] in the prompt; "Chèn ô trống" on the toolbar adds one at the caret and its row here. --}}
<div class="ui-field ui-field--full" :data-ui-error-for="type === 'fill_blank' ? 'options' : null" x-show="type === 'fill_blank'" x-cloak
     x-data="{
         rows: @js($fillBlanks->values()).map((row, i) => ({ ...row, acceptedText: (row.accepted || []).filter((text) => text !== '').join(' | '), uid: i,
             choices: row.choices.map((choice, j) => ({ ...choice, uid: j })) })),
         next: 100,
         inPrompt: [],
         prompt() { return document.getElementById('assessment-question-form-prompt'); },
         {{-- Blanks the prompt uses, read as AssessmentMarkup does: [[n]] outside \( … \), a backslash escapes the next character (\[[n]] is text, \\[[n]] a blank). --}}
         read() {
             const text = this.prompt()?.value ?? '';
             this.inPrompt = [...text.matchAll(/\\\(.*?\\\)|\\[\s\S]|\[\[([1-9][0-9]?)\]\]/gs)].filter((m) => m[1] !== undefined).map((m) => Number(m[1]));
         },
         accepted(row) { return row.acceptedText.split('|').map((text) => text.trim()).filter((text) => text !== ''); },
         blankRow(no) {
             return { no, kind: 'input', acceptedText: '', uid: this.next++,
                 choices: [{ text: '', correct: true, uid: 0 }, { text: '', correct: false, uid: 1 }] };
         },
         {{-- A draft keeps no rows for an empty blank: opening it gives every blank of the prompt its row again. --}}
         fill() {
             this.read();
             [...new Set(this.inPrompt)].filter((no) => no <= 20 && ! this.rows.some((row) => row.no === no))
                 .forEach((no) => this.rows.push(this.blankRow(no)));
             this.rows.sort((a, b) => a.no - b.no);
         },
         insert() {
             const field = this.prompt();
             if (! field) return;
             this.read();
             const no = Math.max(0, ...this.inPrompt, ...this.rows.map((row) => row.no)) + 1;
             if (no > 20) return;
             const start = field.selectionStart ?? field.value.length;
             const end = field.selectionEnd ?? start;
             const mark = '[[' + no + ']]';
             field.value = field.value.slice(0, start) + mark + field.value.slice(end);
             field.focus();
             field.setSelectionRange(start + mark.length, start + mark.length);
             field.dispatchEvent(new Event('input', { bubbles: true }));
             this.rows.push(this.blankRow(no));
         },
     }"
     x-init="fill(); prompt()?.addEventListener('input', () => read())" x-on:lf-insert-blank.window="insert()">
    <span class="ui-field__label">{{ __('lf.LF_assessment_question_blanks') }}</span>
    <p class="ui-caption">{{ __('lf.LF_assessment_question_blanks_hint') }}</p>
    <p class="ui-caption" x-show="rows.length === 0">{{ __('lf.LF_assessment_question_blank_none') }}</p>
    <div class="ui-question-parts__blanks">
        <template x-for="(row, index) in rows" :key="row.uid">
            <div class="ui-question-parts__blank">
                <div class="ui-question-parts__blank-head">
                    <b x-text="@js(__('lf.LF_assessment_question_blank_label', ['no' => ''])) + row.no"></b>
                    <input type="hidden" :name="'blanks[' + index + '][no]'" :value="row.no" :disabled="type !== 'fill_blank'">
                    <span class="ui-radio-group__options">
                        <label class="ui-check"><input type="radio" :name="'blanks[' + index + '][kind]'" value="input" x-model="row.kind" :disabled="type !== 'fill_blank'"> {{ __('lf.LF_assessment_question_blank_kind_input') }}</label>
                        <label class="ui-check"><input type="radio" :name="'blanks[' + index + '][kind]'" value="select" x-model="row.kind" :disabled="type !== 'fill_blank'"> {{ __('lf.LF_assessment_question_blank_kind_select') }}</label>
                    </span>
                    <button type="button" class="ux-row-delete cursor-interaction" x-on:click="rows.splice(index, 1)"
                            :aria-label="@js(__('lf.LF_assessment_question_choice_remove')) + ' ' + row.no">
                        <x-backend-icon name="trash" class="ui-icon" />
                    </button>
                </div>
                <p class="ui-caption ui-field__error" x-show="! inPrompt.includes(row.no)" x-text="@js(__('lf.LF_assessment_question_blank_missing', ['no' => '#'])).replace('#', row.no)"></p>
                <p class="ui-caption ui-field__error" x-show="inPrompt.filter((no) => no === row.no).length > 1" x-text="@js(__('lf.LF_assessment_question_blank_repeated', ['no' => '#'])).replace('#', row.no)"></p>
                <template x-if="row.kind === 'input'">
                    <div>
                        <input type="text" x-model="row.acceptedText" maxlength="2000" :aria-label="@js(__('lf.LF_assessment_question_blank_accepted')) + ' ' + row.no"
                               :placeholder="@js(__('lf.LF_assessment_question_blank_accepted'))">
                        <template x-for="(text, j) in accepted(row)" :key="j">
                            <input type="hidden" :name="'blanks[' + index + '][accepted][]'" :value="text" :disabled="type !== 'fill_blank'">
                        </template>
                    </div>
                </template>
                <template x-if="row.kind === 'select'">
                    <div class="ui-question-answers">
                        <template x-for="(choice, j) in row.choices" :key="choice.uid">
                            <div class="ui-question-answers__row">
                                <label class="ui-check ui-question-answers__correct">
                                    <input type="radio" :name="'blank_correct_' + row.uid" :checked="choice.correct" :disabled="type !== 'fill_blank'"
                                           x-on:change="row.choices.forEach((other, k) => other.correct = k === j)"
                                           :aria-label="@js(__('lf.LF_assessment_question_correct')) + ' ' + (j + 1)">
                                    <span x-text="j + 1"></span>
                                </label>
                                <input type="hidden" :name="'blanks[' + index + '][choices][' + j + '][correct]'" :value="choice.correct ? 1 : 0" :disabled="type !== 'fill_blank'">
                                <input type="text" :name="'blanks[' + index + '][choices][' + j + '][text]'" x-model="choice.text" maxlength="500" :disabled="type !== 'fill_blank'"
                                       :aria-label="@js(__('lf.LF_assessment_question_choice_placeholder')) + ' ' + (j + 1)">
                                <button type="button" class="ux-row-delete cursor-interaction" x-on:click="row.choices.splice(j, 1)" :disabled="row.choices.length <= 2"
                                        :aria-label="@js(__('lf.LF_assessment_question_choice_remove')) + ' ' + (j + 1)">
                                    <x-backend-icon name="trash" class="ui-icon" />
                                </button>
                            </div>
                        </template>
                        <div>
                            <button type="button" class="ui-button ui-button--outline cursor-interaction" :disabled="row.choices.length >= 10"
                                    x-on:click="row.choices.push({ text: '', correct: false, uid: next++ })">
                                <x-backend-icon name="plus" class="ui-icon" />
                                {{ __('lf.LF_assessment_question_blank_choice_add') }}
                            </button>
                        </div>
                    </div>
                </template>
            </div>
        </template>
    </div>
</div>

<div class="ui-field ui-field--full" :data-ui-error-for="type === 'matching' ? 'options' : null" x-show="type === 'matching'" x-cloak
     x-data="{
         pairs: @js($matchPairs->values()).map((pair, i) => ({ ...pair, uid: i })),
         extra: @js($matchDistractors->values()).map((text, i) => ({ text, uid: i })),
         next: 100,
     }">
    <span class="ui-field__label">{{ __('lf.LF_assessment_question_pairs') }}</span>
    <p class="ui-caption">{{ __('lf.LF_assessment_question_pairs_hint') }} {{ __('lf.LF_assessment_question_form_only') }}</p>
    <div class="ui-question-answers" role="group" aria-label="{{ __('lf.LF_assessment_question_pairs') }}">
        <template x-for="(pair, index) in pairs" :key="pair.uid">
            <div class="ui-question-answers__row ui-question-parts__pair">
                <span class="ui-question-parts__label" x-text="(index + 1) + '.'"></span>
                <input type="text" :name="'pairs[' + index + '][left]'" x-model="pair.left" maxlength="2000" data-markup-field :disabled="type !== 'matching'"
                       :aria-label="@js(__('lf.LF_assessment_question_pair_left', ['no' => ''])) + (index + 1)" :placeholder="@js(__('lf.LF_assessment_question_pair_left', ['no' => ''])) + (index + 1)">
                <input type="text" :name="'pairs[' + index + '][right]'" x-model="pair.right" maxlength="2000" data-markup-field :disabled="type !== 'matching'"
                       :aria-label="@js(__('lf.LF_assessment_question_pair_right', ['no' => ''])) + (index + 1)" :placeholder="@js(__('lf.LF_assessment_question_pair_right', ['no' => ''])) + (index + 1)">
                <button type="button" class="ux-row-delete cursor-interaction" x-on:click="pairs.splice(index, 1)" :disabled="pairs.length <= 2"
                        :aria-label="@js(__('lf.LF_assessment_question_pair_remove')) + ' ' + (index + 1)">
                    <x-backend-icon name="trash" class="ui-icon" />
                </button>
            </div>
        </template>
    </div>
    <div>
        <button type="button" class="ui-button ui-button--outline cursor-interaction" x-on:click="pairs.push({ left: '', right: '', uid: next++ })" :disabled="pairs.length >= 10">
            <x-backend-icon name="plus" class="ui-icon" />
            {{ __('lf.LF_assessment_question_pair_add') }}
        </button>
    </div>
    <span class="ui-field__label">{{ __('lf.LF_assessment_question_distractors') }}</span>
    <div class="ui-question-answers">
        <template x-for="(item, index) in extra" :key="item.uid">
            <div class="ui-question-answers__row ui-question-answers__row--text">
                <input type="text" :name="'distractors[' + index + ']'" x-model="item.text" maxlength="2000" data-markup-field :disabled="type !== 'matching'"
                       :aria-label="@js(__('lf.LF_assessment_question_distractors')) + ' ' + (index + 1)">
                <button type="button" class="ux-row-delete cursor-interaction" x-on:click="extra.splice(index, 1)"
                        :aria-label="@js(__('lf.LF_assessment_question_choice_remove')) + ' ' + (index + 1)">
                    <x-backend-icon name="trash" class="ui-icon" />
                </button>
            </div>
        </template>
    </div>
    <div>
        <button type="button" class="ui-button ui-button--outline cursor-interaction" x-on:click="extra.push({ text: '', uid: next++ })" :disabled="extra.length >= 5">
            <x-backend-icon name="plus" class="ui-icon" />
            {{ __('lf.LF_assessment_question_distractor_add') }}
        </button>
    </div>
</div>

<div class="ui-field ui-field--full" :data-ui-error-for="type === 'ordering' ? 'options' : null" x-show="type === 'ordering'" x-cloak
     x-data="{
         items: @js($orderItems->values()).map((text, i) => ({ text, uid: i })),
         next: 100,
     }">
    <span class="ui-field__label">{{ __('lf.LF_assessment_question_order_items') }}</span>
    <p class="ui-caption">{{ __('lf.LF_assessment_question_order_items_hint') }} {{ __('lf.LF_assessment_question_form_only') }}</p>
    <div class="ui-question-answers" role="group" aria-label="{{ __('lf.LF_assessment_question_order_items') }}">
        <template x-for="(item, index) in items" :key="item.uid">
            <div class="ui-question-answers__row">
                <span class="ui-question-parts__label" x-text="(index + 1) + '.'"></span>
                <input type="text" :name="'order_items[' + index + ']'" x-model="item.text" maxlength="2000" data-markup-field :disabled="type !== 'ordering'"
                       :aria-label="@js(__('lf.LF_assessment_question_order_item', ['no' => ''])) + (index + 1)">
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
        </button>
    </div>
</div>
