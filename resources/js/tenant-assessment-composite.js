// A Bài thi tổ hợp in progress (ADR-0036 D5). The server keeps the clock: this page only counts down to the running
// stage's deadline and reloads once the server will have ended it (deadline + grace), so the next stage shows. During a
// break (ADR-0036 D5.9) it counts down the break instead and reloads as it ends, when the next stage starts.

import { clockLevel } from './tenant-exam-clock';

const root = document.querySelector('[data-exam-composite]');
const timer = root.querySelector('[data-exam-timer]');
const remaining = root.dataset.remaining;

if (timer && remaining !== '') {
    const deadline = Date.now() + Number(remaining) * 1000;
    const reloadAt = deadline + (Number(root.dataset.grace) + 2) * 1000;
    let reloading = false;
    const render = () => {
        const left = Math.max(0, Math.round((deadline - Date.now()) / 1000));
        const hours = Math.floor(left / 3600);
        const minutes = Math.floor((left % 3600) / 60);
        const seconds = String(left % 60).padStart(2, '0');
        timer.textContent = hours ? `${hours}:${String(minutes).padStart(2, '0')}:${seconds}` : `${String(minutes).padStart(2, '0')}:${seconds}`;
        // A break counting down (data-break) is no warning: the next stage simply starts.
        const level = root.dataset.break === undefined ? clockLevel(left, root.dataset.total) : null;
        timer.classList.toggle('is-caution', level === 'caution');
        timer.classList.toggle('is-warning', level === 'warning');
        if (left === 0) {
            root.querySelector('[data-exam-time-up]')?.removeAttribute('hidden');
        }
        if (Date.now() >= reloadAt && ! reloading) {
            reloading = true;
            window.location.reload();
        }
    };
    render();
    window.setInterval(render, 1000);
}

// Nộp chặng and Chọn đề cannot be undone: ask first, in the page's dialog (titled and confirmed with the button's label).
const dialog = root.querySelector('[data-exam-confirm]');
const accept = dialog.querySelector('[data-exam-confirm-accept]');
let pending = null;
root.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        const label = form.querySelector('button[type="submit"]').textContent.trim();
        dialog.querySelector('[data-exam-confirm-title]').textContent = label;
        dialog.querySelector('[data-exam-confirm-message]').textContent = form.dataset.confirm;
        accept.textContent = label;
        pending = form;
        dialog.showModal();
    });
});
dialog.querySelector('[data-exam-confirm-cancel]').addEventListener('click', () => dialog.close());
accept.addEventListener('click', () => {
    accept.disabled = true;
    dialog.close();
    // submit() skips the listener above, so the form goes as it is.
    pending.submit();
});

// An elective stage: exactly K quizzes, so the button waits for them.
root.querySelectorAll('form[data-choose]').forEach((form) => {
    const button = form.querySelector('button[type="submit"]');
    const want = Number(form.dataset.choose);
    const sync = () => {
        const picked = form.querySelectorAll('input[name="quiz_ids[]"]:checked').length;
        button.disabled = picked !== want;
        form.querySelectorAll('input[name="quiz_ids[]"]:not(:checked)').forEach((box) => { box.disabled = picked >= want; });
    };
    form.addEventListener('change', sync);
    sync();
});
