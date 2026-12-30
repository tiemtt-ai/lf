// Tạo đề từ ảnh, PDF, DOCX (ADR-0046), the two screens of assessments/captures:
// - [data-capture-form]: photos (the page's camera, the phone's camera app, files) or one PDF / DOCX. Photos are turned the
//   right way up and made smaller here, can be moved, turned and removed, and go in the order shown.
// - [data-capture-show]: follows the reading, then the review: decisions are sent with fetch and the list is drawn again
//   by the server; a picture's frame is dragged on the page image.
import { showUiToast, followRedirect } from './admin-ui-kit-controls.js';

/** Long enough for small print and formulas on an A4 page, and about 1 MB a photo. */
export const LONG_EDGE = 2600;
/** Below this the text of a full page is usually not readable. */
export const SMALL_EDGE = 1400;

export const fitSize = (width, height, longEdge = LONG_EDGE) => {
    const scale = Math.min(1, longEdge / Math.max(width, height));
    return { width: Math.max(1, Math.round(width * scale)), height: Math.max(1, Math.round(height * scale)) };
};

/** The rectangle between two points of a w × h box, as shares of it, kept inside. */
export const boxBetween = (a, b, width, height) => {
    const share = (value, size) => Math.min(1, Math.max(0, value / size));
    const [x1, x2] = [share(a.x, width), share(b.x, width)].sort((p, q) => p - q);
    const [y1, y2] = [share(a.y, height), share(b.y, height)].sort((p, q) => p - q);
    return { x: x1, y: y1, w: x2 - x1, h: y2 - y1 };
};

/** Arrow keys move the frame, with Shift they change its size; it stays on the page. */
export const nudgeBox = (box, key, resize, step = 0.01) => {
    const dx = key === 'ArrowRight' ? step : key === 'ArrowLeft' ? -step : 0;
    const dy = key === 'ArrowDown' ? step : key === 'ArrowUp' ? -step : 0;
    const clamp = (value, low, high) => Math.min(high, Math.max(low, value));
    return resize
        ? { ...box, w: clamp(box.w + dx, 0.02, 1 - box.x), h: clamp(box.h + dy, 0.02, 1 - box.y) }
        : { ...box, x: clamp(box.x + dx, 0, 1 - box.w), y: clamp(box.y + dy, 0, 1 - box.h) };
};

const firstError = (payload) => {
    const list = payload?.errors ? Object.values(payload.errors)[0] : null;
    return String((Array.isArray(list) ? list[0] : list) ?? payload?.message ?? '');
};

const toJpeg = (source, width, height, quarterTurns = 0) => new Promise((resolve, reject) => {
    const size = fitSize(width, height);
    const turned = quarterTurns % 2 === 1;
    const canvas = document.createElement('canvas');
    canvas.width = turned ? size.height : size.width;
    canvas.height = turned ? size.width : size.height;
    const context = canvas.getContext('2d');
    context.fillStyle = '#fff';
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.translate(canvas.width / 2, canvas.height / 2);
    context.rotate(quarterTurns * Math.PI / 2);
    context.drawImage(source, -size.width / 2, -size.height / 2, size.width, size.height);
    canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('canvas'))), 'image/jpeg', 0.88);
});

