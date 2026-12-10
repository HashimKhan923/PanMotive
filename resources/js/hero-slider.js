/*
 * Homepage hero photo slider (markup: resources/views/components/home/hero-slider.blade.php).
 *
 * Transitions, picked in Admin → Content → Homepage:
 *   cut   – the new photo wipes in behind a slanted edge with a Performance Red band on it
 *   zoom  – the new photo fades in from a soft blur and a slight zoom
 *   slide – the new photo slides over the old one, its picture moving slower (depth)
 *   mix   – takes turns through all three
 * Photos drift slowly (CSS Ken Burns). Autoplay is shown as a filling segment and pauses only for
 * keyboard focus, a hidden tab, or when the slider is off screen. Swipe works on touch screens.
 * Under prefers-reduced-motion nothing moves or plays by itself; the buttons still switch photos.
 */
import gsap from 'gsap';

const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const EFFECTS = ['cut', 'zoom', 'slide'];
const SLANT = 22; // how far (in % of the width) the top of the cut edge leads the bottom
const running = [];

// Blocks that size themselves to the screen (the homepage hero, the product photo) need to know
// where they start on the page: [data-fit-top] gets --fit-top = its distance from the page top.
export function measureFitTop() {
    // The sticky site header's height, for things that stick just below it.
    const header = document.querySelector('.site-header');
    if (header) document.documentElement.style.setProperty('--site-header-h', `${header.offsetHeight}px`);
    document.querySelectorAll('[data-fit-top]').forEach((el) => {
        // A sticky element moves while scrolling; its (non-sticky) parent starts at the same place.
        const from = el.dataset.fitTop === 'parent' ? el.parentElement : el;
        el.style.setProperty('--fit-top', `${Math.max(0, Math.round(from.getBoundingClientRect().top + window.scrollY))}px`);
    });
}
window.addEventListener('resize', measureFitTop, { passive: true });

export function initHeroSlider() {
    measureFitTop();
    running.splice(0).forEach((stop) => stop());
    document.querySelectorAll('[data-hero-slider]').forEach((root) => {
        try {
            running.push(setup(root));
        } catch (e) {
            console.error('[hero-slider] could not start, the first photo still shows', e);
        }
    });
}

