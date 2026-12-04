// Văn bản có đánh dấu of the Kiểm tra module (ADR-0036 D7, Amendment 1.6).
// - Draws every formula the server left as <span class="lf-math" data-tex="…"> (KaTeX with mhchem, no outside service).
// - The editor toolbar ([data-markup-editor]) wraps the selection of the field focused last ([data-markup-field]) and
//   previews it through the server renderer, so the preview is exactly what the page will show.
// - Its tools open popups: Công thức the visual formula editor (MathLive, loaded on first use)
//   (H₂O on its palette writes chemistry as LaTeX), Bảng a table grid and Ảnh an image line. Each edits what is at the
//   caret when there is one.
//   A popup is a nested <dialog> beside the form (not in it), so nothing in it is sent and Enter does not submit.
import katex from 'katex';
import 'katex/contrib/mhchem';
import 'katex/dist/katex.min.css';

export const drawMath = (root = document) => {
    root.querySelectorAll?.('.lf-math[data-tex]:not([data-math-drawn])').forEach((element) => {
        try {
            katex.render(element.dataset.tex, element, { throwOnError: false, displayMode: false, output: 'htmlAndMathml' });
            element.dataset.mathDrawn = '1';
        } catch {
            // The text \( … \) stays readable when a formula cannot be drawn.
        }
    });
};

const lastField = new WeakMap();
const timers = new WeakMap();

const editorOf = (form) => form?.querySelector('[data-markup-editor]');
const fieldOf = (form) => {
    const field = lastField.get(form);
    return field && form.contains(field) && !field.disabled ? field : form.querySelector('[data-markup-field]:not(:disabled)');
};

const csrf = (form) => form.querySelector('input[name="_token"]')?.value
    ?? document.querySelector('meta[name="csrf-token"]')?.content ?? '';

const renderPreview = async (form) => {
    const editor = editorOf(form);
    const box = editor?.querySelector('[data-markup-preview]');
    if (!box || box.hidden) {
        return;
    }
    // In the question form the prompt and its answers preview together, the whole question (rà UI 2026-12-03); another
    // field (Lời thoại, Đáp án mẫu, Giải thích) previews alone.
    const last = fieldOf(form);
    const whole = isQuestionField(form, last);
    const field = whole ? form.querySelector('[name="prompt"]') : last;
    const text = field?.value ?? '';
    const parts = whole ? partsOf(form) : [];
    if (text.trim() === '' && parts.every((part) => !part.text.trim() && !(part.answer ?? '').trim())) {
        box.textContent = editor.dataset.markupEmpty;
        return;
    }
    try {
        const response = await fetch(editor.dataset.markupPreviewUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(form), 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify({ text, blanks: field?.hasAttribute('data-markup-blanks') ? blanksOf(form) : undefined,
                parts: parts.length ? parts.map(({ image, ...part }) => part) : undefined }),
        });
        if (!response.ok) {
            throw new Error(String(response.status));
        }
        box.innerHTML = (await response.json()).html;
        drawFigures(form, box);
        drawChoiceImages(box, parts);
        drawMath(box);
    } catch {
        box.textContent = editor.dataset.markupError;
    }
};

// The images the text places, as the form's image slots hold them (rà Câu hỏi 2026-12-04): a file just picked or taken
// from the Library shows before the question is saved. A slot with no picture yet (empty, being processed) keeps the
// numbered box the server drew.
const drawFigures = (form, box) => {
    const slots = imageSlotsOf(form);
    box.querySelectorAll('.lf-figure--placeholder[data-figure]').forEach((holder) => {
        const src = slots.find((slot) => slot.n === Number(holder.dataset.figure))?.src;
        if (!src) return;
        holder.replaceWith(el('figure', { class: holder.className.replace('lf-figure--placeholder', '').trim() },
            el('img', { src, alt: holder.textContent.trim() })));
    });
};

// A choice's image as its row shows it (a file just picked, one from the Library, the saved one); none while it is
// being processed.
const imageOf = (input) => {
    const box = input.closest('.ui-question-answers__row')?.querySelector('.ui-question-choice__image');
    const image = box && box.style.display !== 'none' ? box.querySelector('img') : null;
    return image?.getAttribute('src') || null;
};

// Each choice under the prompt with its image beside its text, as the learner sees it (rà Câu hỏi 2026-12-04); a
// choice that is only an image is not "(trống)". The rows of the preview follow the parts in order.
const drawChoiceImages = (box, parts) => {
    const rows = box.querySelectorAll('.ui-markup-preview-parts > li');
    parts.forEach((part, i) => {
        const text = part.image ? rows[i]?.querySelector('.ui-markup-preview-parts__text') : null;
        if (!text) return;
        // The text keeps its own flow in one box; the image sits beside it.
        const words = part.text.trim() ? el('span', { class: 'ui-markup-preview-parts__words' }, ...text.childNodes) : null;
        text.replaceChildren(...[words, el('img', { class: 'ui-markup-preview-parts__image', src: part.image, alt: part.label })].filter(Boolean));
    });
};

// An image slot or a choice took another picture (Tải lên, Thư viện) or lost it: the preview draws it.
document.addEventListener('change', (event) => {
    const form = event.target.closest?.('form');
    if (form && event.target.matches?.('input[type="file"][name^="prompt_image"], input[type="file"][name^="option_image_files"]') && editorOf(form)) {
        schedulePreview(form);
    }
});
document.addEventListener('click', (event) => {
    const form = event.target.closest?.('.ui-question-choice__image-remove')?.closest('form');
    if (form && editorOf(form)) {
        schedulePreview(form);
    }
});
window.addEventListener('library-media', (event) => {
    const target = event.detail?.target;
    const form = target?.closest?.('form');
    if (form && (target.matches?.('[data-markup-image-store] [data-ui-media-slot]') || target.closest?.('.ui-question-answers__row')) && editorOf(form)) {
        schedulePreview(form);
    }
});

