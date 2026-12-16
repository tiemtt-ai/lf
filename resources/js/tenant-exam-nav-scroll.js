// The question boxes of a Kiểm tra (take page and result page): a click glides to the question instead of jumping,
// so the learner sees where it went (rà UI 2026-12-15). Long enough to follow, never slow; none with reduced motion.
const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
const ease = (t) => (t < 0.5 ? 4 * t * t * t : 1 - ((-2 * t + 2) ** 3) / 2);
let frame = null;

const stop = () => {
    if (frame !== null) cancelAnimationFrame(frame);
    frame = null;
};

function glide(target) {
    stop();
    // Measured now, after the click's other handlers (the phone's question list closes and the bar shrinks).
    const margin = parseFloat(getComputedStyle(target).scrollMarginTop) || 0;
    const start = window.scrollY;
    const max = document.documentElement.scrollHeight - window.innerHeight;
    const end = Math.max(0, Math.min(start + target.getBoundingClientRect().top - margin, max));
    const distance = end - start;
    if (reduceMotion.matches || Math.abs(distance) < 2) {
        window.scrollTo(0, end);

        return;
    }
    // Further goes a little longer: 450 ms to 900 ms.
    const duration = Math.min(900, Math.max(450, 300 + Math.abs(distance) * 0.15));
    const began = performance.now();
    const step = (now) => {
        const t = Math.min(1, (now - began) / duration);
        window.scrollTo(0, start + distance * ease(t));
        frame = t < 1 ? requestAnimationFrame(step) : null;
    };
    frame = requestAnimationFrame(step);
}

document.addEventListener('click', (event) => {
    const link = event.target.closest('.lf-exam-nav a[href^="#"]');
    if (! link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    const target = document.getElementById(decodeURIComponent(link.hash.slice(1)));
    if (! target) return;
    event.preventDefault();
    history.replaceState(null, '', link.hash);
    // Keyboard and screen reader users continue from the question they went to.
    if (! target.hasAttribute('tabindex')) target.setAttribute('tabindex', '-1');
    target.focus({ preventScroll: true });
    requestAnimationFrame(() => glide(target));
});

// The learner's own scrolling wins over the glide.
['wheel', 'touchstart', 'keydown'].forEach((type) => window.addEventListener(type, stop, { passive: true }));

// The result page's list marks the question being read, as the paper's does.
const resultNav = document.querySelector('.lf-exam-nav--result');
if (resultNav && 'IntersectionObserver' in window) {
    const visible = new Map();
    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => visible.set(entry.target, entry.isIntersecting));
        const current = [...visible.entries()].filter(([, shown]) => shown).map(([question]) => question)
            .sort((a, b) => a.getBoundingClientRect().top - b.getBoundingClientRect().top)[0];
        if (! current) return;
        resultNav.querySelectorAll('.is-current').forEach((item) => {
            item.classList.remove('is-current');
            item.removeAttribute('aria-current');
        });
        const item = resultNav.querySelector(`[data-result-nav="${current.id.replace('result-q-', '')}"]`);
        item?.classList.add('is-current');
        item?.setAttribute('aria-current', 'true');
    }, { rootMargin: '-35% 0px -55% 0px' });
    document.querySelectorAll('[id^="result-q-"]').forEach((question) => observer.observe(question));
}
