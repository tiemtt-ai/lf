// A passage and its questions (rà UI 2026-12-17): the learner's take and result pages of a Kiểm tra (app.js) and the
// teacher's / admin's view of an attempt (assessments/results/show). The passage is shown whole in its place; once it
// has scrolled up, a short copy of it is held at the top while its questions scroll by. CSS holds the copy in place
// and cuts it; this:
// - shows the copy only while the passage is out of sight and a question of it is still on the screen;
// - Xem thêm / Thu gọn on the copy, shown only when it is cut; opened, the copy shows it all if that fits on the
//   screen with room for a question, else the page goes up to the passage itself (no scroll bar in the copy); the
//   copy has no images, so for a passage with images it always goes there;
// - the copy's height, so a question brought into view (the question list, focus) lands below it, not under it;
// - on a small screen's take page, the height of the panel's bar the copy sits under.
const groups = [...document.querySelectorAll('[data-exam-group]')]
    .map((group) => {
        const pin = group.querySelector(':scope > [data-exam-pin]');

        return pin ? {
            group,
            pin,
            panel: pin.querySelector('[data-exam-pin-panel]'),
            body: pin.querySelector('[data-exam-pin-body]'),
            more: pin.querySelector('[data-exam-pin-more]'),
            passage: group.querySelector(':scope > [data-exam-passage]'),
        } : null;
    })
    .filter(Boolean);
const layout = document.querySelector('.lf-exam-take__layout');
const bar = layout?.querySelector('.lf-exam-panel');
const navToggle = layout?.querySelector('[data-exam-nav-toggle]');
// Room the opened copy leaves under it for the question being answered.
const QUESTION_ROOM = 160;
const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

const topOf = (pin) => parseFloat(getComputedStyle(pin).top) || 0;

function setExpanded(item, expanded) {
    item.pin.classList.toggle('is-expanded', expanded);
    item.more.setAttribute('aria-expanded', expanded ? 'true' : 'false');
    item.more.textContent = expanded ? item.more.dataset.labelLess : item.more.dataset.labelMore;
}

function measureOne(item) {
    const { group, pin, panel, body, more } = item;
    const expanded = pin.classList.contains('is-expanded');
    const cut = ! expanded && body.scrollHeight > body.clientHeight + 1;
    pin.classList.toggle('is-cut', cut);
    // A passage with images: the copy leaves them out, so Xem thêm always shows and goes to the passage itself.
    more.hidden = ! cut && ! expanded && ! ('examPinJump' in pin.dataset);
    // The collapsed copy's height: what a question must clear when the list brings it into view, and what decides
    // when the copy shows (opening it must not hide it again).
    if (! expanded) {
        item.height = panel.offsetHeight;
        group.style.setProperty('--lf-exam-passage-h', `${item.height}px`);
    }
}

function measure() {
    // The bar with its question list open covers the copy anyway: keep the closed bar's height, so the copy does not
    // move under it.
    if (bar && navToggle?.getAttribute('aria-expanded') !== 'true') {
        layout.style.setProperty('--lf-exam-bar-h', `${bar.offsetHeight}px`);
    }
    groups.forEach(measureOne);
    update();
}

function update() {
    groups.forEach((item) => {
        const { group, pin, passage } = item;
        const top = topOf(pin);
        const height = item.height ?? 0;
        const passageGone = passage ? passage.getBoundingClientRect().bottom < top + height : true;
        // A question of the block still shows under the copy (40px of it at least).
        const questionsLeft = group.getBoundingClientRect().bottom > top + height + 40;
        const shown = passageGone && questionsLeft;
        if (! shown && pin.classList.contains('is-expanded')) setExpanded(item, false);
        pin.classList.toggle('is-shown', shown);
    });
}

function goToPassage(item) {
    const target = window.scrollY + item.passage.getBoundingClientRect().top - topOf(item.pin);
    window.scrollTo({ top: Math.max(0, target), behavior: reduceMotion.matches ? 'auto' : 'smooth' });
}

function toggle(item) {
    if (item.pin.classList.contains('is-expanded')) {
        setExpanded(item, false);
        measureOne(item);

        return;
    }
    if ('examPinJump' in item.pin.dataset && item.passage) {
        goToPassage(item);

        return;
    }
    setExpanded(item, true);
    measureOne(item);
    // All of it does not fit with a question under it: read it in the page instead.
    if (item.panel.offsetHeight > window.innerHeight - topOf(item.pin) - QUESTION_ROOM && item.passage) {
        setExpanded(item, false);
        measureOne(item);
        goToPassage(item);
    }
}

if (groups.length) {
    groups.forEach((item) => {
        item.more.addEventListener('click', () => toggle(item));
    });

    let frame = null;
    window.addEventListener('scroll', () => {
        if (frame !== null) return;
        frame = requestAnimationFrame(() => {
            frame = null;
            update();
        });
    }, { passive: true });

    // Images and formulas load late; the bar changes with the screen and its own content.
    if ('ResizeObserver' in window) {
        const observer = new ResizeObserver(() => measure());
        groups.forEach(({ panel }) => observer.observe(panel));
        if (bar) observer.observe(bar);
    }
    window.addEventListener('resize', measure);
    measure();
}
