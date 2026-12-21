/*
 * UI Kit foldable list filter bar (`.mk-tablebar--fold`, Owner decision 2026-12-12; every admin and teacher list since 2026-12-21):
 *   row 1  the filter fields that fit on one line, then the more-filters link with the number of folded fields when some do not,
 *          then the clear-filters button;
 *   row 2  the list buttons (`.mk-table-top__actions`); they stay on row 1 while no field is folded and they fit (CSS).
 * The link shows the folded fields (they wrap onto more rows) and becomes the fewer-filters link. Hidden fields still filter:
 * they are only out of sight. The bar opens by itself when a hidden field holds a value, and remembers being opened
 * for the page (sessionStorage), so a reload or a pagination link does not fold away a filter in use.
 *
 * A classic script, not a module: `<x-ui-filter-more>` inlines it once and runs it right after the form is parsed, so
 * the bar is laid out before the first paint (no row of fields that appears and then folds). Recomputed when the bar
 * is resized, when a field changes size (a UI Kit select replacing the native one) and when the live filter swaps
 * the clear-filters slot. The layout is idempotent (show all, measure, hide again), so the observers settle at once.
 */
(function (root) {
    if (root.LFUiKitFilterBar) return;

    const FIELD = '.mk-search';
    const OPEN = 'data-filters-open';
    const HIDDEN = 'data-filter-overflow';
    const storageKey = win => `lf.filters.open:${win.location?.pathname ?? ''}`;

    const fieldsOf = bar => [...bar.querySelectorAll(FIELD)].filter(field => !field.parentElement?.closest(FIELD));

    // A field filters when its value differs from the first choice (the "all" option), its search box is not empty or a
    // checkbox of its multi-select is ticked. `data-filter-idle` on the field: the server says it holds the list's own default.
    const isActive = field => !field.hasAttribute?.('data-filter-idle') && [...field.querySelectorAll('select, input')].some(input => {
        if (input.hasAttribute?.('data-ms-search')) return false;
        if (input.tagName === 'SELECT') return input.value !== (input.options?.[0]?.value ?? '');
        if (input.type === 'checkbox' || input.type === 'radio') return Boolean(input.checked);
        if (input.type === 'button' || input.type === 'submit') return false;
        return String(input.value ?? '').trim() !== '';
    });

    function layout(bar) {
        const toggle = bar.querySelector('[data-ui-filter-more]');
        if (!toggle) return;
        const fields = fieldsOf(bar);
        const open = bar.hasAttribute(OPEN);
        const clear = [...bar.querySelectorAll('[data-ui-live-region="clear-filters"] > *')];

        fields.forEach(field => field.removeAttribute(HIDDEN));
        toggle.hidden = true;
        // Rendered fields only (a page may hide one itself); the first one is never folded.
        const shown = fields.filter(field => field.getClientRects().length > 0);
        if (shown.length < 2) return finish(bar, toggle, 0, open);
        const firstBottom = shown[0].getBoundingClientRect().bottom;
        const onFirstRow = node => node.getBoundingClientRect().top < firstBottom - 1;
        if (shown.every(onFirstRow) && clear.every(onFirstRow)) return finish(bar, toggle, 0, open);

        toggle.hidden = false;
        if (open) return finish(bar, toggle, shown.filter(field => !onFirstRow(field)).length, open);
        // Fold every field past the first row, then more from the end until the toggle and the clear button fit on it too.
        const kept = shown.filter(onFirstRow);
        shown.filter(field => !onFirstRow(field)).forEach(field => field.setAttribute(HIDDEN, ''));
        while (kept.length > 1 && ![toggle, ...clear].every(onFirstRow)) kept.pop().setAttribute(HIDDEN, '');
        return finish(bar, toggle, shown.length - kept.length, open);
    }

    function finish(bar, toggle, hiddenCount, open) {
        bar.setAttribute('data-filterbar', '');
        const label = toggle.querySelector('[data-ui-filter-more-label]');
        const text = open ? toggle.getAttribute('data-text-less') : toggle.getAttribute('data-text-more');
        const count = open || hiddenCount === 0 ? '' : ` (${hiddenCount})`;
        if (label && label.textContent !== text + count) label.textContent = text + count;
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        return hiddenCount;
    }

    function init(bar, deps = {}) {
        const win = deps.window ?? root;
        if (!bar || bar.lfFilterBar) return bar?.lfFilterBar ?? null;
        const toggle = bar.querySelector('[data-ui-filter-more]');
        if (!toggle) return null;
        const storage = (() => { try { return win.sessionStorage ?? null; } catch (error) { return null; } })();
        const remember = value => { try { storage?.setItem(storageKey(win), value ? '1' : '0'); } catch (error) { /* storage blocked by the browser */ } };

        const setOpen = value => {
            if (value) bar.setAttribute(OPEN, ''); else bar.removeAttribute(OPEN);
            layout(bar);
        };
        // Open on load when the page was left open, or when a field that would be folded holds a value.
        let stored = null;
        try { stored = storage?.getItem(storageKey(win)) ?? null; } catch (error) { stored = null; }
        setOpen(stored === '1');
        if (stored !== '1' && fieldsOf(bar).some(field => field.hasAttribute(HIDDEN) && isActive(field))) setOpen(true);

        const onClick = () => {
            const next = !bar.hasAttribute(OPEN);
            remember(next);
            setOpen(next);
        };
        toggle.addEventListener('click', onClick);

        const update = () => layout(bar);
        const observers = [];
        const resize = win.ResizeObserver ? new win.ResizeObserver(update) : null;
        const watchFields = () => fieldsOf(bar).forEach(field => resize?.observe(field));
        if (resize) {
            resize.observe(bar);
            watchFields();
            observers.push(resize);
        }
        // The live filter replaces its slots (clear button, a filter that comes with another) as direct children of the
        // form; the fields' own inner changes (a combobox list opening) do not matter here.
        if (win.MutationObserver) {
            const mutation = new win.MutationObserver(() => { watchFields(); update(); });
            mutation.observe(bar.querySelector('form') ?? bar, { childList: true });
            observers.push(mutation);
        }
        const instance = { update, setOpen, destroy() {
            toggle.removeEventListener('click', onClick);
            observers.forEach(observer => observer.disconnect());
            delete bar.lfFilterBar;
        } };
        bar.lfFilterBar = instance;
        return instance;
    }

    root.LFUiKitFilterBar = { init, layout, isActive };
})(typeof window !== 'undefined' ? window : globalThis);