// Điền chỗ trống: the blank rows of the form, sent while the prompt is marked [data-markup-blanks] (the type is
// chosen), so the prompt's preview draws each [[n]] as the student sees it: a field to type in or a list of its choices.
const blanksOf = (form) => {
    const numbers = [...form.querySelectorAll('input[name^="blanks["][name$="[no]"]:not(:disabled)')];
    return numbers.map((input) => {
        const prefix = input.name.slice(0, -'[no]'.length);
        return {
            no: Number(input.value),
            kind: form.querySelector(`input[name="${prefix}[kind]"]:checked`)?.value ?? 'input',
            choices: [...form.querySelectorAll(`input[name^="${prefix}[choices]"][name$="[text]"]`)].map((choice) => choice.value),
        };
    });
};

// The answers of the type chosen, as the learner reads them under the prompt; a hidden type's fields are disabled.
const PART_FIELDS = 'textarea[name^="options["][name$="[text]"], input[name^="statements["][name$="[text]"], '
    + 'input[name^="pairs["], input[name^="distractors["], input[name^="order_items["]';
const isQuestionField = (form, field) => Boolean(form.querySelector('[name="question_type"]') && field
    && (field.name === 'prompt' || field.matches(PART_FIELDS)));
const partsOf = (form) => {
    const enabled = (selector) => [...form.querySelectorAll(selector)].filter((input) => !input.disabled);
    const letterOf = (input) => input.closest('.ui-question-answers__row')?.querySelector('.ui-question-choice__letter')?.textContent.trim() ?? '';
    return [
        ...enabled('textarea[name^="options["][name$="[text]"]').map((input) => ({ kind: 'item', label: letterOf(input), text: input.value,
            image: imageOf(input) })),
        ...enabled('input[name^="statements["][name$="[text]"]').map((input) => ({ kind: 'item', label: letterOf(input), text: input.value })),
        ...enabled('input[name^="pairs["][name$="[left]"]').map((input, i) => ({ kind: 'pair', label: `${i + 1}.`, text: input.value,
            answer: form.querySelector(`input[name="${input.name.replace('[left]', '[right]')}"]`)?.value ?? '' })),
        ...enabled('input[name^="distractors["]').filter((input) => input.value.trim()).map((input) => ({ kind: 'extra', text: input.value })),
        ...enabled('input[name^="order_items["]').map((input, i) => ({ kind: 'item', label: `${i + 1}.`, text: input.value })),
    ];
};

const schedulePreview = (form) => {
    window.clearTimeout(timers.get(form));
    timers.set(form, window.setTimeout(() => renderPreview(form), 250));
};

// The range a popup just put in and left selected (replaceRange): the next tool treats the caret as after it, so
// nothing a tool does replaces it by accident.
const autoSelection = new WeakMap();
const caretOf = (field) => {
    const start = field.selectionStart ?? field.value.length;
    const end = field.selectionEnd ?? start;
    const auto = autoSelection.get(field);
    return auto && auto[0] === start && auto[1] === end ? { start: end, end } : { start, end };
};

const wrap = (field, before, after, sample) => {
    const { start, end } = caretOf(field);
    const inner = field.value.slice(start, end) || sample;
    field.value = field.value.slice(0, start) + before + inner + after + field.value.slice(end);
    field.focus();
    field.setSelectionRange(start + before.length, start + before.length + inner.length);
    // Alpine (x-model of the choices) and the preview listen to input.
    field.dispatchEvent(new Event('input', { bubbles: true }));
};

document.addEventListener('focusin', (event) => {
    const field = event.target.closest?.('[data-markup-field]');
    const form = field?.closest('form');
    if (form && editorOf(form)) {
        lastField.set(form, field);
        rememberBlockField(form, field);
        schedulePreview(form);
    }
});

document.addEventListener('input', (event) => {
    const field = event.target.closest?.('[data-markup-field]');
    const form = field?.closest('form');
    if (form && editorOf(form) && fieldOf(form) === field) {
        schedulePreview(form);
    }
});

// A blank drawn in the preview is for trying only: Enter in it does not send the question form.
document.addEventListener('keydown', (event) => {
    if (event.key === 'Enter' && event.target.matches?.('[data-markup-preview] .ui-markup-blank')) {
        event.preventDefault();
    }
});

// A blank's kind or choices changed: the prompt's preview follows.
['input', 'change'].forEach((type) => document.addEventListener(type, (event) => {
    const form = event.target.closest?.('form');
    if (form && event.target.name?.startsWith('blanks[') && fieldOf(form)?.hasAttribute('data-markup-blanks')) {
        schedulePreview(form);
    }
}));

// ---- Popup tools ----

const labelsOf = (editor) => {
    try {
        return JSON.parse(editor?.dataset.markupLabels || '{}');
    } catch {
        return {};
    }
};
const fill = (text, values) => Object.entries(values).reduce((out, [key, value]) => out.replaceAll(`:${key}`, String(value)), text ?? '');
const blocksOf = (field) => (field?.dataset.markupBlocks ?? '').split(/\s+/).filter(Boolean);

