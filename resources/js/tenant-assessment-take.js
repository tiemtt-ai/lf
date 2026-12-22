// Taking a Kiểm tra attempt (tenant website). The server is the authority: answers are saved per question as the
// student works, the timer counts down to the server deadline, and the form itself carries every answer on submit
// so nothing typed is lost if a background save failed.

import { clockLevel } from './tenant-exam-clock';

const root = document.querySelector('[data-exam-attempt]');
const form = document.getElementById('exam-form');
const labels = root.dataset;
// Xem thử (ADR-0036 Amendment 1.11, D12.4): the author tries the draft; nothing is ever sent, the page only answers
// for itself (no save, upload, check, listen count, leave or submit).
const previewMode = 'examPreview' in root.dataset;
const csrf = document.querySelector('meta[name="csrf-token"]')?.content
    || form.querySelector('input[name="_token"]')?.value || '';
const saveStatus = root.querySelector('[data-exam-save]');
// The count shows twice (the panel, and its bar on a small screen); the bar under it fills as it grows.
const answeredCounts = [...root.querySelectorAll('[data-exam-answered]')];
const progressBar = root.querySelector('[data-exam-progress]');
let submitting = false;
let failedSaves = 0;

// Files still on their way to the server (recordings, essay files), and recorders still recording: a submit waits for
// them, so a recording running at time-up is stopped and sent rather than lost. The server's grace after the deadline
// (assessment.deadline_grace_seconds, 30 s) is longer than the wait.
const FINISH_WAIT_MS = 15000;
const inFlight = new Set();
const finishers = new Set();
const track = (promise) => {
    inFlight.add(promise);
    promise.finally(() => inFlight.delete(promise));
    return promise;
};
const finishWork = () => Promise.race([
    Promise.allSettled([...[...finishers].map((finish) => finish()), ...inFlight]),
    new Promise((resolve) => { window.setTimeout(resolve, FINISH_WAIT_MS); }),
]);

const setStatus = (text, isError = false) => {
    saveStatus.textContent = text;
    saveStatus.classList.toggle('is-error', isError);
};

const leaveFor = (url) => {
    submitting = true;
    window.location.assign(url);
};

const markAnswered = (question, answered) => {
    question.dataset.answered = answered ? '1' : '0';
    const check = question.querySelector('[data-check]');
    if (check) check.disabled = ! answered;
    root.querySelector(`[data-nav="${question.dataset.question}"]`)?.classList.toggle('is-answered', answered);
    const done = root.querySelectorAll('[data-question][data-answered="1"]').length;
    const total = root.querySelectorAll('[data-question]').length;
    answeredCounts.forEach((count) => { count.textContent = String(done); });
    if (progressBar) progressBar.style.width = `${total ? Math.round((done * 1000) / total) / 10 : 0}%`;
};

// How a checked question went, on its box in the question list: right, partly right or waiting, wrong.
const VERDICT_CLASSES = { right: 'is-right', partial: 'is-pending', pending: 'is-pending', wrong: 'is-wrong' };
const markVerdict = (question, verdict) => {
    const item = root.querySelector(`[data-nav="${question.dataset.question}"]`);
    if (! item || ! VERDICT_CLASSES[verdict]) return;
    item.classList.remove('is-right', 'is-pending', 'is-wrong');
    item.classList.add(VERDICT_CLASSES[verdict]);
    const label = labels[`labelNav${verdict[0].toUpperCase()}${verdict.slice(1)}`];
    if (label) item.title = label.replace(':number', item.textContent.trim());
};

// A part-by-part answer (ADR-0036 D8): fields named answers[id][response][key] give a map, answers[id][response][]
// a list in order (Sắp xếp). Disabled fields and unchecked radios are not part of it.
const structured = (question) => {
    const prefix = `answers[${question.dataset.question}][response]`;
    const map = {};
    let list = null;
    question.querySelectorAll('input[name], select[name]').forEach((field) => {
        if (! field.name.startsWith(prefix) || field.disabled || (field.type === 'radio' && ! field.checked)) return;
        const rest = field.name.slice(prefix.length);
        if (rest === '[]') {
            (list ??= []).push(Number(field.value));
        } else if (field.value.trim() !== '') {
            map[rest.slice(1, -1)] = field.value;
        }
    });
    const response = list ?? map;
    return { response, answered: list ? list.length > 0 : Object.keys(map).length > 0 };
};

const payload = (question) => {
    // data-answer: how the type is answered (option, text, audio, structured), from the question type registry.
    if (question.dataset.answer === 'structured') {
        const { response, answered } = structured(question);
        return { body: { question: Number(question.dataset.question), response }, answered };
    }
    if (question.dataset.answer === 'option') {
        const keys = [...question.querySelectorAll('input:checked')].map((input) => Number(input.value));
        return { body: { question: Number(question.dataset.question), option_keys: keys }, answered: keys.length > 0 };
    }
    const text = question.querySelector('input[type="text"], textarea')?.value ?? '';
    // An essay may be answered with files only (ADR-0027 D5).
    const files = Number(question.dataset.fileCount || 0);
    return { body: { question: Number(question.dataset.question), text }, answered: text.trim() !== '' || files > 0 };
};

