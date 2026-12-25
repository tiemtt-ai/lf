// Ảnh đại diện on a profile page (ADR-0044). Đổi ảnh picks a file, checks its type and size here first (the server
// checks again), uploads it and reloads the page; Gỡ ảnh asks first. A click on the photo opens it full size in a
// dialog: ×, Esc or a click outside the photo closes it (D6). The tenant logo of the Organization page (ADR-0045) is
// the same kind of field: data-field names what the server expects, 'avatar' when absent.

export function avatarFileError(file, extensions, maxBytes) {
    const extension = String(file?.name || '').split('.').pop().toLowerCase();
    if (!file || !extensions.includes(extension)) {
        return 'type';
    }
    if (file.size > maxBytes) {
        return 'size';
    }
    return null;
}

function closeOnBackdrop(dialog) {
    dialog.addEventListener('click', (event) => {
        if (event.target !== dialog) {
            return;
        }
        const box = dialog.getBoundingClientRect();
        const inside = event.clientX >= box.left && event.clientX <= box.right
            && event.clientY >= box.top && event.clientY <= box.bottom;
        // The viewer has no padding: a click on the dialog itself is outside the photo.
        if (!inside || dialog.matches('[data-avatar-viewer]')) {
            dialog.close();
        }
    });
}

export function installAvatarEditor(root, win = window) {
    const controls = root.querySelector('[data-avatar-controls]');
    if (!controls || root.dataset.avatarReady) {
        return null;
    }
    root.dataset.avatarReady = '1';
    const data = controls.dataset;
    const field = data.field || 'avatar';
    const input = controls.querySelector('[data-avatar-input]');
    const status = controls.querySelector('[data-avatar-status]');
    const viewer = controls.querySelector('[data-avatar-viewer]');
    const confirm = controls.querySelector('[data-avatar-confirm]');
    const buttons = () => controls.querySelectorAll('[data-avatar-pick], [data-avatar-remove], [data-avatar-remove-confirm]');
    let busy = false;

    const say = (text, isError = false) => {
        status.textContent = text || '';
        status.hidden = !text;
        status.classList.toggle('is-error', isError);
    };
    const setBusy = (value) => {
        busy = value;
        buttons().forEach((button) => { button.disabled = value; });
        controls.setAttribute('aria-busy', String(value));
    };

    const send = async (url, method, body = null) => {
        setBusy(true);
        try {
            const response = await win.fetch(url, {
                method,
                body,
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': data.csrf },
            });
            if (response.ok) {
                win.location.reload();
                return;
            }
            const payload = await response.json().catch(() => ({}));
            const message = response.status === 413 ? data.errorSize : payload.errors?.[field]?.[0];
            say(message || data.errorGeneric, true);
        } catch (error) {
            say(data.errorGeneric, true);
        }
        setBusy(false);
    };

    controls.querySelector('[data-avatar-pick]')?.addEventListener('click', () => {
        if (!busy) {
            input.value = '';
            input.click();
        }
    });
    input.addEventListener('change', () => {
        const file = input.files?.[0];
        if (!file) {
            return;
        }
        const problem = avatarFileError(file, data.extensions.split(','), Number(data.maxBytes));
        if (problem) {
            say(problem === 'size' ? data.errorSize : data.errorType, true);
            return;
        }
        say(data.uploading);
        const body = new FormData();
        body.append(field, file);
        send(data.updateUrl, 'POST', body);
    });

    if (confirm) {
        closeOnBackdrop(confirm);
        controls.querySelector('[data-avatar-remove]')?.addEventListener('click', () => confirm.showModal());
        confirm.querySelector('[data-avatar-cancel]')?.addEventListener('click', () => confirm.close());
        confirm.querySelector('[data-avatar-remove-confirm]')?.addEventListener('click', () => {
            if (!busy) {
                send(data.destroyUrl, 'DELETE');
            }
        });
    }
    if (viewer) {
        closeOnBackdrop(viewer);
        viewer.querySelector('[data-avatar-close]')?.addEventListener('click', () => viewer.close());
        root.querySelector('[data-avatar-view]')?.addEventListener('click', () => viewer.showModal());
    }

    return { root };
}

export function installAvatarEditors(doc = document, win = window) {
    return [...doc.querySelectorAll('[data-avatar-editor]')].map((root) => installAvatarEditor(root, win)).filter(Boolean);
}