function initForm(form) {
    const page = form.closest('.lf-admin-ui');
    const part = (name) => page.querySelector(`[data-capture-${name}]`);
    const all = (name) => [...page.querySelectorAll(`[data-capture-${name}]`)];
    const text = (name) => form.getAttribute(`data-${name}`) ?? '';
    const strip = part('strip');
    const title = form.elements.title;
    const maxPages = Number(text('max-pages'));
    const maxBytes = Number(text('max-mb')) * 1024 * 1024;
    let photos = [];
    let documentFile = null;
    let preparing = Promise.resolve();
    let sending = false;
    let sent = false;

    const fail = (message) => { part('error').textContent = message; };
    const suggestTitle = (name) => {
        if (title.value.trim() === '') title.value = (name || text('default-title')).slice(0, 200);
    };

    const draw = () => {
        strip.hidden = photos.length === 0;
        part('file').hidden = documentFile === null;
        part('file-name').textContent = documentFile?.name ?? '';
        strip.replaceChildren(...photos.map((photo, i) => {
            const node = part('thumb').content.firstElementChild.cloneNode(true);
            const label = text('label-page').replace(':number', String(i + 1));
            const image = node.querySelector('img');
            node.querySelector('[data-thumb-label]').textContent = label;
            node.querySelector('[data-thumb-small]').hidden = !photo.small;
            if (photo.url) { image.src = photo.url; image.alt = label; } else { image.hidden = true; }
            node.querySelectorAll('[data-thumb-action]').forEach((button) => {
                const action = button.dataset.thumbAction;
                button.disabled = (action === 'left' && i === 0) || (action === 'right' && i === photos.length - 1) || (action === 'rotate' && !photo.url);
                button.setAttribute('aria-label', `${button.dataset.tooltip}: ${label}`);
                button.addEventListener('click', () => act(action, i));
            });
            return node;
        }));
    };
    const setPhoto = (photo, blob) => {
        if (photo.url) URL.revokeObjectURL(photo.url);
        photo.blob = blob;
        photo.url = URL.createObjectURL(blob);
    };
    const act = async (action, i) => {
        const photo = photos[i];
        if (action === 'remove') {
            if (photo.url) URL.revokeObjectURL(photo.url);
            photos.splice(i, 1);
        } else if (action === 'rotate') {
            const bitmap = await createImageBitmap(photo.blob);
            setPhoto(photo, await toJpeg(bitmap, bitmap.width, bitmap.height, 1));
            bitmap.close();
        } else {
            photos.splice(i, 1);
            photos.splice(action === 'left' ? i - 1 : i + 1, 0, photo);
        }
        fail('');
        draw();
        const node = strip.children[Math.min(photos.length - 1, action === 'left' ? i - 1 : action === 'right' ? i + 1 : i)];
        (node?.querySelector(`[data-thumb-action="${action}"]:not(:disabled)`) ?? node?.querySelector('button:not(:disabled)'))?.focus();
    };
    const addPhotos = (files) => {
        fail('');
        documentFile = null;
        // One batch after the other, so the photos keep the order they were chosen in.
        preparing = preparing.then(async () => {
            for (const file of files) {
                if (photos.length >= maxPages) { fail(text('msg-too-many')); break; }
                const photo = { blob: file, name: file.name || 'photo.jpg', url: null, small: false };
                try {
                    const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
                    photo.small = Math.max(bitmap.width, bitmap.height) < SMALL_EDGE;
                    setPhoto(photo, await toJpeg(bitmap, bitmap.width, bitmap.height));
                    photo.name = `${photo.name.replace(/\.[^.]*$/, '')}.jpg`;
                    bitmap.close();
                } catch {
                    // This browser cannot show an iPhone HEIC photo; the server reads it. Anything else is not a photo.
                    if (!/\.(heic|heif)$/i.test(photo.name)) { fail(text('msg-unreadable').replace(':number', String(photos.length + 1))); continue; }
                }
                if (photo.blob.size > maxBytes) { fail(text('msg-too-large')); continue; }
                photos.push(photo);
            }
            if (photos.length > 0) suggestTitle('');
            draw();
        });
        return preparing;
    };
    const setDocument = (file) => {
        fail('');
        if (file.size > maxBytes) { fail(text('msg-too-large')); return; }
        photos.forEach((photo) => photo.url && URL.revokeObjectURL(photo.url));
        photos = [];
        documentFile = file;
        suggestTitle(file.name.replace(/\.[^.]*$/, ''));
        draw();
    };

    // Soạn câu mới asks what to make; Chép đề sends none of it.
    all('task').forEach((radio) => {
        const show = () => {
            if (!radio.checked) return;
            const making = radio.value === 'compose';
            part('make').hidden = !making;
            part('make').disabled = !making;
            part('submit-text').textContent = radio.dataset.submit;
        };
        radio.addEventListener('change', show);
        show();
    });

    for (const name of ['photos', 'native']) {
        part(name).addEventListener('change', (event) => { addPhotos([...event.target.files]); event.target.value = ''; });
    }
    part('document').addEventListener('change', (event) => {
        if (event.target.files[0]) setDocument(event.target.files[0]);
        event.target.value = '';
    });
    part('file-remove').addEventListener('click', () => { documentFile = null; draw(); });

    // The camera: the phone's own app where there is one, else the webcam in a popup.
    const dialog = part('camera-dialog');
    const video = part('video');
    let stream = null;
    const countText = () => { const node = part('camera-count'); node.textContent = photos.length ? node.dataset.text.replace(':count', String(photos.length)) : ''; };
    const stopCamera = () => { stream?.getTracks().forEach((track) => track.stop()); stream = null; video.srcObject = null; };
    part('camera').addEventListener('click', async () => {
        fail('');
        if (window.matchMedia('(pointer: coarse)').matches || !navigator.mediaDevices?.getUserMedia) { part('native').click(); return; }
        try {
            stream = await navigator.mediaDevices.getUserMedia({ audio: false, video: { facingMode: { ideal: 'environment' }, width: { ideal: 3840 }, height: { ideal: 2160 } } });
        } catch {
            fail(dialog.dataset.msgDenied);
            return;
        }
        video.srcObject = stream;
        countText();
        dialog.showModal();
    });
    dialog.addEventListener('close', stopCamera);
    dialog.querySelectorAll('[data-capture-camera-close]').forEach((button) => button.addEventListener('click', () => dialog.close()));
    part('shoot').addEventListener('click', async (event) => {
        if (!video.videoWidth) return;
        const button = event.currentTarget;
        button.disabled = true;
        const blob = await toJpeg(video, video.videoWidth, video.videoHeight).catch(() => null);
        if (blob) await addPhotos([new File([blob], `photo-${photos.length + 1}.jpg`, { type: 'image/jpeg' })]);
        button.disabled = photos.length >= maxPages;
        countText();
        button.focus();
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (sending) return;
        sending = true;
        const submit = part('submit');
        const progress = part('progress');
        const done = (message) => { sending = false; submit.disabled = false; progress.textContent = ''; fail(message); };
        submit.disabled = true;
        fail('');
        await preparing;
        if (photos.length === 0 && documentFile === null) { done(text('msg-no-files')); return; }
        if (title.value.trim() === '') { done(text('msg-no-title')); title.focus(); return; }
        const body = new FormData(form);
        if (documentFile) {
            body.append('document', documentFile, documentFile.name);
        } else {
            body.delete('from');
            body.delete('to');
            photos.forEach((photo) => body.append('photos[]', photo.blob, photo.name));
        }
        const request = new XMLHttpRequest();
        request.open('POST', form.action);
        request.setRequestHeader('Accept', 'application/json');
        request.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        request.upload.onprogress = ({ lengthComputable, loaded, total }) => {
            if (lengthComputable) progress.textContent = loaded < total ? text('msg-uploading').replace(':percent', String(Math.floor(loaded / total * 100))) : text('msg-processing');
        };
        request.onerror = () => done(text('msg-error'));
        request.onload = () => {
            let payload = null;
            try { payload = JSON.parse(request.responseText); } catch { payload = null; }
            if (request.status === 201 && payload?.redirect) { sent = true; window.location.assign(payload.redirect); return; }
            done([401, 419].includes(request.status) ? text('msg-session-expired') : (request.status === 422 && firstError(payload)) || text('msg-error'));
        };
        request.send(body);
    });
    window.addEventListener('beforeunload', (event) => {
        if (!sent && (photos.length > 0 || documentFile)) event.preventDefault();
    });
}

