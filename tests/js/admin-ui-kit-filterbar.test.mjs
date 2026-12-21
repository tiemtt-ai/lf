import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import '../../resources/js/admin-ui-kit-filterbar.js';

const { init, layout, isActive } = globalThis.LFUiKitFilterBar;

// A list filter bar laid out like CSS flex-wrap: fields (order 0), the toggle (order 1), "Xóa bộ lọc" (order 2), 12px gaps,
// 40px rows. Invariants: row 1 never wraps while folded; the toggle and "Xóa bộ lọc" stay on row 1; the first field is
// never folded; folded fields keep their value (only hidden); opened, every field shows.

class Node {
    constructor({ width = 0, order = 0, attrs = {}, inputs = [] } = {}) {
        this.width = width; this.order = order; this.attrs = new Map(Object.entries(attrs)); this.inputs = inputs;
        this.hidden = false; this.listeners = new Map(); this.textContent = ''; this.bar = null;
    }
    getAttribute(name) { return this.attrs.has(name) ? this.attrs.get(name) : null; }
    hasAttribute(name) { return this.attrs.has(name); }
    setAttribute(name, value) { this.attrs.set(name, String(value)); }
    removeAttribute(name) { this.attrs.delete(name); }
    addEventListener(type, fn) { this.listeners.set(type, fn); }
    removeEventListener(type) { this.listeners.delete(type); }
    get parentElement() { return { closest: () => null }; }
    get shown() { return !this.hidden && !this.hasAttribute('data-filter-overflow'); }
    getClientRects() { return this.shown ? [{}] : []; }
    getBoundingClientRect() { return this.bar.place(this); }
    querySelectorAll() { return this.inputs; }
    querySelector() { return this.label ?? null; }
}

function makeBar({ width, fields, clear = 0 }) {
    const nodes = fields.map(w => new Node(typeof w === 'number' ? { width: w } : w));
    const toggle = new Node({ width: 110, order: 1, attrs: { 'data-ui-filter-more': '', 'data-text-more': 'More', 'data-text-less': 'Less' } });
    toggle.hidden = true;
    toggle.label = { textContent: '' };
    const clears = clear ? [new Node({ width: clear, order: 2 })] : [];
    const attrs = new Map();
    const bar = {
        hasAttribute: name => attrs.has(name), setAttribute: (name, value) => attrs.set(name, value), removeAttribute: name => attrs.delete(name),
        querySelector: selector => (selector.includes('filter-more') ? toggle : null),
        querySelectorAll: selector => (selector.includes('clear-filters') ? clears : nodes),
        place(target) {
            const items = [...nodes, toggle, ...clears].filter(node => node.shown).sort((a, b) => a.order - b.order);
            let x = 0; let row = 0;
            for (const item of items) {
                if (x > 0 && x + item.width > width) { row += 1; x = 0; }
                if (item === target) return { top: row * 52, bottom: row * 52 + 40 };
                x += item.width + 12;
            }
            return { top: 0, bottom: 0 };
        },
    };
    [...nodes, toggle, ...clears].forEach(node => { node.bar = bar; });
    const rows = () => new Set([...nodes, toggle, ...clears].filter(node => node.shown).map(node => bar.place(node).top)).size;
    return { bar, nodes, toggle, clears, attrs, rows };
}

const win = (stored = null) => {
    const store = new Map(stored === null ? [] : [['lf.filters.open:/list', stored]]);
    return { location: { pathname: '/list' }, sessionStorage: { getItem: key => store.get(key) ?? null, setItem: (key, value) => store.set(key, value) }, store };
};

test('fields that fit on one row show no toggle', () => {
    const t = makeBar({ width: 1000, fields: [300, 240, 240] });
    init(t.bar, { window: win() });
    assert.equal(t.toggle.hidden, true);
    assert.equal(t.nodes.every(node => node.shown), true);
    assert.equal(t.rows(), 1);
});

test('folded: row 1 keeps what fits with the toggle and "Xóa bộ lọc"; the toggle counts the folded fields', () => {
    const t = makeBar({ width: 1100, fields: [360, 240, 240, 240, 240, 240], clear: 100 });
    init(t.bar, { window: win() });
    assert.equal(t.toggle.hidden, false);
    assert.equal(t.rows(), 1, 'one row while folded');
    const folded = t.nodes.filter(node => !node.shown).length;
    assert.ok(folded >= 3);
    assert.equal(t.toggle.label.textContent, `More (${folded})`);
    assert.equal(t.toggle.getAttribute('aria-expanded'), 'false');
    assert.equal(t.nodes[0].shown, true);
});