// Bảng and Ảnh are always there (rà UI 2026-12-03): they act on the field focused last when it takes their block, else on
// the field that last took one (its caret kept), else on the form's first such field: the prompt or the passage content.
const lastBlockField = new WeakMap();
const blockFieldFor = (form, tool) => {
    const takes = (field) => field && form.contains(field) && !field.disabled && blocksOf(field).includes(tool);
    const last = fieldOf(form);
    if (takes(last)) return last;
    const remembered = lastBlockField.get(form)?.[tool];
    if (takes(remembered)) return remembered;
    return [...form.querySelectorAll(`[data-markup-field][data-markup-blocks~="${tool}"]`)].find((field) => !field.disabled) ?? null;
};
const rememberBlockField = (form, field) => {
    const seen = lastBlockField.get(form) ?? {};
    blocksOf(field).forEach((tool) => { seen[tool] = field; });
    lastBlockField.set(form, seen);
};

const el = (tag, attributes = {}, ...children) => {
    const node = document.createElement(tag);
    Object.entries(attributes).forEach(([key, value]) => {
        if (key === 'class') node.className = value;
        else if (key === 'text') node.textContent = value;
        else if (value !== false && value !== null && value !== undefined) node.setAttribute(key, value === true ? '' : value);
    });
    node.append(...children.filter(Boolean));
    return node;
};

// What a popup put in is left selected (rà UI 2026-12-03), so the author sees where it went; the next key that would
// type over or delete it only moves the caret to its end instead.
const replaceRange = (field, from, to, text) => {
    field.value = field.value.slice(0, from) + text + field.value.slice(to);
    field.focus();
    const begin = from + (text.match(/^\n*/)?.[0].length ?? 0);
    const finish = from + text.length - (text.match(/\n*$/)?.[0].length ?? 0);
    field.setSelectionRange(begin, finish);
    autoSelection.set(field, [begin, finish]);
    field.dispatchEvent(new Event('input', { bubbles: true }));
    const guard = (event) => {
        field.removeEventListener('keydown', guard);
        field.removeEventListener('blur', drop);
        if (field.selectionStart !== begin || field.selectionEnd !== finish || event.metaKey || event.ctrlKey || event.altKey) return;
        const types = event.key.length === 1 || ['Enter', 'Backspace', 'Delete', 'Tab'].includes(event.key);
        if (!types) return;
        field.setSelectionRange(finish, finish);
        if (event.key === 'Backspace' || event.key === 'Delete') event.preventDefault();
    };
    const drop = () => {
        field.removeEventListener('keydown', guard);
        field.removeEventListener('blur', drop);
    };
    field.addEventListener('keydown', guard);
    field.addEventListener('blur', drop);
};

// A table or an image keeps a line of its own.
const asBlock = (value, from, to, text) => (from > 0 && value[from - 1] !== '\n' ? '\n' : '') + text
    + (to < value.length && value[to] !== '\n' ? '\n' : '');

// The field a popup writes into, by its label: its own name, its <label>, its aria-label, its placeholder.
const fieldName = (field, labels) => {
    if (field.dataset.markupName) return field.dataset.markupName;
    const label = field.id ? field.closest('form')?.querySelector(`label[for="${field.id}"]`) : null;
    if (label) {
        const copy = label.cloneNode(true);
        copy.querySelectorAll('.ui-field__required, button').forEach((node) => node.remove());
        const text = copy.textContent.replace(/\s+/g, ' ').trim();
        if (text) return text;
    }
    return field.getAttribute('aria-label') || field.getAttribute('placeholder') || labels.where_field;
};
// Where the popup will write (rà UI 2026-12-03): into which field, and after which words (or at its start / end), so a
// wrong caret is seen before inserting. Editing what is at the caret says so.
const whereLine = (field, labels, editing) => {
    const name = el('strong', { text: fieldName(field, labels) });
    const { start } = caretOf(field);
    const before = field.value.slice(0, start);
    let text;
    if (editing) text = labels.where_edit;
    else if (before.trim() === '') text = labels.where_start;
    else if (field.value.slice(start).trim() === '') text = labels.where_end;
    else {
        const words = before.replace(/\s+/g, ' ').trim();
        text = labels.where_after.replace(':text', words.length > 48 ? `…${words.slice(-48)}` : words);
    }
    const [head, tail] = text.split(':field');
    return el('p', { class: 'ui-markup-popup__where' }, document.createTextNode(head ?? ''), name, document.createTextNode(tail ?? ''));
};

let popupSeq = 0;
const openPopup = (form, field, title, labels, submitLabel, editing = false) => {
    const id = `lf-markup-popup-${++popupSeq}`;
    const error = el('span', { class: 'ui-caption ui-field__error', role: 'alert' });
    const body = el('div', { class: 'ui-modal__body ui-markup-popup__body' }, whereLine(field, labels, editing));
    const submit = el('button', { type: 'button', class: 'ui-button ui-button--primary cursor-interaction', text: submitLabel });
    const cancel = el('button', { type: 'button', class: 'ui-button cursor-interaction', text: labels.cancel });
    const close = el('button', { type: 'button', class: 'ui-modal__close cursor-interaction', 'aria-label': labels.close, text: '×' });
    const dialog = el('dialog', { class: 'ui-modal ui-markup-popup', 'aria-labelledby': id },
        el('div', { class: 'ui-modal__form' },
            el('header', { class: 'ui-modal__header' }, el('h3', { id, text: title }), close),
            body,
            el('footer', { class: 'ui-modal__footer' }, error, cancel, submit)));
    [cancel, close].forEach((button) => button.addEventListener('click', () => dialog.close()));
    dialog.addEventListener('close', () => {
        dialog.remove();
        if (field.isConnected) field.focus();
    });
    // Enter in a one-line box (and in the formula field) inserts, as the primary button does, unless the popup took it
    // first (a table cell moves to the cell below). Esc closes the popup even from the formula field, which keeps Esc.
    const enterInserts = (event) => !(event.key !== 'Enter' || event.shiftKey || event.defaultPrevented || event.isComposing);
    dialog.addEventListener('keydown', (event) => {
        if (event.target?.tagName !== 'MATH-FIELD') return;
        if (event.key === 'Escape' || enterInserts(event)) {
            event.preventDefault();
            event.stopPropagation();
            if (event.key === 'Escape') dialog.close();
            else submit.click();
        }
    }, true);
    dialog.addEventListener('keydown', (event) => {
        if (enterInserts(event) && event.target instanceof HTMLInputElement && event.target.type !== 'checkbox' && event.target.type !== 'radio') {
            event.preventDefault();
            submit.click();
        }
    });
    body.addEventListener('input', () => { error.textContent = ''; });
    (form.closest('dialog') ?? form.closest('.lf-admin-ui') ?? document.body).append(dialog);
    dialog.showModal();
    return { dialog, body, error, submit };
};

