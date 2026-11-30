// Văn bản có đánh dấu of the Kiểm tra module (ADR-0036 D7, Amendment 1.6).
// - Draws every formula the server left as <span class="lf-math" data-tex="…"> (KaTeX with mhchem, no outside service).
// - The editor toolbar ([data-markup-editor]) wraps the selection of the field focused last ([data-markup-field]) and
//   previews it through the server renderer, so the preview is exactly what the page will show.
// - Its tools open popups: ∑ / a⁄b / √ the visual formula editor (MathLive, loaded on first use) with a LaTeX mode,
//   H₂O that LaTeX mode, Bảng a table grid and Ảnh an image line. Each edits what is at the caret when there is one.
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
    const text = fieldOf(form)?.value ?? '';
    if (text.trim() === '') {
        box.textContent = editor.dataset.markupEmpty;
        return;
    }
    try {
        const response = await fetch(editor.dataset.markupPreviewUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(form), 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify({ text }),
        });
        if (!response.ok) {
            throw new Error(String(response.status));
        }
        box.innerHTML = (await response.json()).html;
        drawMath(box);
    } catch {
        box.textContent = editor.dataset.markupError;
    }
};

const schedulePreview = (form) => {
    window.clearTimeout(timers.get(form));
    timers.set(form, window.setTimeout(() => renderPreview(form), 250));
};