test('opening shows every field and remembers it for the page; closing folds them again', () => {
    const w = win();
    const t = makeBar({ width: 900, fields: [360, 240, 240, 240] });
    init(t.bar, { window: w });
    t.toggle.listeners.get('click')();
    assert.equal(t.nodes.every(node => node.shown), true);
    assert.equal(t.toggle.label.textContent, 'Less');
    assert.equal(t.toggle.getAttribute('aria-expanded'), 'true');
    assert.equal(w.store.get('lf.filters.open:/list'), '1');
    t.toggle.listeners.get('click')();
    assert.equal(t.rows(), 1);
    assert.equal(w.store.get('lf.filters.open:/list'), '0');
});

test('a page left open opens again on load', () => {
    const t = makeBar({ width: 900, fields: [360, 240, 240, 240] });
    init(t.bar, { window: win('1') });
    assert.equal(t.attrs.has('data-filters-open'), true);
    assert.equal(t.nodes.every(node => node.shown), true);
});

test('a folded field that holds a value opens the bar on load, so no filter in use is out of sight', () => {
    const select = { tagName: 'SELECT', value: 'draft', options: [{ value: '' }, { value: 'draft' }], hasAttribute: () => false };
    const t = makeBar({ width: 900, fields: [360, 240, 240, { width: 240, inputs: [select] }] });
    init(t.bar, { window: win() });
    assert.equal(t.attrs.has('data-filters-open'), true);
    assert.equal(t.nodes[3].shown, true);
});

test('on a narrow screen the first field is never folded; the toggle goes under it', () => {
    const t = makeBar({ width: 360, fields: [360, 360, 360] });
    init(t.bar, { window: win() });
    assert.equal(t.nodes[0].shown, true);
    assert.equal(t.nodes.filter(node => !node.shown).length, 2);
    assert.equal(t.toggle.hidden, false);
});

test('the layout is idempotent: running it again changes nothing', () => {
    const t = makeBar({ width: 1100, fields: [360, 240, 240, 240, 240, 240], clear: 100 });
    init(t.bar, { window: win() });
    const before = t.nodes.map(node => node.shown).join();
    layout(t.bar);
    layout(t.bar);
    assert.equal(t.nodes.map(node => node.shown).join(), before);
});

test('what counts as a filter in use', () => {
    const field = inputs => ({ querySelectorAll: () => inputs });
    const select = value => ({ tagName: 'SELECT', value, options: [{ value: '' }, { value: 'x' }], hasAttribute: () => false });
    assert.equal(isActive(field([select('')])), false);
    assert.equal(isActive(field([select('x')])), true);
    assert.equal(isActive({ ...field([select('x')]), hasAttribute: name => name === 'data-filter-idle' }), false);
    assert.equal(isActive(field([{ tagName: 'INPUT', type: 'search', value: '  ', hasAttribute: () => false }])), false);
    assert.equal(isActive(field([{ tagName: 'INPUT', type: 'search', value: 'abc', hasAttribute: () => false }])), true);
    assert.equal(isActive(field([{ tagName: 'INPUT', type: 'search', value: 'abc', hasAttribute: name => name === 'data-ms-search' }])), false, 'a multi-select panel search is not a filter');
    assert.equal(isActive(field([{ tagName: 'INPUT', type: 'checkbox', checked: true, hasAttribute: () => false }])), true);
});

// The script only marks the folded fields; the kit CSS takes them out of sight (the rule was once lost in a restyle, 2026-12-21).
test('the kit CSS hides the fields the script folds', () => {
    const css = readFileSync(new URL('../../resources/css/admin/admin-ui-kit.css', import.meta.url), 'utf8');
    assert.match(css, /\.mk-tablebar--fold \.mk-search\[data-filter-overflow\]\s*\{\s*display:\s*none/);
});

test('every list with "Xóa bộ lọc" uses the foldable bar', () => {
    const views = new URL('../../resources/views/', import.meta.url);
    const lists = readdirSync(views, { recursive: true }).filter(name => name.endsWith('.blade.php'))
        .map(name => [name, readFileSync(new URL(name, views), 'utf8')]).filter(([, html]) => html.includes('data-ui-live-region="clear-filters"'));
    assert.ok(lists.length >= 17);
    assert.deepEqual(lists.filter(([, html]) => !html.includes('mk-tablebar--fold') || !html.includes('<x-ui-filter-more />')).map(([name]) => name), []);
});