// One save in flight per question; a newer change waits and is sent after it.
const queues = new Map();

const send = async (question) => {
    if (previewMode) {
        markAnswered(question, payload(question).answered);
        return;
    }
    const state = queues.get(question) || { running: false, again: false };
    queues.set(question, state);
    if (state.running) {
        state.again = true;
        return;
    }
    state.running = true;
    const { body, answered } = payload(question);
    setStatus(labels.labelSaving);

    try {
        const response = await fetch(labels.saveUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify(body),
        });
        const data = await response.json().catch(() => ({}));
        if (response.status === 409 && data.redirect) {
            leaveFor(data.redirect);
            return;
        }
        if (! response.ok) throw new Error(String(response.status));
        failedSaves = Math.max(0, failedSaves - 1);
        // What this page now knows is saved: submitting sends again only what changes after this.
        const saved = question.querySelector('[data-answer-saved]');
        if (saved && data.fingerprint) saved.value = data.fingerprint;
        // Cộng giờ (ADR-0036 Amendment 1.15, D4.16.2): the deadline may have moved on the server.
        if (typeof data.remaining === 'number') moveDeadline(data.remaining);
        markAnswered(question, answered);
        setStatus(labels.labelSaved.replace(':time', data.saved_at || ''));
    } catch {
        failedSaves += 1;
        setStatus(labels.labelSaveFailed, true);
    } finally {
        state.running = false;
        if (state.again) {
            state.again = false;
            send(question);
        }
    }
};

const timers = new Map();
const later = (question, delay = 900) => {
    window.clearTimeout(timers.get(question));
    timers.set(question, window.setTimeout(() => send(question), delay));
};

// Nối cặp: a right-hand item serves one left-hand item (items with the same text, as many as there are). Picking one
// already matched moves it here and empties the row it was on, and says so: the server keeps only one of the two.
const settleMatch = (select) => {
    const match = select.closest('[data-match]');
    if (! match) return;
    const note = match.parentElement.querySelector('[data-match-note]');
    if (note) note.textContent = '';
    const picked = select.selectedOptions[0];
    const same = picked?.dataset.same;
    if (! same) return;
    const holders = [...match.querySelectorAll('select')].filter((other) => other !== select && other.selectedOptions[0]?.dataset.same === same);
    const available = [...select.options].filter((option) => option.dataset.same === same).length;
    if (holders.length < available) return;
    const left = holders.find((other) => other.value === select.value) ?? holders[0];
    left.value = '';
    if (note) {
        note.textContent = (labels.labelMatchMoved || '')
            .replace(':item', () => picked.textContent.trim())
            .replace(':to', select.closest('[data-match-row]').dataset.matchRow)
            .replace(':from', left.closest('[data-match-row]').dataset.matchRow);
    }
};

form.addEventListener('change', (event) => {
    const question = event.target.closest('[data-question]');
    if (! question || event.target.matches('[data-record-file], [data-files-input]')) return;
    if (event.target.matches('select')) settleMatch(event.target);
    if (event.target.matches('input[type="radio"], input[type="checkbox"]')) {
        send(question);
    } else {
        later(question, 0);
    }
});

// Sắp xếp: an item moves one place up or down; from then on the order is the answer.
form.addEventListener('click', (event) => {
    const button = event.target.closest('[data-order-move]');
    if (! button) return;
    event.preventDefault();
    const item = button.closest('[data-order-item]');
    const list = item?.closest('[data-order-list]');
    const other = button.dataset.orderMove === 'up' ? item?.previousElementSibling : item?.nextElementSibling;
    if (! other) return;
    if (button.dataset.orderMove === 'up') other.before(item); else other.after(item);
    button.focus();
    list.querySelectorAll('input[type="hidden"]').forEach((input) => { input.disabled = false; });
    list.querySelector('input[type="hidden"]').dispatchEvent(new Event('change', { bubbles: true }));
});

form.addEventListener('input', (event) => {
    const question = event.target.closest('[data-question]');
    if (question && event.target.matches('input[type="text"], textarea')) {
        later(question);
    }
});

// ---- Speaking: record in the browser (or pick a file), uploaded as soon as it is ready. ----

// Returns true once the question has its recording (a refused second one under Chỉ ghi âm một lần too), false when
// sending failed and may be tried again, null when the file can never be sent (too large).
const uploadRecording = (question, blob, filename) => track(sendRecording(question, blob, filename));