function initShow(page) {
    const all = (name) => [...page.querySelectorAll(`[data-capture-${name}]`)];
    const part = (name) => page.querySelector(`[data-capture-${name}]`);
    const toast = (kind, message) => {
        const node = page.querySelector(kind === 'danger' ? '[data-ui-dialog-form-page-error]' : '[data-ui-dialog-form-flash]');
        if (node && message) showUiToast(node, message);
    };
    const send = async (url, { method = 'POST', body = new FormData() } = {}) => {
        const options = { method, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } };
        if (method !== 'GET') {
            if (method !== 'POST') { body.append('_method', method); options.method = 'POST'; }
            body.set('_token', page.dataset.csrf);
            options.body = body;
        }
        const response = await fetch(url, options).catch(() => null);
        const payload = await response?.json().catch(() => null);
        if (response?.ok) return payload;
        throw new Error([401, 419].includes(response?.status) ? page.dataset.msgSessionExpired
            : ([409, 422].includes(response?.status) && firstError(payload)) || page.dataset.msgError);
    };

    // Forms that answer with where to go next: Thử lại, Tạo đề nháp.
    all('post').forEach((form) => form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const submit = form.querySelector('[type="submit"]');
        const error = form.querySelector('[data-capture-error]');
        if (submit.disabled) return;
        submit.disabled = true;
        error.textContent = '';
        try {
            followRedirect(window, (await send(form.action, { body: new FormData(form) })).redirect);
        } catch (problem) {
            error.textContent = problem.message;
            submit.disabled = false;
        }
    }));

    const running = ['queued', 'preparing', 'reading', 'checking'];
    const sheets = all('page');
    const waiting = () => sheets.some((sheet) => !sheet.querySelector('img').getAttribute('src'));
    const poll = async () => {
        const state = await send(page.dataset.statusUrl, { method: 'GET' }).catch(() => null);
        if (state && state.status !== page.dataset.status && !running.includes(state.status)) { window.location.reload(); return; }
        if (state) {
            page.dataset.status = state.status;
            all('step').forEach((step) => {
                step.classList.toggle('is-done', running.indexOf(step.dataset.captureStep) < running.indexOf(state.status));
                step.classList.toggle('is-now', step.dataset.captureStep === state.status);
            });
            state.pages.forEach((url, i) => {
                const image = sheets[i]?.querySelector('img');
                if (url && image && !image.getAttribute('src')) {
                    image.src = url;
                    image.hidden = false;
                    sheets[i].querySelector('[data-capture-page-wait]').hidden = true;
                }
            });
        }
        schedule();
    };
    const schedule = () => { if (running.includes(page.dataset.status) || waiting()) window.setTimeout(poll, 3000); };
    schedule();
    if (!part('items')) return;

    let current = 1;
    const showTab = (name) => {
        part('review').dataset.tab = name;
        all('tab').forEach((tab) => tab.setAttribute('aria-pressed', String(tab.dataset.captureTab === name)));
    };
    const showPage = (number) => {
        current = Math.min(sheets.length, Math.max(1, number));
        sheets.forEach((sheet) => { sheet.hidden = Number(sheet.dataset.capturePage) !== current; });
        const label = part('page-label');
        label.textContent = label.dataset.text.replace(':number', String(current));
        all('page-step').forEach((button) => { button.disabled = crop !== null || (Number(button.dataset.capturePageStep) < 0 ? current === 1 : current === sheets.length); });
    };

    // Chỉnh khung: draw a new frame on the page, or move the one there with the arrow keys.
    let crop = null;
    const drawCrop = () => {
        const { x, y, w, h } = crop.box;
        Object.assign(crop.node.style, { left: `${x * 100}%`, top: `${y * 100}%`, width: `${w * 100}%`, height: `${h * 100}%` });
    };
    const endCrop = () => {
        const opener = crop?.opener;
        crop?.stop.abort();
        crop?.node.remove();
        sheets.forEach((sheet) => sheet.classList.remove('is-cropping'));
        crop = null;
        part('crop').hidden = true;
        showPage(current);
        if (opener) { showTab('items'); opener.focus(); }
    };
    const startCrop = (opener) => {
        if (crop) endCrop();
        const index = Number(opener.dataset.captureFrame);
        const frame = JSON.parse(opener.closest('[data-capture-item]').dataset.figures)[index];
        const sheet = sheets[frame.page - 1];
        if (!sheet.querySelector('img').getAttribute('src')) return;
        const node = document.createElement('div');
        node.className = 'ui-capture-frame';
        node.tabIndex = 0;
        node.setAttribute('role', 'application');
        node.setAttribute('aria-label', part('crop').querySelector('span').textContent);
        const stop = new AbortController();
        crop = { opener, node, stop, box: { x: frame.x, y: frame.y, w: frame.w, h: frame.h } };
        sheet.append(node);
        sheet.classList.add('is-cropping');
        part('crop').hidden = false;
        showTab('pages');
        showPage(frame.page);
        drawCrop();
        node.focus();
        node.scrollIntoView({ block: 'center' });
        const listen = (name, handler) => sheet.addEventListener(name, handler, { signal: stop.signal });
        let from = null;
        let before = null;
        const at = (event) => { const area = sheet.getBoundingClientRect(); return { x: event.clientX - area.left, y: event.clientY - area.top, width: area.width, height: area.height }; };
        listen('pointerdown', (event) => { event.preventDefault(); sheet.setPointerCapture(event.pointerId); from = at(event); before = crop.box; node.focus({ preventScroll: true }); });
        listen('pointermove', (event) => {
            if (!from) return;
            const to = at(event);
            crop.box = boxBetween(from, to, to.width, to.height);
            drawCrop();
        });
        const release = () => {
            // A tap, not a drag: the frame stays.
            if (from && (crop.box.w < 0.02 || crop.box.h < 0.02)) { crop.box = before; drawCrop(); }
            from = null;
        };
        listen('pointerup', release);
        listen('pointercancel', release);
        listen('keydown', (event) => {
            if (event.key.startsWith('Arrow')) { event.preventDefault(); crop.box = nudgeBox(crop.box, event.key, event.shiftKey); drawCrop(); }
            if (event.key === 'Enter') { event.preventDefault(); part('crop-save').click(); }
            if (event.key === 'Escape') endCrop();
        });
    };

    const redraw = (payload) => {
        part('items').innerHTML = payload.items;
        part('bar').innerHTML = payload.bar;
        toast('success', payload.message);
    };
    let busy = false;
    const act = async (url, options) => {
        if (busy) return false;
        busy = true;
        page.setAttribute('aria-busy', 'true');
        try {
            redraw(await send(url, options));
            return true;
        } catch (problem) {
            toast('danger', problem.message);
            return false;
        } finally {
            busy = false;
            page.removeAttribute('aria-busy');
        }
    };
    const item = (id) => page.querySelector(`[data-capture-item="${id}"]`);
    /** After a decision the keyboard goes on to the next question that waits. */
    const focusNext = (id) => {
        const list = all('item');
        const at = list.findIndex((node) => node.dataset.captureItem === id);
        (list.slice(at + 1).find((node) => node.classList.contains('is-pending') && node.querySelector('[data-capture-action]')) ?? list[at])?.querySelector('button')?.focus({ preventScroll: true });
    };

    // Câu tương tự has no pages, so nothing to frame.
    part('crop-cancel')?.addEventListener('click', endCrop);
    part('crop-save')?.addEventListener('click', async () => {
        const { opener, box } = crop;
        const id = opener.closest('[data-capture-item]').dataset.captureItem;
        const body = new FormData();
        Object.entries(box).forEach(([key, value]) => body.append(key, value.toFixed(4)));
        if (await act(opener.dataset.url, { method: 'PUT', body })) {
            endCrop();
            item(id)?.querySelector('[data-capture-frame]')?.focus();
            item(id)?.scrollIntoView({ block: 'nearest' });
        }
    });
    // The question form saved an accepted question: its status may have changed.
    page.addEventListener('ui-dialog-form-saved', () => act(page.dataset.reviewUrl, { method: 'GET' }));

    page.addEventListener('click', async (event) => {
        const on = (name) => event.target.closest(`[data-capture-${name}]`);
        let button;
        if ((button = on('page-step'))) {
            showPage(current + Number(button.dataset.capturePageStep));
        } else if ((button = on('goto'))) {
            if (!crop) { showPage(Number(button.dataset.captureGoto)); showTab('pages'); }
        } else if ((button = on('tab'))) {
            showTab(button.dataset.captureTab);
        } else if ((button = on('zoom'))) {
            const zoomed = part('view').classList.toggle('is-zoomed');
            button.setAttribute('aria-pressed', String(zoomed));
        } else if ((button = on('frame'))) {
            startCrop(button);
        } else if ((button = on('quiz-close'))) {
            part('quiz-dialog').close();
        } else if ((button = on('quiz-open'))) {
            const { confirmTitle: heading, confirmMessage: message, confirmLabel, capturePending: pending } = button.dataset;
            if (Number(pending) === 0 || await window.LFConfirm.open({ title: heading, message, confirmLabel, tone: 'primary', trigger: button })) {
                part('quiz-dialog').showModal();
                part('quiz-dialog').querySelector('[name="title"]').focus();
            }
        } else if ((button = on('action'))) {
            if (crop) endCrop();
            const id = button.closest('[data-capture-item]')?.dataset.captureItem;
            const body = new FormData();
            if (button.dataset.restore) body.append('restore', '1');
            if (button.dataset.draft) body.append('draft', '1');
            const edit = button.hasAttribute('data-capture-then-edit');
            if (await act(button.dataset.url, { body }) && id) {
                if (edit) item(id)?.querySelector('[data-capture-edit]')?.click(); else focusNext(id);
            }
        }
    });
    if (sheets.length > 0) showPage(1);
}

if (typeof document !== 'undefined') {
    document.querySelectorAll('[data-capture-form]').forEach(initForm);
    document.querySelectorAll('[data-capture-show]').forEach(initShow);
}
