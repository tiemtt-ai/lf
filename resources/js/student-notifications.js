// Chuông thông báo trên site học viên (ADR-0037 D3): the unread count comes with the page and is asked again every
// 60 seconds while the tab is shown; opening the bell loads the latest rows; a row is opened through the server, which
// marks it read and says where it leads. Rows are built with textContent, never as HTML.

const ICONS = {
    open: '<path d="M9 4H6a2 2 0 0 0-2 2v14h16V6a2 2 0 0 0-2-2h-3"/><rect x="9" y="2" width="6" height="4" rx="1"/><path d="m8 13 3 3 5-6"/>',
    clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    bell: '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
};

export const POLL_MS = 60000;

export function countText(count) {
    return count > 99 ? '99+' : String(count);
}

export function installNotificationBell(root = document, win = window) {
    const bell = root.querySelector('[data-notification-bell]');
    if (!bell) {
        return null;
    }
    const doc = bell.ownerDocument;
    const summary = bell.querySelector('summary');
    const counter = bell.querySelector('[data-notification-count]');
    const list = bell.querySelector('[data-notification-list]');
    const readAll = bell.querySelector('[data-notification-read-all]');
    let seq = 0;

    const request = (url, method = 'GET') => win.fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(method === 'POST' ? { 'X-CSRF-TOKEN': bell.dataset.csrf } : {}),
        },
    }).then((response) => {
        if (!response.ok) {
            throw new Error(String(response.status));
        }
        return response.json();
    });

    const setUnread = (count) => {
        const unread = Math.max(0, Number(count) || 0);
        counter.hidden = unread === 0;
        counter.textContent = countText(unread);
        readAll.hidden = unread === 0;
        summary.setAttribute('aria-label', unread > 0 ? bell.dataset.unreadLabel.replace('__COUNT__', String(unread)) : bell.dataset.bellLabel);
    };

    const note = (text) => {
        const item = doc.createElement('li');
        item.className = 'sb2b-bell__note';
        item.textContent = text;
        list.replaceChildren(item);
    };

    const row = (notification) => {
        const item = doc.createElement('li');
        const button = doc.createElement('button');
        button.type = 'button';
        button.className = 'sb2b-bell__item' + (notification.read ? '' : ' is-unread');
        button.dataset.id = String(notification.id);
        const icon = doc.createElement('span');
        icon.className = 'sb2b-bell__item-icon';
        icon.setAttribute('aria-hidden', 'true');
        icon.innerHTML = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">${ICONS[notification.icon] ?? ICONS.bell}</svg>`;
        const body = doc.createElement('span');
        body.className = 'sb2b-bell__item-text';
        const text = doc.createElement('span');
        text.textContent = notification.text;
        const time = doc.createElement('time');
        time.className = 'sb2b-bell__item-time';
        time.dateTime = notification.at;
        time.textContent = notification.time;
        body.append(text, time);
        const dot = doc.createElement('span');
        dot.className = 'sb2b-bell__item-dot';
        dot.setAttribute('aria-hidden', 'true');
        button.append(icon, body, dot);
        item.append(button);
        return item;
    };

    const load = async () => {
        const mine = ++seq;
        note(bell.dataset.loading);
        try {
            const payload = await request(bell.dataset.listUrl);
            if (mine !== seq) {
                return;
            }
            setUnread(payload.unread);
            if (payload.items.length === 0) {
                note(bell.dataset.empty);
            } else {
                list.replaceChildren(...payload.items.map(row));
            }
        } catch {
            if (mine === seq) {
                note(bell.dataset.error);
            }
        }
    };

    bell.addEventListener('toggle', () => {
        if (bell.open) {
            load();
        }
    });

    list.addEventListener('click', async (event) => {
        const button = event.target.closest?.('button[data-id]');
        if (!button || button.disabled) {
            return;
        }
        button.disabled = true;
        try {
            const payload = await request(bell.dataset.openUrl.replace(/\/0\/open$/, `/${button.dataset.id}/open`), 'POST');
            button.classList.remove('is-unread');
            setUnread(payload.unread);
            if (payload.url) {
                bell.open = false;
                win.location.assign(payload.url);
            }
        } catch {
            note(bell.dataset.error);
        } finally {
            button.disabled = false;
        }
    });

    readAll.addEventListener('click', async () => {
        readAll.disabled = true;
        try {
            await request(bell.dataset.readAllUrl, 'POST');
            setUnread(0);
            list.querySelectorAll('.is-unread').forEach((item) => item.classList.remove('is-unread'));
        } catch {
            note(bell.dataset.error);
        } finally {
            readAll.disabled = false;
        }
    });

    const refresh = () => {
        if (doc.visibilityState !== 'visible') {
            return;
        }
        request(bell.dataset.countUrl).then((payload) => setUnread(payload.unread)).catch(() => {});
    };
    const timer = win.setInterval(refresh, POLL_MS);
    doc.addEventListener('visibilitychange', refresh);

    return { load, refresh, stop: () => win.clearInterval(timer) };
}
