/**
 * Row actions for UI Kit lists. Three triggers, all asking through the shared LF confirmation dialog
 * (window.LFConfirm, danger tone unless the trigger's `data-confirm-tone` says otherwise, e.g. `primary` for "Nhắc học
 * viên") before anything is sent, all answered as XHR/JSON:
 *  - `[data-ui-row-delete]` (data-url, data-confirm-title/-message/-label): DELETE (method spoofing);
 *  - `[data-ui-bulk-delete]`: DELETE of every checked `[data-ui-bulk-item]` (their values go as `data-ui-bulk-name`,
 *    default `ids[]`; ":count" in the confirm message is replaced), with the select-all box
 *    `[data-ui-bulk-select-all]`, the count text `[data-ui-bulk-count]` (its `data-text-selected`, empty when nothing is
 *    checked) and the delete button itself (always there, disabled until something is checked) kept in step;
 *    A checked item with `data-ui-bulk-no-delete` (e.g. a published quiz, still chosen for "Giao chấm") keeps the delete
 *    button disabled, and its `data-text-blocked` (if any) becomes the button's tooltip to say why;
 *  - `[data-ui-bulk-open]` (data-url-base): a dialog opener for the checked rows (e.g. "Giao chấm"); kept disabled until
 *    something is checked, its `data-url` is the base plus the checked values (`data-ui-bulk-name`, default `ids[]`) and
 *    its `[data-ui-bulk-open-count]` child shows the number like the delete button; a checked item with
 *    `data-ui-bulk-no-open` (e.g. a quiz with nothing to grade by hand) is left out of it; with `data-ui-bulk-open-any` it
 *    also opens with nothing checked (Dùng chung of every row of the filters); with `data-ui-bulk-open-all` it counts
 *    every checked item, `data-ui-bulk-no-open` too (Chia sẻ on Đề, where that flag is for Giao chấm);
 *  - `[data-ui-confirm-post]`: a plain POST (e.g. a clean-up that is not tied to a row). Such a button may live outside
 *    the scope (the page heading): `data-ui-row-actions-for="<scope id>"` hands it to that scope.
 * Success: a toast and `ui-dialog-form-saved` so the list refetches (or, when the server answers `redirect`, a reload
 * there). A refusal (409, or 422 with its first error) shows the server's reason. One request at a time; a disabled
 * button does nothing.
 */
import { showUiToast, claimOnce, releaseClaim, followRedirect } from './admin-ui-kit-controls.js';

const instances = new WeakMap();