// ---- Công thức ----

const FORMULA = /\\\((.+?)\\\)|\\[*_^\\{}[|]/gs;
// The formula the caret (or the whole selection) is in.
const formulaAt = (value, start, end) => {
    for (const match of value.matchAll(FORMULA)) {
        const from = match.index;
        const to = from + match[0].length;
        if (from > end) break;
        if (match[1] !== undefined && ((start > from && end < to) || (start === from && end === to))) {
            return { from, to, tex: match[1].trim() };
        }
    }
    return null;
};
const latexOnly = (tex) => /\\(ce|pu)\b/.test(tex);

const PALETTE = [
    ['frac', '\\frac{#0}{#?}', 'a⁄b'], ['sqrt', '\\sqrt{#0}', '√'], ['root', '\\sqrt[#?]{#0}', 'ⁿ√'],
    ['power', '#@^{#?}', 'xⁿ'], ['sub', '#@_{#?}', 'xₙ'], ['pi', '\\pi', 'π'], ['pm', '\\pm', '±'],
    ['times', '\\times', '×'], ['div', '\\div', '÷'], ['le', '\\le', '≤'], ['ge', '\\ge', '≥'], ['ne', '\\ne', '≠'],
    ['approx', '\\approx', '≈'], ['infty', '\\infty', '∞'], ['degree', '^{\\circ}', '°'],
    ['vector', '\\overrightarrow{#0}', '→'], ['cases', '\\begin{cases}#?\\\\#?\\end{cases}', '{'],
    ['sum', '\\sum_{#?}^{#?}', 'Σ'], ['integral', '\\int_{#?}^{#?}', '∫'], ['log', '\\log_{#?}', 'log'],
];

let mathLive = null;
const loadMathLive = () => {
    mathLive ??= (async () => {
        // KaTeX's stylesheet (imported above) already brings the fonts MathLive draws with.
        document.documentElement.style.setProperty('--ML__static-fonts', '1');
        const module = await import('mathlive');
        module.MathfieldElement.fontsDirectory = null;
        module.MathfieldElement.soundsDirectory = null;
        return module;
    })().catch((error) => {
        mathLive = null;
        throw error;
    });
    return mathLive;
};

// Công thức: one popup to write a formula and insert it. It opens on the visual editor; a formula only LaTeX can hold (a
// chemistry one, from H₂O on the palette or already in the text, or one the visual editor cannot read) is written as
// LaTeX in the same place, with a preview. Emptying that box goes back to the visual editor.
const openFormula = async (form, field) => {
    const labels = labelsOf(editorOf(form));
    const value = field.value;
    const { start, end } = caretOf(field);
    const found = formulaAt(value, start, end);
    const tex = found?.tex ?? value.slice(start, end).trim();

    const { dialog, body, error, submit } = openPopup(form, field, labels.formula_title, labels, found ? labels.update : labels.insert, Boolean(found));
    dialog.classList.add('ui-markup-popup--formula');
    const palette = el('div', { class: 'ui-markup-toolbar__buttons ui-markup-popup__palette', role: 'toolbar', 'aria-label': labels.formula_title });
    const status = el('p', { class: 'ui-caption', text: labels.formula_loading });
    const visual = el('div', { class: 'ui-markup-popup__visual' }, status);
    const source = el('textarea', { class: 'ui-markup-popup__source', rows: '3', spellcheck: 'false', autocapitalize: 'off', 'aria-label': labels.formula_title });
    const preview = el('div', { class: 'ui-markup-popup__preview', 'aria-live': 'polite' });
    const latex = el('div', { class: 'ui-markup-popup__latex', hidden: true }, source, preview);
    // The help under the field speaks of the way the formula is being written.
    const help = el('p', { class: 'ui-caption', text: labels.formula_help });
    body.append(palette, visual, latex, help);

    let mathfield = null;
    let mode = 'visual';
    const drawPreview = () => {
        const text = source.value.trim();
        preview.classList.remove('is-invalid');
        if (text === '') {
            preview.textContent = '';
            return;
        }
        try {
            katex.render(text, preview, { throwOnError: true, displayMode: false });
        } catch (exception) {
            preview.textContent = String(exception.message ?? exception).replace(/^KaTeX parse error: /, '');
            preview.classList.add('is-invalid');
        }
    };
    const show = (next) => {
        mode = next;
        visual.hidden = next !== 'visual';
        latex.hidden = next !== 'latex';
        help.textContent = next === 'visual' ? labels.formula_help : labels.formula_help_latex;
        (next === 'visual' ? mathfield : source)?.focus();
    };
    // The visual editor takes only what it can read.
    const readable = (text) => {
        if (!mathfield || latexOnly(text)) return false;
        mathfield.value = text;
        return !(mathfield.errors?.length);
    };
    const toLatex = (text) => {
        source.value = text;
        drawPreview();
        show('latex');
    };
    source.addEventListener('input', () => {
        drawPreview();
        if (source.value.trim() === '' && mathfield) {
            mathfield.value = '';
            show('visual');
        }
    });
    // H₂O on the palette writes a chemistry formula, which only LaTeX holds: what is there is kept and \ce{H2O} is
    // added, its sample selected to be typed over.
    const insertChem = () => {
        const before = mode === 'visual' && mathfield ? mathfield.getValue('latex-without-placeholders').trim() : null;
        if (before !== null) toLatex(before);
        const from = before !== null ? source.value.length : source.selectionStart;
        const to = before !== null ? from : source.selectionEnd;
        const glue = from > 0 && !/\s$/.test(source.value.slice(0, from)) ? ' ' : '';
        source.setRangeText(`${glue}\\ce{H2O}`, from, to, 'end');
        const sample = from + glue.length + 4;
        source.focus();
        source.setSelectionRange(sample, sample + 3);
        drawPreview();
    };
    [...PALETTE, ['chem', null, 'H₂O']].forEach(([key, insert, face]) => {
        const button = el('button', { type: 'button', class: 'ui-markup-toolbar__button cursor-interaction', 'data-tooltip': labels.palette?.[key] ?? key,
            'data-tooltip-placement': 'bottom', 'data-tooltip-align': 'start',
            'aria-label': labels.palette?.[key] ?? key, text: face });
        button.addEventListener('mousedown', (event) => event.preventDefault());
        button.addEventListener('click', () => {
            if (key === 'chem') {
                insertChem();
                return;
            }
            if (mode === 'visual' && mathfield) {
                mathfield.insert(insert, { selectionMode: 'placeholder', focus: true });
                return;
            }
            const from = source.selectionStart;
            const to = source.selectionEnd;
            const inner = source.value.slice(from, to);
            const text = insert.replace('#0', inner).replace('#@', inner).replaceAll('#?', '');
            source.setRangeText(text, from, to, 'end');
            source.focus();
            drawPreview();
        });
        palette.append(button);
    });

    try {
        await loadMathLive();
        // Its options can be set only once it is on the page.
        mathfield = el('math-field', { class: 'ui-markup-popup__field', 'aria-label': labels.formula_title });
        status.replaceWith(mathfield);
        mathfield.smartFence = false;
        mathfield.popoverPolicy = 'off';
        mathfield.menuItems = [];
        // MathLive's own keyboard opens below the popup, where the dialog cuts it off; the palette does its work.
        mathfield.mathVirtualKeyboardPolicy = 'manual';
    } catch {
        status.textContent = labels.formula_load_error;
    }
    if (!dialog.open) return;

    if (readable(tex)) show('visual');
    else if (tex || !mathfield) toLatex(tex);
    else show('visual');

    submit.addEventListener('click', () => {
        const text = (mode === 'visual' && mathfield ? mathfield.getValue('latex-without-placeholders') : source.value).trim();
        if (text === '') {
            error.textContent = labels.formula_empty;
            return;
        }
        try {
            if (text.includes('\\)')) throw new Error('\\)');
            katex.renderToString(text, { throwOnError: true });
        } catch (exception) {
            error.textContent = `${labels.formula_invalid} ${String(exception.message ?? exception).replace(/^KaTeX parse error: /, '')}`;
            return;
        }
        const range = found ? [found.from, found.to] : [start, end];
        dialog.close();
        replaceRange(field, range[0], range[1], `\\( ${text} \\)`);
    });
};

// ---- Bảng ----

const TABLE_LINE = /^\s*\|.*\|\s*$/;
const TABLE_MAX_COLUMNS = 10;
const TABLE_MAX_ROWS = 30;

const lineStarts = (lines) => lines.reduce((starts, line, i) => [...starts, i === 0 ? 0 : starts[i - 1] + lines[i - 1].length + 1], []);

// The table block the caret is in: its consecutive `| … |` lines.
const tableAt = (value, position) => {
    const lines = value.split('\n');
    const starts = lineStarts(lines);
    const index = starts.findLastIndex((start) => start <= position);
    if (index < 0 || !TABLE_LINE.test(lines[index])) return null;
    let first = index;
    let last = index;
    while (first > 0 && TABLE_LINE.test(lines[first - 1])) first--;
    while (last < lines.length - 1 && TABLE_LINE.test(lines[last + 1])) last++;
    return { from: starts[first], to: starts[last] + lines[last].length, lines: lines.slice(first, last + 1) };
};

// `|` outside a formula: a cell break in the text, kept as `\|` inside a cell (as the server reads it).
const pipes = (text, how) => {
    let out = '';
    let math = false;
    for (let i = 0; i < text.length; i++) {
        const char = text[i];
        if (char === '\\' && i + 1 < text.length) {
            const next = text[i + 1];
            if (!math && next === '(') math = true;
            else if (math && next === ')') math = false;
            out += how === 'show' && next === '|' && !math ? '|' : char + next;
            i++;
            continue;
        }
        out += how === 'keep' && char === '|' && !math ? '\\|' : char;
    }
    return out;
};
const splitCells = (line) => {
    const inner = line.trim().slice(1, -1);
    const cells = [];
    let cell = '';
    let math = false;
    for (let i = 0; i < inner.length; i++) {
        const char = inner[i];
        if (char === '\\' && i + 1 < inner.length) {
            const next = inner[i + 1];
            if (!math && next === '(') math = true;
            else if (math && next === ')') math = false;
            cell += char + next;
            i++;
            continue;
        }
        if (char === '|' && !math) {
            cells.push(cell);
            cell = '';
            continue;
        }
        cell += char;
    }
    cells.push(cell);
    return cells;
};
const readTable = (lines) => {
    const rows = lines.map(splitCells);
    const header = rows.length > 1 && rows[1].length > 0 && rows[1].every((cell) => /^\s*:?-{3,}:?\s*$/.test(cell));
    if (header) rows.splice(1, 1);
    const columns = Math.max(...rows.map((row) => row.length));
    return { header, rows: rows.map((row) => Array.from({ length: columns }, (_, i) => pipes((row[i] ?? '').trim(), 'show'))) };
};
const writeTable = ({ header, rows }) => {
    const line = (cells) => `| ${cells.map((cell) => pipes(cell.replace(/\s*\n\s*/g, ' ').trim(), 'keep')).join(' | ')} |`;
    const lines = rows.map(line);
    if (header) lines.splice(1, 0, `| ${rows[0].map(() => '---').join(' | ')} |`);
    return lines.join('\n');
};

const openTable = (form, field) => {
    const labels = labelsOf(editorOf(form));
    const value = field.value;
    const { start, end } = caretOf(field);
    const found = tableAt(value, start);
    const model = found ? readTable(found.lines) : { header: true, rows: Array.from({ length: 3 }, () => ['', '', '']) };
    const { dialog, body, error, submit } = openPopup(form, field, labels.table_title, labels, found ? labels.update : labels.insert, Boolean(found));
    dialog.classList.add('ui-markup-popup--table');

    const number = (label, count, max) => {
        const input = el('input', { type: 'number', min: '1', max: String(max), step: '1', value: String(count), inputmode: 'numeric' });
        return [el('label', { class: 'ui-field ui-markup-popup__count' }, el('span', { class: 'ui-field__label', text: label }), input), input];
    };
    const [rowsField, rowsInput] = number(labels.table_rows, model.rows.length, TABLE_MAX_ROWS);
    const [columnsField, columnsInput] = number(labels.table_columns, model.rows[0]?.length ?? 1, TABLE_MAX_COLUMNS);
    const headerInput = el('input', { type: 'checkbox' });
    headerInput.checked = model.header;
    const grid = el('div', { class: 'ui-markup-popup__grid', role: 'group', 'aria-label': labels.table_title });
    body.append(el('div', { class: 'ui-markup-popup__table-controls' }, rowsField, columnsField,
        el('label', { class: 'ui-check' }, headerInput, el('span', { text: labels.table_header }))), grid,
        el('p', { class: 'ui-caption', text: labels.table_help }));

    // What was typed stays here while the grid is made smaller, and comes back when it grows again.
    const kept = model.rows.map((row) => [...row]);
    const keep = (r, c, text) => {
        while (kept.length <= r) kept.push([]);
        kept[r][c] = text;
    };
    const cellAt = (r, c) => grid.querySelector(`input[data-r="${r}"][data-c="${c}"]`);
    const draw = () => {
        const columns = model.rows[0]?.length ?? 1;
        grid.style.setProperty('--columns', String(columns));
        grid.replaceChildren(...model.rows.flatMap((row, r) => row.map((cell, c) => {
            const input = el('input', { type: 'text', maxlength: '500', class: r === 0 && model.header ? 'is-header' : '', 'data-r': String(r), 'data-c': String(c),
                'aria-label': fill(labels.cell, { row: r + 1, column: c + 1 }) });
            input.value = cell;
            input.addEventListener('input', () => { model.rows[r][c] = input.value; keep(r, c, input.value); error.textContent = ''; });
            return input;
        })));
    };
    const setSize = (rows, columns) => {
        rows = Math.min(Math.max(rows, 1), TABLE_MAX_ROWS);
        columns = Math.min(Math.max(columns, 1), TABLE_MAX_COLUMNS);
        model.rows = Array.from({ length: rows }, (_, r) => Array.from({ length: columns }, (__, c) => kept[r]?.[c] ?? ''));
        draw();
    };
    const resize = () => {
        const rows = Number(rowsInput.value);
        const columns = Number(columnsInput.value);
        if (!Number.isInteger(rows) || !Number.isInteger(columns) || rows < 1 || columns < 1) return;
        setSize(rows, columns);
    };
    // A count out of range goes back within it once the box is left.
    const clamp = () => {
        rowsInput.value = String(model.rows.length);
        columnsInput.value = String(model.rows[0]?.length ?? 1);
    };
    rowsInput.addEventListener('input', resize);
    columnsInput.addEventListener('input', resize);
    rowsInput.addEventListener('change', clamp);
    columnsInput.addEventListener('change', clamp);
    headerInput.addEventListener('change', () => { model.header = headerInput.checked; draw(); });

    // Enter goes to the cell below (in a count box, to the first cell); the button inserts.
    body.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' || event.shiftKey || event.isComposing || !(event.target instanceof HTMLInputElement)) return;
        const r = event.target.dataset.r;
        if (r === undefined && event.target.type !== 'number') return;
        event.preventDefault();
        if (r === undefined) {
            clamp();
            cellAt(0, 0)?.focus();
            return;
        }
        (cellAt(Number(r) + 1, Number(event.target.dataset.c)) ?? submit).focus();
    });

    // A block copied from Excel, Word or Google Sheets fills the grid from the cell it is pasted into.
    grid.addEventListener('paste', (event) => {
        const target = event.target;
        const text = event.clipboardData?.getData('text/plain') ?? '';
        if (!(target instanceof HTMLInputElement) || target.dataset.r === undefined || !/[\t\n]/.test(text.trim())) return;
        event.preventDefault();
        const lines = text.replace(/\r\n?/g, '\n').replace(/\n+$/, '').split('\n').map((line) => line.split('\t'));
        const top = Number(target.dataset.r);
        const left = Number(target.dataset.c);
        lines.forEach((cells, i) => cells.forEach((cell, j) => keep(top + i, left + j, cell.trim().slice(0, 500))));
        const rows = Math.max(model.rows.length, top + lines.length);
        const columns = Math.max(model.rows[0]?.length ?? 1, left + Math.max(...lines.map((cells) => cells.length)));
        error.textContent = rows > TABLE_MAX_ROWS || columns > TABLE_MAX_COLUMNS ? labels.table_limit : '';
        setSize(rows, columns);
        clamp();
        cellAt(top, left)?.focus();
    });
    draw();
    grid.querySelector('input')?.focus();

    submit.addEventListener('click', () => {
        if (model.rows.every((row) => row.every((cell) => cell.trim() === ''))) {
            error.textContent = labels.table_empty;
            grid.querySelector('input')?.focus();
            return;
        }
        const text = writeTable(model);
        dialog.close();
        if (found) replaceRange(field, found.from, found.to, text);
        else replaceRange(field, start, end, asBlock(field.value, start, end, text));
    });
};