const wrap = (field, before, after, sample) => {
    const start = field.selectionStart ?? field.value.length;
    const end = field.selectionEnd ?? start;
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
        syncTools(form);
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

// Bảng and Ảnh only act on the fields that take blocks; elsewhere they say where they work.
const syncTools = (form) => {
    const editor = editorOf(form);
    if (!editor) {
        return;
    }
    const labels = labelsOf(editor);
    const blocks = blocksOf(fieldOf(form));
    editor.querySelectorAll('[data-markup-tool="table"], [data-markup-tool="image"]').forEach((button) => {
        const usable = blocks.includes(button.dataset.markupTool);
        button.setAttribute('aria-disabled', usable ? 'false' : 'true');
        button.title = usable ? button.getAttribute('aria-label') : (button.dataset.markupTool === 'table' ? labels.blocks_only : labels.image_only);
    });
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

const replaceRange = (field, from, to, text) => {
    field.value = field.value.slice(0, from) + text + field.value.slice(to);
    field.focus();
    field.setSelectionRange(from + text.length, from + text.length);
    field.dispatchEvent(new Event('input', { bubbles: true }));
};

// A table or an image keeps a line of its own.
const asBlock = (value, from, to, text) => (from > 0 && value[from - 1] !== '\n' ? '\n' : '') + text
    + (to < value.length && value[to] !== '\n' ? '\n' : '');

let popupSeq = 0;
const openPopup = (form, field, title, labels, submitLabel) => {
    const id = `lf-markup-popup-${++popupSeq}`;
    const error = el('span', { class: 'ui-caption ui-field__error', role: 'alert' });
    const body = el('div', { class: 'ui-modal__body ui-markup-popup__body' });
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
    // Enter in a one-line box inserts, as the primary button does.
    dialog.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && event.target instanceof HTMLInputElement && event.target.type !== 'checkbox' && event.target.type !== 'radio') {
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

const TEMPLATES = { fraction: '\\frac{#0}{#?}', sqrt: '\\sqrt{#0}' };

const openFormula = async (form, field, tool) => {
    const labels = labelsOf(editorOf(form));
    const value = field.value;
    const start = field.selectionStart ?? value.length;
    const end = field.selectionEnd ?? start;
    const found = formulaAt(value, start, end);
    const selected = found ? '' : value.slice(start, end).trim();
    let tex = found?.tex ?? (tool === 'chem' ? `\\ce{${selected || 'H2O'}}` : selected);
    const template = TEMPLATES[tool] ?? null;

    const { dialog, body, error, submit } = openPopup(form, field, labels.formula_title, labels, found ? labels.update : labels.insert);
    dialog.classList.add('ui-markup-popup--formula');
    const visualTab = el('button', { type: 'button', class: 'ui-markup-toolbar__button cursor-interaction', 'aria-pressed': 'true', text: labels.formula_visual });
    const latexTab = el('button', { type: 'button', class: 'ui-markup-toolbar__button cursor-interaction', 'aria-pressed': 'false', text: labels.formula_latex });
    const note = el('p', { class: 'ui-caption', hidden: true, text: labels.formula_latex_only });
    const palette = el('div', { class: 'ui-markup-toolbar__buttons ui-markup-popup__palette', role: 'toolbar', 'aria-label': labels.formula_title });
    const status = el('p', { class: 'ui-caption', text: labels.formula_loading });
    const visual = el('div', { class: 'ui-markup-popup__visual' }, status);
    const source = el('textarea', { class: 'ui-markup-popup__source', rows: '3', spellcheck: 'false', autocapitalize: 'off', 'aria-label': labels.formula_latex });
    const preview = el('div', { class: 'ui-markup-popup__preview', 'aria-live': 'polite' });
    const latex = el('div', { class: 'ui-markup-popup__latex', hidden: true }, source, preview);
    body.append(el('div', { class: 'ui-markup-popup__modes', role: 'group' }, visualTab, latexTab), note, palette, visual, latex,
        el('p', { class: 'ui-caption', text: labels.formula_help }));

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
        visualTab.setAttribute('aria-pressed', String(next === 'visual'));
        latexTab.setAttribute('aria-pressed', String(next === 'latex'));
        (next === 'visual' ? mathfield : source)?.focus();
    };
    // The visual editor takes back only what it can read.
    const readable = (text) => {
        if (!mathfield || latexOnly(text)) return false;
        mathfield.value = text;
        return !(mathfield.errors?.length);
    };
    visualTab.addEventListener('click', () => {
        if (mode === 'visual') return;
        if (!readable(source.value.trim())) {
            note.hidden = false;
            return;
        }
        note.hidden = true;
        show('visual');
    });
    latexTab.addEventListener('click', () => {
        if (mode === 'latex') return;
        source.value = mathfield ? mathfield.getValue('latex-without-placeholders') : source.value;
        drawPreview();
        show('latex');
    });
    source.addEventListener('input', drawPreview);
    PALETTE.forEach(([key, insert, face]) => {
        const button = el('button', { type: 'button', class: 'ui-markup-toolbar__button cursor-interaction', title: labels.palette?.[key] ?? key,
            'aria-label': labels.palette?.[key] ?? key, text: face });
        button.addEventListener('mousedown', (event) => event.preventDefault());
        button.addEventListener('click', () => {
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
        if (window.mathVirtualKeyboard) window.mathVirtualKeyboard.container = dialog;
        status.replaceWith(mathfield);
        mathfield.smartFence = false;
        mathfield.popoverPolicy = 'off';
        mathfield.menuItems = [];
    } catch {
        status.textContent = labels.formula_load_error;
        visualTab.disabled = true;
    }
    if (!dialog.open) return;

    if (readable(tex)) {
        show('visual');
        if (template) {
            mathfield.executeCommand(selected && !found ? 'selectAll' : 'moveToMathfieldEnd');
            mathfield.insert(template, { selectionMode: 'placeholder', focus: true });
        }
    } else {
        if (mathfield) mathfield.value = '';
        note.hidden = !tex || !mathfield;
        source.value = tex;
        drawPreview();
        show('latex');
        // \ce{H2O}: the sample is selected, ready to be typed over.
        const sample = tool === 'chem' && !found ? tex.indexOf('{') + 1 : -1;
        if (sample > 0) source.setSelectionRange(sample, tex.length - 1);
    }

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
    const start = field.selectionStart ?? value.length;
    const end = field.selectionEnd ?? start;
    const found = tableAt(value, start);
    const model = found ? readTable(found.lines) : { header: true, rows: Array.from({ length: 3 }, () => ['', '', '']) };
    const { dialog, body, error, submit } = openPopup(form, field, labels.table_title, labels, found ? labels.update : labels.insert);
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

    const draw = () => {
        const columns = model.rows[0]?.length ?? 1;
        grid.style.setProperty('--columns', String(columns));
        grid.replaceChildren(...model.rows.flatMap((row, r) => row.map((cell, c) => {
            const input = el('input', { type: 'text', maxlength: '500', class: r === 0 && model.header ? 'is-header' : '',
                'aria-label': fill(labels.cell, { row: r + 1, column: c + 1 }) });
            input.value = cell;
            input.addEventListener('input', () => { model.rows[r][c] = input.value; });
            return input;
        })));
    };
    const resize = () => {
        const rows = Number(rowsInput.value);
        const columns = Number(columnsInput.value);
        if (!Number.isInteger(rows) || !Number.isInteger(columns) || rows < 1 || columns < 1) return;
        model.rows = Array.from({ length: Math.min(rows, TABLE_MAX_ROWS) }, (_, r) => Array.from({ length: Math.min(columns, TABLE_MAX_COLUMNS) },
            (__, c) => model.rows[r]?.[c] ?? ''));
        draw();
    };
    rowsInput.addEventListener('input', resize);
    columnsInput.addEventListener('input', resize);
    headerInput.addEventListener('change', () => { model.header = headerInput.checked; draw(); });
    draw();
    grid.querySelector('input')?.focus();

    submit.addEventListener('click', () => {
        if (model.rows.length > TABLE_MAX_ROWS || (model.rows[0]?.length ?? 0) > TABLE_MAX_COLUMNS
            || Number(rowsInput.value) > TABLE_MAX_ROWS || Number(columnsInput.value) > TABLE_MAX_COLUMNS) {
            error.textContent = labels.table_limit;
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

// The image slots of the form, by number, and whether each holds an image now.
const imageSlotsOf = (form) => [...form.querySelectorAll('input[type="file"][name^="prompt_image"]')]
    .map((input) => {
        const match = input.name.match(/^prompt_image(?:_([2-9]))?_file$/);
        return match ? { n: Number(match[1] ?? 1), filled: input.closest('[data-ui-media-slot]')?.dataset.state === 'filled' } : null;
    })
    .filter(Boolean)
    .sort((a, b) => a.n - b.n);

const openImage = (form, field) => {
    const labels = labelsOf(editorOf(form));
    const value = field.value;
    const start = field.selectionStart ?? value.length;
    const end = field.selectionEnd ?? start;
    const lineFrom = value.lastIndexOf('\n', start - 1) + 1;
    const lineTo = value.indexOf('\n', start) < 0 ? value.length : value.indexOf('\n', start);
    const current = value.slice(lineFrom, lineTo).match(IMAGE_LINE);
    const placed = value.split('\n').map((line) => line.match(IMAGE_LINE)?.[1]).filter(Boolean).map(Number);
    const slots = imageSlotsOf(form);
    const chosen = current ? Number(current[1])
        : (slots.find((slot) => slot.filled && !placed.includes(slot.n)) ?? slots.find((slot) => !placed.includes(slot.n)) ?? slots[0] ?? { n: 1 }).n;
    const size = current?.[2] ?? 'medium';
    const { dialog, body, submit } = openPopup(form, field, labels.image_title, labels, current ? labels.update : labels.insert);
    dialog.classList.add('ui-markup-popup--image');
    const group = `${dialog.getAttribute('aria-labelledby')}-`;
    const radios = (name, legend, options) => el('fieldset', { class: 'ui-field' }, el('legend', { class: 'ui-field__label', text: legend }),
        el('div', { class: 'ui-radio-group__options' }, ...options.map(([optionValue, text, checked]) => {
            const input = el('input', { type: 'radio', name: group + name, value: optionValue });
            input.checked = checked;
            return el('label', { class: 'ui-check' }, input, el('span', { text }));
        })));
    body.append(
        radios('n', labels.image_number, (slots.length ? slots : [{ n: 1, filled: false }]).map((slot) => [String(slot.n),
            fill(labels.image_n, { number: slot.n }) + (slot.filled ? '' : ` (${labels.image_none})`), slot.n === chosen])),
        radios('size', labels.image_size, ['small', 'medium', 'wide'].map((key) => [key, labels[`image_${key}`], key === size])),
        el('p', { class: 'ui-caption', text: labels.image_help }));
    body.querySelector('input:checked')?.focus();

    submit.addEventListener('click', () => {
        const n = body.querySelector(`input[name="${group}n"]:checked`)?.value ?? String(chosen);
        const picked = body.querySelector(`input[name="${group}size"]:checked`)?.value ?? 'medium';
        const token = `[[image:${n}${picked === 'medium' ? '' : `|${picked}`}]]`;
        dialog.close();
        if (current) replaceRange(field, lineFrom, lineTo, token);
        else replaceRange(field, start, end, asBlock(field.value, start, end, token));
    });
};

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
        const field = fieldOf(form);
        if (!field || tool.getAttribute('aria-disabled') === 'true') {
            return;
        }
        const name = tool.dataset.markupTool;
        if (name === 'table') openTable(form, field);
        else if (name === 'image') openImage(form, field);
        else openFormula(form, field, name);
        return;
    }
    const box = editorOf(form)?.querySelector('[data-markup-preview]');
    if (box) {
        box.hidden = !box.hidden;
        toggle.setAttribute('aria-pressed', box.hidden ? 'false' : 'true');
        renderPreview(form);
    }
});

// Formulas on the page now and in content added later (dialogs, refreshed rows).
drawMath(document);
new MutationObserver((records) => records.forEach((record) => record.addedNodes.forEach((node) => {
    if (node.nodeType === Node.ELEMENT_NODE) {
        node.querySelectorAll('[data-markup-editor]').forEach((editor) => syncTools(editor.closest('form')));
        if (node.matches('.lf-math[data-tex]')) {
            drawMath(node.parentElement ?? document);
        } else {
            drawMath(node);
        }
    }
}))).observe(document.body, { childList: true, subtree: true });
