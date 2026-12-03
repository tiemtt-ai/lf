/**
 * Chấm bài (rà UI 2026-12-03): each question's score is saved without reloading the page, so what is typed in the other
 * questions stays. On success the page is read again and only the summary (score, Chờ chấm, Bài tiếp theo) and the
 * saved question (its status, button, history) are swapped in. A 422 shows its first error in that question's form;
 * any other refusal a toast. One save per form at a time.
 */
import { showUiToast } from './admin-ui-kit-controls.js';

const SUMMARY = '.ui-result-summary-section';

export function initAssessmentGrading(page, deps = {}) {
    const win = deps.window ?? window;
    if (!page || page.dataset.gradingReady) return;
    page.dataset.gradingReady = '1';

    const toast = (kind, text) => {
        const node = page.querySelector(kind === 'ok' ? '[data-ui-dialog-form-flash]' : '[data-ui-dialog-form-page-error]');
        if (node && text) showUiToast(node, text);
    };
    const firstError = payload => String(Object.values(payload?.errors ?? {}).flat()[0] ?? payload?.message ?? '');

    // The page as the server draws it now; only the summary and the saved question are taken from it.
    async function refresh(article) {
        let html;
        try {
            const response = await win.fetch(win.location.pathname + win.location.search, {
                headers: { Accept: 'text/html' }, credentials: 'same-origin',
            });
            if (!response.ok) throw new Error(String(response.status));
            html = await response.text();
        } catch (error) {
            win.location.reload();
            return;
        }
        const fresh = new win.DOMParser().parseFromString(html, 'text/html');
        const swap = selector => {
            const now = page.querySelector(selector);
            const next = fresh.querySelector(selector);
            if (!now || !next) return null;
            const node = win.document.importNode(next, true);
            now.replaceWith(node);
            return node;
        };
        swap(SUMMARY);
        const saved = article?.id ? swap('#' + win.CSS.escape(article.id)) : null;
        (saved?.querySelector('form.ui-result-grade [type=submit]') ?? saved)?.focus?.({ preventScroll: true });
    }

    page.addEventListener('submit', async event => {
        const form = event.target;
        if (!(form instanceof win.HTMLFormElement) || !form.matches('form.ui-result-grade')) return;
        event.preventDefault();
        if (form.dataset.busy) return;
        const article = form.closest('.ui-result-question');
        const error = form.querySelector('[data-grade-error]');
        const button = event.submitter ?? form.querySelector('[type=submit]');
        form.dataset.busy = '1';
        if (button) button.disabled = true;
        if (error) {
            error.hidden = true;
            error.textContent = '';
        }
        try {
            let response;
            try {
                response = await win.fetch(form.action, {
                    method: 'POST',
                    body: new win.FormData(form),
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
            } catch (failure) {
                toast('error', page.dataset.msgGradeError);
                return;
            }
            let payload = null;
            try { payload = await response.json(); } catch (failure) { payload = null; }
            if (!response.ok) {
                const expired = response.status === 419 || response.status === 401;
                const text = expired ? page.dataset.msgSessionExpired : (firstError(payload) || page.dataset.msgGradeError);
                if (response.status === 422 && error) {
                    error.textContent = text;
                    error.hidden = false;
                } else {
                    toast('error', text);
                }
                return;
            }
            await refresh(article);
            toast('ok', String(payload?.message ?? ''));
        } finally {
            delete form.dataset.busy;
            if (button?.isConnected) button.disabled = false;
        }
    });
}

const boot = () => initAssessmentGrading(document.getElementById('assessment-result-page'));
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot, { once: true });
else boot();