// ---- Ảnh ----

const IMAGE_LINE = /^\s*\[\[image:([1-9])(?:\|(small|wide))?\]\]\s*$/;

// The image tiles of the form ("Tệp của đề bài"), by number: whether each holds an image now and its picture.
const imageSlotsOf = (form) => [...form.querySelectorAll('input[type="file"][name^="prompt_image"]')]
    .map((input) => {
        const match = input.name.match(/^prompt_image(?:_([2-9]))?_file$/);
        const slot = input.closest('[data-ui-media-slot]');
        if (!match || !slot) return null;
        const image = slot.querySelector('[data-ui-media-image]');
        return { n: Number(match[1] ?? 1), input, slot, filled: slot.dataset.state === 'filled', src: image && !image.hidden ? image.getAttribute('src') : null };
    })
    .filter(Boolean)
    .sort((a, b) => a.n - b.n);

const imageLinesOf = (text) => (text ?? '').split('\n').map((line) => line.match(IMAGE_LINE)?.[1]).filter(Boolean).map(Number);

// Ảnh is the only way an image goes in (rà UI 2026-12-03): the popup shows the form's images, uploads a new one or
// takes one from the Library, and puts the chosen one on a line of its own. The image slots wait out of sight in the
// form ([data-markup-image-store]); a new image goes into the first empty one, else into one the text no longer places.
const libraryWaits = new WeakMap();
const openImage = (form, field, preselect = null) => {
    const labels = labelsOf(editorOf(form));
    const value = field.value;
    const { start, end } = caretOf(field);
    const lineFrom = value.lastIndexOf('\n', start - 1) + 1;
    const lineTo = value.indexOf('\n', start) < 0 ? value.length : value.indexOf('\n', start);
    const current = value.slice(lineFrom, lineTo).match(IMAGE_LINE);
    const placed = imageLinesOf(value);
    const firstFree = () => imageSlotsOf(form).find((slot) => slot.filled && !placed.includes(slot.n))?.n ?? null;
    let chosen = preselect ?? (current ? Number(current[1]) : firstFree());
    const size = current?.[2] ?? 'medium';
    const { dialog, body, error, submit } = openPopup(form, field, labels.image_title, labels, current ? labels.update : labels.insert, Boolean(current));
    dialog.classList.add('ui-markup-popup--image');
    const group = `${dialog.getAttribute('aria-labelledby')}-`;

    const cards = el('div', { class: 'ui-markup-popup__images', role: 'radiogroup', 'aria-label': labels.image_number });
    const empty = el('p', { class: 'ui-caption', text: labels.image_empty });
    const full = el('p', { class: 'ui-caption', text: labels.image_full, hidden: true });
    // Where a new image goes: an empty slot, else one the text does not place (and that is not the one being edited).
    const targetSlot = (slots) => slots.find((slot) => !slot.filled)
        ?? slots.find((slot) => !placed.includes(slot.n) && slot.n !== chosen && !(current && Number(current[1]) === slot.n));
    const draw = () => {
        const slots = imageSlotsOf(form);
        // The images there are, and the one the caret's line names even when its slot was emptied since.
        const shown = slots.filter((slot) => slot.filled || slot.n === chosen);
        const next = targetSlot(slots);
        empty.hidden = shown.length > 0;
        full.hidden = Boolean(next) || slots.length === 0;
        cards.replaceChildren(...shown.map((slot) => {
            const input = el('input', { type: 'radio', name: `${group}n`, value: String(slot.n), class: 'ui-sr-only' });
            input.checked = slot.n === chosen;
            input.addEventListener('change', () => { chosen = slot.n; error.textContent = ''; });
            const picture = slot.src
                ? el('img', { src: slot.src, alt: '' })
                : el('span', { class: 'ui-markup-popup__image-missing', text: slot.filled ? labels.image_processing : labels.image_none });
            const note = placed.includes(slot.n) && !(current && Number(current[1]) === slot.n)
                ? el('span', { class: 'ui-markup-popup__image-note', text: labels.image_placed }) : null;
            return el('label', { class: 'ui-markup-popup__image cursor-interaction' }, input,
                el('span', { class: 'ui-markup-popup__image-frame' }, picture),
                el('span', { class: 'ui-markup-popup__image-name', text: fill(labels.image_n, { number: slot.n }) }), note);
        }));
        if (!next) return;
        // Tải lên | Thư viện with the same icons as the form's file slots.
        const icon = (name) => editorOf(form)?.querySelector('template[data-markup-icons]')?.content.querySelector(`[data-icon="${name}"]`)?.cloneNode(true);
        const action = (text, name) => el('button', { type: 'button', class: 'ui-markup-popup__image ui-markup-popup__image--upload cursor-interaction' },
            el('span', { class: 'ui-markup-popup__image-frame', 'aria-hidden': 'true' }, icon(name)),
            el('span', { class: 'ui-markup-popup__image-name', text }));
        // Tải ảnh lên: the file goes into the slot; once it holds it, it is the one picked here.
        const upload = action(labels.image_upload, 'upload');
        upload.addEventListener('click', () => {
            next.input.addEventListener('change', () => {
                if (next.slot.dataset.state === 'filled') chosen = next.n;
                error.textContent = '';
                draw();
                cards.querySelector('input:checked')?.focus();
            }, { once: true });
            next.input.click();
        });
        cards.append(upload);
        // Thư viện: the Library opens in the form (behind this popup), so the popup closes; when the Library closes, the
        // popup opens again at the same caret, with the image taken picked (or as it was when nothing was taken).
        const libraryButton = next.slot.querySelector('[data-ui-media-library]');
        if (libraryButton) {
            const library = action(labels.image_library, 'folder');
            library.addEventListener('click', () => {
                libraryWaits.get(form)?.();
                let taken = null;
                const stop = () => {
                    window.removeEventListener('library-media', onChosen);
                    window.removeEventListener('library-media-closed', onClosed);
                    libraryWaits.delete(form);
                };
                const onChosen = (event) => {
                    if (event.detail?.target === next.slot && event.detail?.chosen) taken = next.n;
                };
                const onClosed = (event) => {
                    if (event.detail?.target !== next.slot) return;
                    stop();
                    // The slot takes the choice first (its own listener), then the popup reads it.
                    window.setTimeout(() => {
                        if (!field.isConnected || !form.isConnected) return;
                        field.focus();
                        field.setSelectionRange(start, end);
                        openImage(form, field, taken ?? chosen);
                    }, 0);
                };
                libraryWaits.set(form, stop);
                window.addEventListener('library-media', onChosen);
                window.addEventListener('library-media-closed', onClosed);
                dialog.close();
                libraryButton.click();
            });
            cards.append(library);
        }
    };
    const sizes = el('fieldset', { class: 'ui-field' }, el('legend', { class: 'ui-field__label', text: labels.image_size }),
        el('div', { class: 'ui-radio-group__options' }, ...['small', 'medium', 'wide'].map((key) => {
            const input = el('input', { type: 'radio', name: `${group}size`, value: key });
            input.checked = key === size;
            return el('label', { class: 'ui-check' }, input, el('span', { text: labels[`image_${key}`] }));
        })));
    body.append(el('div', { class: 'ui-field' }, el('span', { class: 'ui-field__label', text: labels.image_number }), cards, empty, full),
        sizes, el('p', { class: 'ui-caption', text: labels.image_help }));
    draw();
    (cards.querySelector('input:checked') ?? cards.querySelector('input, button'))?.focus();

    submit.addEventListener('click', () => {
        const n = body.querySelector(`input[name="${group}n"]:checked`)?.value;
        if (!n) {
            error.textContent = labels.image_choose;
            return;
        }
        const picked = body.querySelector(`input[name="${group}size"]:checked`)?.value ?? 'medium';
        const token = `[[image:${n}${picked === 'medium' ? '' : `|${picked}`}]]`;
        dialog.close();
        if (current) replaceRange(field, lineFrom, lineTo, token);
        else replaceRange(field, start, end, asBlock(field.value, start, end, token));
    });
};