export function initUiKitRowActions(scope, deps = {}) {
    if (instances.has(scope)) return instances.get(scope);
    if (!claimOnce(scope, 'RowActions')) return null;
    const win = deps.window ?? window;
    const confirmAction = deps.confirm ?? (options => win.LFConfirm.open(options));
    const createEvent = deps.createEvent ?? ((type, detail) => new CustomEvent(type, { bubbles: true, detail }));
    const attr = (node, name) => node.getAttribute(name) || '';
    const part = name => scope.querySelector(`[data-ui-dialog-form-${name}]`);
    let busy = false;

    // The server's reason: a 409's message, or the first message of a 422 (e.g. "Nhắc lại được sau …").
    const refusal = payload => {
        const first = Object.values(payload?.errors ?? {}).flat()[0];
        return String(first ?? payload?.message ?? '');
    };

    const report = (kind, text) => {
        const node = part(kind);
        if (node && text) showUiToast(node, text, win);
    };

    async function perform(trigger, { method, confirmMessage, fields = [] }) {
        if (busy || trigger.disabled || attr(trigger, 'aria-disabled') === 'true') return;
        busy = true;
        try {
            const confirmed = await confirmAction({
                title: attr(trigger, 'data-confirm-title'),
                message: confirmMessage ?? attr(trigger, 'data-confirm-message'),
                confirmLabel: attr(trigger, 'data-confirm-label'),
                tone: attr(trigger, 'data-confirm-tone') || 'danger',
                trigger,
            });
            if (!confirmed) return;
            const body = new win.FormData();
            if (method !== 'POST') body.append('_method', method);
            body.append('_token', attr(scope, 'data-csrf'));
            for (const [name, value] of fields) body.append(name, value);
            let response;
            try {
                response = await win.fetch(attr(trigger, 'data-url'), {
                    method: 'POST',
                    body,
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
            } catch (error) {
                report('page-error', attr(scope, 'data-msg-delete-error'));
                return;
            }
            let payload = null;
            try { payload = await response.json(); } catch (error) { payload = null; }
            if (response.ok && payload?.redirect) {
                // The list is rendered by the page itself (e.g. lessons in the structure tab): reload it; the server flashed the message.
                followRedirect(win, payload.redirect);
            } else if (response.ok) {
                report('flash', String(payload?.message ?? ''));
                scope.dispatchEvent(createEvent('ui-dialog-form-saved', { message: String(payload?.message ?? '') }));
                scope.querySelector('[data-ui-dialog-form-open]')?.focus?.();
            } else if ((response.status === 409 || response.status === 422) && refusal(payload)) {
                report('page-error', refusal(payload));
                scope.dispatchEvent(createEvent('ui-dialog-form-saved', { message: '' }));
            } else {
                report('page-error', attr(scope, response.status === 419 || response.status === 401 ? 'data-msg-session-expired' : 'data-msg-delete-error'));
            }
        } finally {
            busy = false;
        }
    }

    const remove = trigger => perform(trigger, { method: 'DELETE' });
    const checkedItems = () => [...scope.querySelectorAll('[data-ui-bulk-item]')].filter(box => box.checked && !box.disabled);
    function bulkRemove(trigger) {
        const items = checkedItems();
        if (items.length === 0 || items.some(box => box.hasAttribute('data-ui-bulk-no-delete'))) return;
        return perform(trigger, {
            method: 'DELETE',
            confirmMessage: attr(trigger, 'data-confirm-message').replace(':count', String(items.length)),
            fields: items.map(box => [attr(trigger, 'data-ui-bulk-name') || 'ids[]', box.value]),
        });
    }
    // Select-all (indeterminate when some are checked) and the bar with the count; items that cannot be chosen are skipped.
    function syncBulk() {
        const items = [...scope.querySelectorAll('[data-ui-bulk-item]')].filter(box => !box.disabled);
        const chosen = items.filter(box => box.checked).length;
        const all = scope.querySelector('[data-ui-bulk-select-all]');
        if (all) {
            all.disabled = items.length === 0;
            all.checked = items.length > 0 && chosen === items.length;
            all.indeterminate = chosen > 0 && chosen < items.length;
        }
        const count = scope.querySelector('[data-ui-bulk-count]');
        if (count) count.textContent = chosen === 0 ? '' : attr(count, 'data-text-selected').replace(':count', String(chosen));
        const undeletable = items.some(box => box.checked && box.hasAttribute('data-ui-bulk-no-delete'));
        for (const button of scope.querySelectorAll('[data-ui-bulk-delete]')) {
            button.disabled = chosen === 0 || undeletable;
            const hint = attr(button, 'data-text-blocked');
            if (undeletable && hint) {
                button.setAttribute('data-tooltip', hint);
                button.setAttribute('aria-description', hint);
            } else {
                button.removeAttribute('data-tooltip');
                button.removeAttribute('aria-description');
            }
        }
        const checked = items.filter(box => box.checked);
        for (const button of scope.querySelectorAll('[data-ui-bulk-open]')) {
            const values = (button.hasAttribute('data-ui-bulk-open-all') ? checked : checked.filter(box => !box.hasAttribute('data-ui-bulk-no-open')))
                .map(box => box.value);
            // `data-ui-bulk-open-any`: opens with nothing checked too (e.g. Dùng chung theo bộ lọc).
            button.disabled = values.length === 0 && !button.hasAttribute('data-ui-bulk-open-any');
            const base = attr(button, 'data-url-base');
            const name = encodeURIComponent(attr(button, 'data-ui-bulk-name') || 'ids[]');
            const query = values.map(value => `${name}=${encodeURIComponent(value)}`).join('&');
            button.setAttribute('data-url', query === '' ? base : `${base}${base.includes('?') ? '&' : '?'}${query}`);
            const label = button.querySelector('[data-ui-bulk-open-count]');
            if (label) label.textContent = values.length === 0 ? '' : attr(label, 'data-text-selected').replace(':count', String(values.length));
        }
    }
    const onChange = event => {
        const target = event.target;
        if (target?.hasAttribute?.('data-ui-bulk-select-all')) {
            for (const box of scope.querySelectorAll('[data-ui-bulk-item]')) if (!box.disabled) box.checked = target.checked;
            syncBulk();
        } else if (target?.hasAttribute?.('data-ui-bulk-item')) {
            syncBulk();
        }
    };

    if (typeof scope.querySelectorAll === 'function') syncBulk();
    const onClick = event => {
        const trigger = event.target?.closest?.('[data-ui-row-delete], [data-ui-bulk-delete], [data-ui-confirm-post]');
        if (!trigger || !scope.contains(trigger)) return;
        if (trigger.hasAttribute('data-ui-bulk-delete')) bulkRemove(trigger);
        else if (trigger.hasAttribute('data-ui-confirm-post')) perform(trigger, { method: 'POST' });
        else remove(trigger);
    };
    // A heading button naming this scope (`data-ui-row-actions-for`) is handled here too.
    const onOutsideClick = event => {
        if (!scope.id) return;
        const trigger = event.target?.closest?.(`[data-ui-confirm-post][data-ui-row-actions-for="${scope.id}"]`);
        if (trigger && !scope.contains(trigger)) perform(trigger, { method: 'POST' });
    };
    scope.addEventListener('click', onClick);
    scope.addEventListener('change', onChange);
    win.document?.addEventListener?.('click', onOutsideClick);
    const instance = { destroy() {
        scope.removeEventListener('click', onClick);
        scope.removeEventListener('change', onChange);
        win.document?.removeEventListener?.('click', onOutsideClick);
        releaseClaim(scope, 'RowActions');
        instances.delete(scope);
    } };
    instances.set(scope, instance);
    return instance;
}

/**
 * The list buttons (`.mk-table-top__actions`) share the wrapping filter row (`.mk-tablebar`). On the filter row they sit at its right
 * end; when they no longer fit they move down WHOLE and then line up with the filters on the left, so the rows below and above share
 * one edge. The bar gets `data-wrapped` while the group is on its own row (CSS does the alignment); recomputed on resize and when the
 * live filter swaps the group.
 */
export function initUiKitToolbarWrap(bar, deps = {}) {
    const win = deps.window ?? window;
    const update = () => {
        const group = bar.querySelector('.mk-table-top__actions');
        const field = bar.querySelector('.mk-search');
        if (!group || !field) return;
        const wrapped = group.getBoundingClientRect().top >= field.getBoundingClientRect().bottom - 1;
        if (wrapped) bar.setAttribute('data-wrapped', ''); else bar.removeAttribute('data-wrapped');
    };
    update();
    const observers = [];
    if (win.ResizeObserver) observers.push(new win.ResizeObserver(update));
    if (win.MutationObserver) observers.push(new win.MutationObserver(update));
    observers[0]?.observe(bar);
    observers[1]?.observe(bar, { childList: true, subtree: true });
    return { update, destroy: () => observers.forEach(observer => observer.disconnect()) };
}

if (typeof document !== 'undefined') {
    // A foldable filter bar puts its buttons on a row of their own (admin-ui-kit-filterbar.js).
    document.querySelectorAll('.lf-admin-ui .mk-tablebar:not(.mk-tablebar--fold)').forEach(bar => { if (bar.querySelector('.mk-table-top__actions')) initUiKitToolbarWrap(bar); });
    const initialize = () => document.querySelectorAll('.lf-admin-ui[data-ui-row-actions]').forEach(scope => initUiKitRowActions(scope));
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize, { once: true });
    else initialize();
}