const sendRecording = async (question, blob, filename) => {
    const recorder = question.querySelector('[data-recorder]');
    const status = recorder.querySelector('[data-record-status]');
    if (previewMode) {
        status.textContent = labels.labelRecorded;
        markAnswered(question, true);
        return true;
    }
    if (blob.size > Number(labels.uploadLimit || 0) && Number(labels.uploadLimit) > 0) {
        status.textContent = labels.labelTooLarge;
        return null;
    }
    status.textContent = labels.labelUploading;
    const data = new FormData();
    data.append('recording', blob, filename);

    try {
        const response = await fetch(labels.recordUrl.replace('__QUESTION__', question.dataset.question), {
            method: 'POST',
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            body: data,
        });
        const result = await response.json().catch(() => ({}));
        if (response.status === 409 && result.redirect) {
            leaveFor(result.redirect);
            return true;
        }
        if (response.status === 422 && result.errors?.recording) {
            status.textContent = result.errors.recording[0];
            markAnswered(question, true);
            return true;
        }
        if (! response.ok) throw new Error(Object.values(result.errors || {}).flat()[0] || result.message || '');
        status.textContent = labels.labelRecorded;
        markAnswered(question, true);
        setStatus(labels.labelSaved.replace(':time', result.saved_at || ''));
        return true;
    } catch (error) {
        status.textContent = error.message ? `${labels.labelUploadFailed} ${error.message}` : labels.labelUploadFailed;
        return false;
    }
};

const extensionFor = (type) => {
    if (type.includes('mp4') || type.includes('aac')) return 'm4a';
    if (type.includes('ogg')) return 'ogg';
    return 'webm';
};