function setup(root) {
    const slides = [...root.querySelectorAll('[data-hero-slide]')];
    const dots = [...root.querySelectorAll('[data-hero-dot]')];
    const counter = root.querySelector('[data-hero-count]');
    const band = root.querySelector('[data-hero-band]');
    const seconds = Number(root.dataset.seconds || 6);
    const chosen = root.dataset.effect || 'cut';
    const total = slides.length;
    const pad = (n) => String(n).padStart(2, '0');

    let index = 0;
    let turn = 0;
    let busy = false;
    let progress = null;
    let onScreen = false;
    let focused = false;
    const undo = [];
    const on = (target, type, fn, opts) => {
        target.addEventListener(type, fn, opts);
        undo.push(() => target.removeEventListener(type, fn, opts));
    };

    const media = (slide) => slide.querySelector('[data-hero-media]');
    const words = (slide) => slide.querySelectorAll('[data-hero-in]');

    function wordsIn(slide, delay = 0) {
        if (reduce) return;
        gsap.fromTo(words(slide), { y: 22, opacity: 0, filter: 'blur(8px)' },
            { y: 0, opacity: 1, filter: 'blur(0px)', duration: 0.8, ease: 'expo.out', stagger: 0.08, delay, clearProps: 'filter,transform,opacity' });
    }

    function setActive(next) {
        slides.forEach((slide, i) => {
            const active = i === next;
            slide.classList.toggle('is-active', active);
            slide.inert = !active;
            active ? slide.removeAttribute('aria-hidden') : slide.setAttribute('aria-hidden', 'true');
        });
        dots.forEach((dot, i) => {
            dot.setAttribute('aria-current', i === next ? 'true' : 'false');
            gsap.set(dot.querySelector('[data-fill]'), { scaleX: reduce && i === next ? 1 : 0 });
        });
        if (counter) counter.textContent = `${pad(next + 1)} / ${pad(total)}`;
        index = next;
    }

    function syncPlayback() {
        if (!progress) return;
        onScreen && !focused && !document.hidden ? progress.play() : progress.pause();
    }

    function startProgress() {
        progress?.kill();
        progress = null;
        if (total < 2 || reduce) return;
        const fill = dots[index]?.querySelector('[data-fill]');
        progress = gsap.fromTo(fill, { scaleX: 0 }, {
            scaleX: 1, duration: seconds, ease: 'none', paused: true,
            onComplete: () => go(index + 1, 1),
        });
        syncPlayback();
    }

    // ---- the three transitions; each returns a timeline that ends with `to` fully shown ----

    function cut(from, to, dir) {
        // A slanted edge sweeps across; `p` is where its bottom sits, in % of the width.
        const state = { p: dir > 0 ? 100 + 4 : -SLANT - 4 };
        const end = dir > 0 ? -SLANT - 4 : 100 + 4;
        const draw = () => {
            const p = state.p;
            const top = p + SLANT;
            to.style.clipPath = dir > 0
                ? `polygon(${top}% 0%, 100% 0%, 100% 100%, ${p}% 100%)`
                : `polygon(0% 0%, ${top}% 0%, ${p}% 100%, 0% 100%)`;
            if (band) {
                const w = 3.5;
                band.style.clipPath = dir > 0
                    ? `polygon(${top - w}% 0%, ${top}% 0%, ${p}% 100%, ${p - w}% 100%)`
                    : `polygon(${top}% 0%, ${top + w}% 0%, ${p + w}% 100%, ${p}% 100%)`;
            }
        };
        draw();
        return gsap.timeline()
            .set(band, { autoAlpha: 1 })
            .to(state, { p: end, duration: 1.15, ease: 'power3.inOut', onUpdate: draw }, 0)
            .fromTo(media(to), { scale: 1.18, xPercent: 6 * dir }, { scale: 1, xPercent: 0, duration: 1.6, ease: 'expo.out' }, 0.1)
            .to(media(from), { xPercent: -10 * dir, scale: 1.05, filter: 'brightness(.55)', duration: 1.15, ease: 'power3.inOut' }, 0)
            .set(band, { autoAlpha: 0 })
            .add(() => { to.style.clipPath = ''; });
    }

    function zoom(from, to) {
        return gsap.timeline()
            .fromTo(to, { opacity: 0 }, { opacity: 1, duration: 1.1, ease: 'power2.inOut' }, 0)
            .fromTo(media(to), { scale: 1.16, filter: 'blur(14px)' }, { scale: 1, filter: 'blur(0px)', duration: 1.5, ease: 'expo.out' }, 0)
            .to(media(from), { scale: 1.08, filter: 'blur(6px)', duration: 1.1, ease: 'power2.inOut' }, 0);
    }

    function slide(from, to, dir) {
        return gsap.timeline()
            .fromTo(to, { xPercent: 100 * dir }, { xPercent: 0, duration: 1.1, ease: 'expo.inOut' }, 0)
            .fromTo(media(to), { xPercent: -45 * dir }, { xPercent: 0, duration: 1.1, ease: 'expo.inOut' }, 0)
            .to(from, { xPercent: -35 * dir, duration: 1.1, ease: 'expo.inOut' }, 0)
            .to(media(from), { filter: 'brightness(.4)', duration: 1.1, ease: 'power2.in' }, 0);
    }

    function go(target, dir) {
        const next = (target + total) % total;
        if (busy || next === index) return;
        const from = slides[index];
        const to = slides[next];

        if (reduce) {
            setActive(next);
            return;
        }

        busy = true;
        progress?.pause();
        const effect = chosen === 'mix' ? EFFECTS[turn++ % EFFECTS.length] : chosen;
        gsap.to(words(from), { y: -14, opacity: 0, duration: 0.3, ease: 'power2.in', stagger: 0.03 });

        // Both photos are visible while they change places; the new one sits on top.
        to.classList.add('is-entering');
        const tl = effect === 'zoom' ? zoom(from, to) : effect === 'slide' ? slide(from, to, dir) : cut(from, to, dir);
        tl.add(() => wordsIn(to), 0.45);
        tl.eventCallback('onComplete', () => {
            to.classList.remove('is-entering');
            setActive(next);
            gsap.set([from, to, media(from), media(to), ...words(from)], { clearProps: 'transform,opacity,filter,clipPath' });
            busy = false;
            startProgress();
        });
    }

    const observer = new IntersectionObserver(([entry]) => {
        const first = !onScreen && entry.isIntersecting && progress === null;
        onScreen = entry.isIntersecting;
        if (first) startProgress();
        syncPlayback();
    }, { threshold: 0.3 });
    observer.observe(root);

    // The first photo's words come in once, as the page opens.
    wordsIn(slides[0], 0.5);

    root.querySelector('[data-hero-prev]') && on(root.querySelector('[data-hero-prev]'), 'click', () => go(index - 1, -1));
    root.querySelector('[data-hero-next]') && on(root.querySelector('[data-hero-next]'), 'click', () => go(index + 1, 1));
    dots.forEach((dot, i) => on(dot, 'click', () => go(i, i > index ? 1 : -1)));

    on(root, 'keydown', (e) => {
        if (total < 2) return;
        if (e.key === 'ArrowRight') { e.preventDefault(); go(index + 1, 1); }
        if (e.key === 'ArrowLeft') { e.preventDefault(); go(index - 1, -1); }
    });
    // Autoplay keeps going under the mouse and after a click on the arrows. It pauses only while someone
    // moves through the slider with the keyboard (Tab), so they can read and act on a slide.
    on(root, 'focusin', (e) => { focused = e.target.matches(':focus-visible'); syncPlayback(); });
    on(root, 'focusout', (e) => { if (!root.contains(e.relatedTarget)) { focused = false; syncPlayback(); } });
    on(document, 'visibilitychange', syncPlayback);

    // Swipe on touch screens; a swipe must not also open the slide's link.
    let startX = null;
    let swiped = false;
    on(root, 'pointerdown', (e) => { swiped = false; if (e.pointerType !== 'mouse') startX = e.clientX; }, { passive: true });
    on(root, 'pointerup', (e) => {
        if (startX === null) return;
        const dx = e.clientX - startX;
        startX = null;
        if (Math.abs(dx) > 50) { swiped = true; go(index + (dx < 0 ? 1 : -1), dx < 0 ? 1 : -1); }
    }, { passive: true });
    on(root, 'click', (e) => { if (swiped) { e.preventDefault(); swiped = false; } }, true);

    return () => {
        observer.disconnect();
        progress?.kill();
        undo.forEach((fn) => fn());
    };
}