// Saving keeps only the images the text places: an image whose [[image:n]] line was taken out is not sent (a new one)
// or is removed (a saved one), so nothing is left to show below the text. The form on the page is left as it is, so a
// refused save loses nothing.
document.addEventListener('formdata', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.querySelector('[data-markup-image-store]')) return;
    const placed = imageLinesOf(form.querySelector('[data-markup-field][data-markup-blocks~="image"]')?.value);
    imageSlotsOf(form).filter((slot) => !placed.includes(slot.n)).forEach((slot) => {
        const base = slot.input.name.replace(/_file$/, '');
        event.formData.delete(slot.input.name);
        event.formData.delete(`${base}_library_id`);
        if (slot.slot.dataset.saved === 'true') event.formData.set(`remove_${base}`, '1');
    });
}, true);

document.addEventListener('click', (event) => {
    const mark = event.target.closest?.('[data-markup-before]');
    const tool = event.target.closest?.('[data-markup-tool]');
    const toggle = event.target.closest?.('[data-markup-preview-toggle]');
    const form = (mark ?? tool ?? toggle)?.closest('form');
    if (!form) {
        return;
    }
    event.preventDefault();
    if (mark) {
        const field = fieldOf(form);
        if (field) {
            wrap(field, mark.dataset.markupBefore, mark.dataset.markupAfter ?? '', mark.dataset.markupSample ?? '');
        }
        return;
    }
    if (tool) {
        const name = tool.dataset.markupTool;
        const field = name === 'table' || name === 'image' ? blockFieldFor(form, name) : fieldOf(form);
        if (!field) {
            return;
        }
        if (name === 'table') openTable(form, field);
        else if (name === 'image') openImage(form, field);
        else openFormula(form, field);
        return;
    }
    const box = editorOf(form)?.querySelector('[data-markup-preview]');
    if (box) {
        box.hidden = !box.hidden;
        toggle.setAttribute('aria-expanded', box.hidden ? 'false' : 'true');
        renderPreview(form);
    }
});

// Formulas on the page now and in content added later (dialogs, refreshed rows).
drawMath(document);
new MutationObserver((records) => records.forEach((record) => record.addedNodes.forEach((node) => {
    if (node.nodeType === Node.ELEMENT_NODE) {
        if (node.matches('.lf-math[data-tex]')) {
            drawMath(node.parentElement ?? document);
        } else {
            drawMath(node);
        }
    }
}))).observe(document.body, { childList: true, subtree: true });