const clockText = (seconds) => `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;

root.querySelectorAll('[data-recorder]').forEach((recorder) => {
    const question = recorder.closest('[data-question]');
    const start = recorder.querySelector('[data-record-start]');
    const now = recorder.querySelector('[data-record-now]');
    const stop = recorder.querySelector('[data-record-stop]');
    const retry = recorder.querySelector('[data-record-retry]');
    const clock = recorder.querySelector('[data-record-time]');
    const preview = recorder.querySelector('[data-record-preview]');
    const status = recorder.querySelector('[data-record-status]');
    const file = recorder.querySelector('[data-record-file]');
    const level = recorder.querySelector('[data-record-level]');
    const quiet = recorder.querySelector('[data-record-quiet]');
    // Thời gian ghi âm tối đa (ADR-0036 D10.4): the clock counts down and the recording stops and is saved at zero.
    const maxSeconds = Number(recorder.dataset.recordMax || 0);
    // Chỉ ghi âm một lần (Amendment 1.3, D10.8): after one recording there is nothing to start again.
    const once = recorder.hasAttribute('data-record-once');
    // Thời gian chuẩn bị (D10.9): "Bắt đầu" asks for the microphone, then counts down and records by itself.
    let prepareLeft = recorder.dataset.prepareLeft === undefined ? null : Number(recorder.dataset.prepareLeft);
    let toPrepare = recorder.hasAttribute('data-prepare');
    const canRecord = Boolean(navigator.mediaDevices?.getUserMedia) && typeof window.MediaRecorder !== 'undefined';
    let media = null;
    let tick = null;
    let countdown = null;
    let pending = null;
    let saving = null;

    // At submit: a recording still running is stopped, and its upload awaited.
    finishers.add(async () => {
        if (media?.state === 'recording') {
            await new Promise((resolve) => {
                media.addEventListener('stop', resolve, { once: true });
                media.stop();
            });
        }
        await saving;
    });

    // Mức âm (rà Kiểm tra 2026-12-05): a bar follows the microphone while recording; no sound in the first 5 seconds
    // (a muted or wrong microphone) shows a warning, which stays after the recording so it can be done again. Returns
    // what stops it. Without Web Audio, or while the audio context is not running, nothing is drawn or warned.
    let unlisten = () => {};
    const listen = (stream) => {
        const Context = window.AudioContext || window.webkitAudioContext;
        if (! Context || ! level || ! quiet) return () => {};
        const context = new Context();
        context.resume?.().catch(() => {});
        const analyser = context.createAnalyser();
        analyser.fftSize = 512;
        context.createMediaStreamSource(stream).connect(analyser);
        const samples = new Uint8Array(analyser.fftSize);
        const bar = level.firstElementChild;
        const began = Date.now();
        let heard = false;
        let frame = null;
        level.hidden = false;
        quiet.hidden = true;
        const draw = () => {
            if (context.state === 'running') {
                analyser.getByteTimeDomainData(samples);
                let peak = 0;
                for (const value of samples) peak = Math.max(peak, Math.abs(value - 128));
                const amount = Math.min(1, peak / 64);
                bar.style.transform = `scaleX(${amount})`;
                if (amount > 0.05) {
                    heard = true;
                    quiet.hidden = true;
                } else if (! heard && Date.now() - began >= 5000) {
                    quiet.hidden = false;
                }
            }
            frame = window.requestAnimationFrame(draw);
        };
        draw();

        return () => {
            window.cancelAnimationFrame(frame);
            context.close().catch(() => {});
            level.hidden = true;
        };
    };

    const microphone = async () => {
        try {
            return await navigator.mediaDevices.getUserMedia({ audio: true });
        } catch {
            status.textContent = labels.labelMicError;
            return null;
        }
    };

    const showStart = () => {
        start.textContent = start.dataset.labelRecord;
        start.hidden = once && question.dataset.answered === '1';
    };

    const save = async (blob, filename) => {
        retry.hidden = true;
        const saved = await uploadRecording(question, blob, filename);
        // A recording that did not reach the server is kept: with one recording only, it is sent again, never redone.
        pending = saved === false && once ? { blob, filename } : null;
        retry.hidden = pending === null;
        if (once) start.hidden = saved === true || pending !== null;
        if (! once && saved) start.textContent = start.dataset.labelAgain;
    };

    const record = (stream) => {
        toPrepare = false;
        window.clearInterval(countdown);
        now.hidden = true;
        const chunks = [];
        media = new MediaRecorder(stream);
        media.addEventListener('dataavailable', (event) => { if (event.data.size) chunks.push(event.data); });
        media.addEventListener('stop', () => {
            unlisten();
            stream.getTracks().forEach((track) => track.stop());
            window.clearInterval(tick);
            clock.hidden = true;
            stop.hidden = true;
            if (! once) showStart();
            const type = media.mimeType || 'audio/webm';
            const blob = new Blob(chunks, { type });
            preview.src = URL.createObjectURL(blob);
            preview.hidden = false;
            saving = save(blob, `recording.${extensionFor(type)}`);
        });
        media.start();
        unlisten = listen(stream);
        const began = Date.now();
        clock.textContent = maxSeconds ? labels.labelRecordLeft.replace(':time', clockText(maxSeconds)) : '0:00';
        clock.hidden = false;
        tick = window.setInterval(() => {
            const seconds = Math.floor((Date.now() - began) / 1000);
            if (maxSeconds) {
                clock.textContent = labels.labelRecordLeft.replace(':time', clockText(Math.max(0, maxSeconds - seconds)));
                if (seconds >= maxSeconds && media?.state === 'recording') media.stop();
            } else {
                clock.textContent = clockText(seconds);
            }
        }, 250);
        start.hidden = true;
        stop.hidden = false;
        status.textContent = labels.labelRecording;
        stop.focus();
    };

    // Counts down what is left to prepare; at zero (or "Nói ngay") the recording starts. Without a microphone stream
    // yet (the page was reloaded), it is asked for then; refused, the student presses Ghi âm.
    const prepare = (seconds, stream) => {
        let live = stream;
        const ends = Date.now() + seconds * 1000;
        const go = async () => {
            window.clearInterval(countdown);
            toPrepare = false;
            now.hidden = true;
            live ??= await microphone();
            if (live) {
                record(live);
            } else {
                clock.hidden = true;
                showStart();
            }
        };
        start.hidden = true;
        now.hidden = false;
        clock.hidden = false;
        status.textContent = labels.labelPreparing;
        const show = () => {
            const left = Math.max(0, Math.ceil((ends - Date.now()) / 1000));
            clock.textContent = labels.labelPrepareLeft.replace(':time', clockText(left));
            if (left === 0) go();
        };
        now.onclick = go;
        show();
        countdown = window.setInterval(show, 250);
    };

    if (! canRecord) {
        start.hidden = true;
    } else if (toPrepare && prepareLeft !== null && prepareLeft > 0) {
        prepare(prepareLeft, null);
    }

    start.addEventListener('click', async () => {
        const stream = await microphone();
        if (! stream) return;
        if (! toPrepare) {
            record(stream);
            return;
        }
        // The server keeps the first "Bắt đầu" and says what is left of it; a preview counts the whole time itself.
        if (previewMode) {
            prepare(Number(recorder.dataset.prepare || 0), stream);
            return;
        }
        try {
            const response = await fetch(labels.prepareUrl.replace('__QUESTION__', question.dataset.question), {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            });
            const result = await response.json().catch(() => ({}));
            if (response.status === 409 && result.redirect) {
                stream.getTracks().forEach((track) => track.stop());
                leaveFor(result.redirect);
                return;
            }
            if (! response.ok) throw new Error(result.message || '');
            prepareLeft = Number(result.left || 0);
        } catch {
            stream.getTracks().forEach((track) => track.stop());
            status.textContent = labels.labelSaveFailed;
            return;
        }
        if (prepareLeft > 0) {
            prepare(prepareLeft, stream);
        } else {
            record(stream);
        }
    });

    stop.addEventListener('click', () => media?.state === 'recording' && media.stop());

    retry.addEventListener('click', () => pending && save(pending.blob, pending.filename));

    file?.addEventListener('change', () => {
        const picked = file.files?.[0];
        if (! picked) return;
        preview.src = URL.createObjectURL(picked);
        preview.hidden = false;
        uploadRecording(question, picked, picked.name).then((saved) => {
            if (saved) start.textContent = start.dataset.labelAgain;
        });
        file.value = '';
    });
});

// ---- Essay files (ADR-0027 D5): each picked file is uploaded at once; the server's list is what the page shows. ----

const FILE_TYPES = /\.(jpe?g|png|webp|heic|heif|pdf|docx)$/i;
const CHECK_DELAY_MS = 2000;
const CHECK_TRIES = 30;

root.querySelectorAll('[data-files]').forEach((box) => {
    const question = box.closest('[data-question]');
    const list = box.querySelector('[data-files-list]');
    const input = box.querySelector('[data-files-input]');
    const pick = box.querySelector('[data-files-pick]');
    const count = box.querySelector('[data-files-count]');
    const status = box.querySelector('[data-files-status]');
    const max = Number(box.dataset.filesMax || 3);
    const url = (labels.filesUrl || '').replace('__QUESTION__', question.dataset.question);
    let files = [];
    try {
        files = JSON.parse(box.dataset.filesInitial || '[]');
    } catch {
        files = [];
    }

    const say = (text, isError = false) => {
        status.textContent = text;
        status.classList.toggle('is-error', isError);
    };

    const render = () => {
        list.replaceChildren(...files.map((file) => {
            const item = document.createElement('li');
            item.className = 'lf-exam-file';
            const thumb = document.createElement('span');
            thumb.className = 'lf-exam-file__thumb';
            thumb.setAttribute('aria-hidden', 'true');
            if (file.kind === 'image' && file.url) {
                const image = document.createElement('img');
                image.src = file.url;
                image.alt = '';
                thumb.append(image);
            } else {
                thumb.textContent = (file.name.split('.').pop() || '').slice(0, 4);
            }
            const name = document.createElement(file.url ? 'a' : 'span');
            name.className = 'lf-exam-file__name';
            name.textContent = file.name;
            if (file.url) {
                name.href = file.url;
                name.target = '_blank';
                name.rel = 'noopener';
            }
            item.append(thumb, name);
            if (! file.url) {
                const note = document.createElement('span');
                note.className = 'lf-exam-file__note';
                note.textContent = labels.labelFilesChecking;
                item.append(note);
            }
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'lf-exam-file__remove';
            remove.textContent = labels.labelFilesRemove;
            remove.setAttribute('aria-label', labels.labelFilesRemoveLabel.replace(':name', file.name));
            remove.addEventListener('click', () => removeFile(file, remove));
            item.append(remove);
            return item;
        }));
        count.textContent = labels.labelFilesCount.replace(':count', String(files.length));
        const full = files.length >= max;
        input.disabled = full;
        pick.classList.toggle('is-disabled', full);
        question.dataset.fileCount = String(files.length);
        markAnswered(question, payload(question).answered);
        watchChecking();
    };

    // A new upload has no link until its virus scan is done: ask for the list again for a while.
    let checkTimer = null;
    let checkTries = 0;
    const watchChecking = () => {
        clearTimeout(checkTimer);
        if (! files.some((file) => ! file.url)) {
            checkTries = 0;
            return;
        }
        if (checkTries >= CHECK_TRIES) return;
        checkTries += 1;
        checkTimer = setTimeout(async () => {
            try {
                const result = await request(url, 'GET');
                if (! result) return;
                files = result.files || [];
                render();
            } catch {
                // Leave the note; a reload shows the file once it is ready.
            }
        }, CHECK_DELAY_MS);
    };

    const request = (target, method, body) => (method === 'GET' ? send(target, method, body) : track(send(target, method, body)));

    const send = async (target, method, body) => {
        const response = await fetch(target, {
            method,
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            body,
        });
        const result = await response.json().catch(() => ({}));
        if (response.status === 409 && result.redirect) {
            leaveFor(result.redirect);
            return null;
        }
        if (! response.ok) throw new Error(Object.values(result.errors || {}).flat()[0] || result.message || '');
        return result;
    };

    const upload = async (file) => {
        if (! FILE_TYPES.test(file.name)) {
            say(labels.labelFilesWrongType, true);
            return false;
        }
        if (Number(labels.uploadLimit) > 0 && file.size > Number(labels.uploadLimit)) {
            say(labels.labelTooLarge, true);
            return false;
        }
        say(labels.labelUploading);
        const data = new FormData();
        data.append('file', file, file.name);
        const result = await request(url, 'POST', data);
        if (! result) return false;
        files = result.files || [];
        render();
        say(labels.labelFilesSaved);
        setStatus(labels.labelSaved.replace(':time', result.saved_at || ''));
        return true;
    };

    const removeFile = async (file, button) => {
        button.disabled = true;
        try {
            const result = await request(`${url}/${file.id}`, 'DELETE');
            if (! result) return;
            files = result.files || [];
            render();
            say(labels.labelFilesRemoved);
            input.focus();
        } catch (error) {
            button.disabled = false;
            say(error.message ? `${labels.labelUploadFailed} ${error.message}` : labels.labelUploadFailed, true);
        }
    };

    input.addEventListener('change', async () => {
        const picked = [...(input.files || [])];
        input.value = '';
        if (previewMode) return;
        const room = Math.max(0, max - files.length);
        let ok = true;
        for (const file of picked.slice(0, room)) {
            try {
                ok = await upload(file);
            } catch (error) {
                ok = false;
                say(error.message ? `${labels.labelUploadFailed} ${error.message}` : labels.labelUploadFailed, true);
            }
            if (! ok) break;
        }
        // Files past the limit are not sent; say so last so the message stays.
        if (ok && picked.length > room) {
            say(labels.labelFilesFull, true);
        }
    });

    render();
});

// ---- Timer: counts down to the server deadline; at zero the form is submitted with what is on the page. ----

const timer = root.querySelector('[data-exam-timer]');
let deadline = timer && labels.remaining !== '' ? Date.now() + Number(labels.remaining) * 1000 : null;
function moveDeadline(seconds) {
    if (deadline !== null) deadline = Date.now() + seconds * 1000;
}
if (deadline !== null) {
    const render = () => {
        const left = Math.max(0, Math.round((deadline - Date.now()) / 1000));
        const hours = Math.floor(left / 3600);
        const minutes = Math.floor((left % 3600) / 60);
        const seconds = String(left % 60).padStart(2, '0');
        timer.textContent = hours ? `${hours}:${String(minutes).padStart(2, '0')}:${seconds}` : `${String(minutes).padStart(2, '0')}:${seconds}`;
        // Two steps (rà UI 2026-12-16): orange, then red with "Sắp hết giờ".
        const level = clockLevel(left, labels.total);
        timer.classList.toggle('is-caution', level === 'caution');
        timer.classList.toggle('is-warning', level === 'warning');
        if (left === 0 && ! submitting) {
            submitting = true;
            setStatus(labels.labelTimeUp, true);
            // Tells the server the clock ran out: if the deadline was moved meanwhile, the attempt goes on (D4.16.2).
            const timeUp = document.createElement('input');
            timeUp.type = 'hidden';
            timeUp.name = 'time_up';
            timeUp.value = '1';
            form.append(timeUp);
            finishWork().then(() => form.submit());
        }
    };
    render();
    window.setInterval(render, 1000);
}

// ---- Media links expire (ADR-0025 Amendment 1.3, D10b): when an image, audio or video fails, fetch fresh links
// once and resume where the student was. A second failure of the same file within a minute is left as it is. ----

let refreshing = null;
const refreshedAt = new Map();

const freshUrls = () => {
    refreshing ??= fetch(labels.mediaUrl, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then(async (response) => {
            const data = await response.json().catch(() => ({}));
            if (response.status === 409 && data.redirect) leaveFor(data.redirect);
            return response.ok ? (data.urls || {}) : {};
        })
        .catch(() => ({}))
        .finally(() => { window.setTimeout(() => { refreshing = null; }, 0); });
    return refreshing;
};

root.addEventListener('error', async (event) => {
    const element = event.target;
    if (! (element instanceof HTMLElement) || ! element.matches('[data-exam-media]') || ! labels.mediaUrl) return;
    const id = element.dataset.examMedia;
    if (Date.now() - (refreshedAt.get(id) || 0) < 60000) return;
    refreshedAt.set(id, Date.now());

    const url = (await freshUrls())[id];
    if (! url) return;
    const playable = element instanceof HTMLMediaElement;
    const position = playable ? element.currentTime : 0;
    const wasPlaying = playable && ! element.paused;
    element.src = url;
    if (playable) {
        // Coming back to where it was is not skipping through a limited audio.
        element.dataset.restoring = '1';
        element.addEventListener('loadedmetadata', () => {
            if (position > 0) element.currentTime = position;
            window.setTimeout(() => { delete element.dataset.restoring; }, 500);
            if (wasPlaying) element.play().catch(() => {});
        }, { once: true });
        element.load();
    }
}, true);

// ---- Luyện tập (ADR-0036 D10.5): "Kiểm tra" grades one question at once; its result replaces the answer fields. ----

form.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-check]');
    if (! button) return;
    event.preventDefault();
    const question = button.closest('[data-question]');
    const status = question.querySelector('[data-check-status]');
    window.clearTimeout(timers.get(question));
    button.disabled = true;
    status.textContent = '';
    try {
        const response = await fetch(labels.checkUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify(payload(question).body),
        });
        const data = await response.json().catch(() => ({}));
        if (response.status === 409 && data.redirect) {
            leaveFor(data.redirect);
            return;
        }
        if (! response.ok || ! data.html) throw new Error(Object.values(data.errors || {}).flat()[0] || '');
        const place = document.createElement('div');
        place.innerHTML = data.html;
        question.querySelector('[data-answer-fields]')?.remove();
        button.closest('.lf-exam-check')?.replaceWith(...place.childNodes);
        markAnswered(question, true);
        markVerdict(question, data.verdict);
        setStatus(labels.labelSaved.replace(':time', data.saved_at || ''));
        question.querySelector('[data-checked] [role="status"]')?.focus?.();
    } catch (error) {
        button.disabled = false;
        status.textContent = error.message || labels.labelCheckFailed;
    }
});

// ---- Số lần nghe (ADR-0036 D10.1): each play from the start is asked of the server, which counts it; pausing and
// going on is the same play. A limited audio cannot be skipped through. ----

const listenLeft = (id, left) => {
    root.querySelectorAll(`[data-listen="${id}"]`).forEach((box) => {
        const note = box.querySelector('[data-listen-left]');
        note.dataset.listenLeft = String(left);
        note.textContent = left > 0 ? labels.labelListenLeft.replace(':count', String(left)) : labels.labelListenNone;
        const audio = box.querySelector('audio');
        if (left === 0 && audio.paused) audio.dataset.listenSpent = '';
    });
};

root.querySelectorAll('[data-listen] audio').forEach((audio) => {
    const id = audio.closest('[data-listen]').dataset.listen;
    let granted = false;
    let asking = false;
    let lastTime = 0;

    audio.addEventListener('play', async () => {
        if (granted) return;
        audio.pause();
        if (asking || 'listenSpent' in audio.dataset) return;
        asking = true;
        try {
            const response = await fetch(labels.playUrl.replace('__MEDIA__', id), {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            });
            const data = await response.json().catch(() => ({}));
            if (response.status === 409 && data.redirect) {
                leaveFor(data.redirect);
                return;
            }
            if (! response.ok) {
                listenLeft(id, 0);
                return;
            }
            granted = true;
            audio.currentTime = 0;
            lastTime = 0;
            if (data.left !== null && data.left !== undefined) listenLeft(id, Number(data.left));
            audio.play().catch(() => {});
        } catch {
            // Offline: nothing was counted, the next press asks again.
        } finally {
            asking = false;
        }
    });
    audio.addEventListener('timeupdate', () => {
        if (! audio.seeking) lastTime = audio.currentTime;
    });
    audio.addEventListener('seeking', () => {
        if (audio.dataset.restoring || Math.abs(audio.currentTime - lastTime) < 1) return;
        audio.currentTime = lastTime;
    });
    audio.addEventListener('ended', () => {
        granted = false;
        lastTime = 0;
        audio.currentTime = 0;
        const left = Number(audio.closest('[data-listen]').querySelector('[data-listen-left]').dataset.listenLeft);
        if (left === 0) audio.dataset.listenSpent = '';
    });
});

// ---- Giới hạn độ dài (ADR-0036 D10.3): the count as the server counts it, and a note when short or long. ----

const lengthOf = (text, unit) => {
    const trimmed = text.trim();
    if (trimmed === '') return 0;
    return unit === 'words' ? trimmed.split(/\s+/u).length : [...trimmed].length;
};

root.querySelectorAll('[data-length]').forEach((note) => {
    const field = note.closest('[data-question]').querySelector('textarea');
    const { lengthUnit: unit, lengthMin: min, lengthMax: max } = note.dataset;
    const render = () => {
        const count = lengthOf(field.value, unit);
        const short = min !== '' && count < Number(min);
        const long = max !== '' && count > Number(max);
        let text = (unit === 'words' ? labels.labelLengthWords : labels.labelLengthCharacters).replace(':count', String(count));
        if (short) text += ` · ${labels.labelLengthShort.replace(':min', min)}`;
        if (long) text += ` · ${labels.labelLengthLong.replace(':max', max)}`;
        note.textContent = text;
        note.classList.toggle('is-error', short || long);
    };
    field.addEventListener('input', render);
    render();
});

// ---- Submit: confirm (with the count of unanswered questions), then post the whole form. ----

const dialog = root.querySelector('[data-exam-confirm]');
const message = root.querySelector('[data-exam-confirm-message]');

form.addEventListener('submit', (event) => {
    if (submitting) return;
    event.preventDefault();
    if (previewMode) return;
    const missing = root.querySelectorAll('[data-question][data-answered="0"]').length;
    message.textContent = missing > 0 ? labels.labelConfirmMissing.replace(':count', missing) : labels.labelConfirmAll;
    dialog.showModal();
});

root.querySelector('[data-exam-confirm-cancel]').addEventListener('click', () => dialog.close());
root.querySelector('[data-exam-confirm-accept]').addEventListener('click', () => {
    submitting = true;
    root.querySelector('[data-exam-submit]').disabled = true;
    dialog.close();
    finishWork().then(() => form.submit());
});

window.addEventListener('beforeunload', (event) => {
    if (! submitting && (failedSaves > 0 || [...queues.values()].some((state) => state.running))) {
        event.preventDefault();
    }
});

// ---- Rời trang khi thi (ADR-0036 D10.7): an exam's page tells the server when it is hidden or loses focus to
// another window, and when it is back; the server keeps the times and answers with the count to remind the student.
// The page's own moves (submitting, back to the Bài thi tổ hợp) are not leaving. Nothing is ever submitted here. ----

if (root.dataset.leaveUrl) {
    const leaveDialog = root.querySelector('[data-exam-leave]');
    const leaveMessage = root.querySelector('[data-exam-leave-message]');
    let away = false;
    let ownMove = false;
    // The file chooser of an essay answer takes focus while the student picks a file: not leaving.
    let picking = false;

    const remind = (count) => {
        if (! count) return;
        leaveMessage.textContent = labels.labelLeaveMessage.replace(':count', String(count));
        if (! leaveDialog.open && ! dialog.open) leaveDialog.showModal();
    };
    const left = () => {
        if (away || submitting || ownMove || picking) return;
        away = true;
        const body = new FormData();
        body.append('_token', csrf);
        if (! navigator.sendBeacon?.(root.dataset.leaveUrl, body)) {
            fetch(root.dataset.leaveUrl, { method: 'POST', body, keepalive: true, credentials: 'same-origin' }).catch(() => {});
        }
    };
    const back = () => {
        if (! away || submitting) return;
        away = false;
        fetch(root.dataset.backUrl, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
            credentials: 'same-origin',
        }).then((response) => (response.ok ? response.json() : null)).then((data) => remind(data?.count)).catch(() => {});
    };

    document.addEventListener('visibilitychange', () => (document.visibilityState === 'hidden' ? left() : back()));
    // Focus moving into the page's own frame (a video) is not leaving it.
    window.addEventListener('blur', () => window.setTimeout(() => {
        if (document.activeElement?.tagName !== 'IFRAME' && ! document.hasFocus()) left();
    }, 0));
    window.addEventListener('focus', () => { picking = false; back(); });
    root.addEventListener('click', (event) => { if (event.target.closest('input[type=file]')) picking = true; });
    document.querySelectorAll('[data-exam-own-link]').forEach((link) => link.addEventListener('click', () => { ownMove = true; }));
    leaveDialog.querySelector('[data-exam-leave-close]').addEventListener('click', () => leaveDialog.close());
    // Opened again after the page was closed or reloaded: the server ended that leave when it drew the page.
    remind(Number(root.dataset.leaveCount || 0));
}

// ---- The question list (rà UI 2026-12-15): the question in view is marked; on a small screen the panel's bar opens
// and closes the list, and going to a question closes it. ----

const navToggle = root.querySelector('[data-exam-nav-toggle]');
const panel = navToggle?.closest('.lf-exam-panel');
const setNavOpen = (open) => {
    if (! navToggle) return;
    navToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    panel.classList.toggle('is-nav-open', open);
};
navToggle?.addEventListener('click', () => setNavOpen(navToggle.getAttribute('aria-expanded') !== 'true'));
root.querySelector('.lf-exam-nav')?.addEventListener('click', (event) => {
    if (event.target.closest('[data-nav]')) setNavOpen(false);
});

if ('IntersectionObserver' in window) {
    const visible = new Map();
    const markCurrent = () => {
        // The topmost question in the reading band is the one being read.
        const current = [...visible.entries()].filter(([, shown]) => shown)
            .map(([question]) => question)
            .sort((a, b) => a.getBoundingClientRect().top - b.getBoundingClientRect().top)[0];
        if (! current) return;
        root.querySelectorAll('[data-nav].is-current').forEach((item) => {
            item.classList.remove('is-current');
            item.removeAttribute('aria-current');
        });
        const item = root.querySelector(`[data-nav="${current.dataset.question}"]`);
        item?.classList.add('is-current');
        item?.setAttribute('aria-current', 'true');
    };
    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => visible.set(entry.target, entry.isIntersecting));
        markCurrent();
    }, { rootMargin: '-35% 0px -55% 0px' });
    root.querySelectorAll('[data-question]').forEach((question) => observer.observe(question));
}
