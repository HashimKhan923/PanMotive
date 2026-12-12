import gsap from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';

gsap.registerPlugin(ScrollTrigger);

const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
let booted = false;

/** Force every reveal element visible — the safety net if anything goes wrong. */
function revealAll() {
    gsap.set('[data-reveal], [data-reveal-group] > *', { opacity: 1, y: 0, scale: 1, clearProps: 'opacity,transform,clipPath' });
}

export function initMotion() {
    try {
        // Clean up any triggers from a previous page (Livewire SPA navigation).
        ScrollTrigger.getAll().forEach((t) => t.kill());

        if (reduce) {
            revealAll();
            document.querySelectorAll('[data-counter-to]').forEach((el) => {
                el.textContent = Number(el.dataset.counterTo || 0).toLocaleString();
            });
            return;
        }

        const vh = window.innerHeight;

        gsap.utils.toArray('[data-reveal]').forEach((el) => {
            const type = el.dataset.reveal || 'fade';
            const delay = parseFloat(el.dataset.revealDelay || 0);
            if (type === 'mask') {
                gsap.fromTo(el, { clipPath: 'inset(0 100% 0 0)' }, {
                    clipPath: 'inset(0 0% 0 0)', duration: 0.9, delay, ease: 'expo.out',
                    scrollTrigger: el.getBoundingClientRect().top < vh * 0.9 ? undefined : { trigger: el, start: 'top 88%', once: true },
                });
                return;
            }
            const from = {
                // Calm motion (owner, 2026-12-12): short fades with a small rise, no zoom or blur.
                fade: { opacity: 0 },
                'slide-up': { opacity: 0, y: 14 },
                'slide-right': { opacity: 0, x: -14 },
                scale: { opacity: 0, y: 10 },
                blur: { opacity: 0, y: 10 },
            }[type] || { opacity: 0 };

            const aboveFold = el.getBoundingClientRect().top < vh * 0.9;

            // Above-the-fold content plays immediately on load — no ScrollTrigger,
            // so it can never get stuck hidden by a mis-timed trigger calc.
            const to = { opacity: 1, x: 0, y: 0, duration: 0.5, ease: 'power2.out', clearProps: 'transform' };
            if (aboveFold) {
                gsap.fromTo(el, from, { ...to, delay });
            } else {
                gsap.fromTo(el, from, { ...to, scrollTrigger: { trigger: el, start: 'top 88%', once: true } });
            }
        });

        gsap.utils.toArray('[data-reveal-group]').forEach((group) => {
            const aboveFold = group.getBoundingClientRect().top < vh * 0.9;
            const tween = {
                opacity: 1, y: 0, duration: 0.45, ease: 'power2.out', stagger: { each: 0.04, from: 'start' },
                clearProps: 'transform', // hand transform back to CSS once revealed
            };
            gsap.fromTo(group.children, { opacity: 0, y: 12 },
                aboveFold ? tween : { ...tween, scrollTrigger: { trigger: group, start: 'top 90%', once: true } });
        });

        // Parallax — subtle scroll-scrubbed drift. data-parallax="0.2" = 20% of scroll.
        gsap.utils.toArray('[data-parallax]').forEach((el) => {
            const depth = parseFloat(el.dataset.parallax || '0.2');
            gsap.to(el, {
                yPercent: depth * 40,
                ease: 'none',
                scrollTrigger: { trigger: el.closest('section') || el, start: 'top bottom', end: 'bottom top', scrub: true },
            });
        });

        gsap.utils.toArray('[data-counter-to]').forEach((el) => {
            const target = parseFloat(el.dataset.counterTo) || 0;
            const obj = { v: 0 };
            gsap.to(obj, {
                v: target, duration: 1.4, ease: 'power1.out',
                onUpdate: () => (el.textContent = Math.floor(obj.v).toLocaleString()),
                scrollTrigger: { trigger: el, start: 'top 92%', once: true },
            });
        });

        splitHeadlines();
        scrollProgress();
        stickyBuyBar();

        ScrollTrigger.refresh();
        booted = true;
    } catch (e) {
        console.error('[motion] init failed — showing all content', e);
        revealAll();
    }
}

/** Re-check trigger positions once fonts/images settle. */
export function refreshMotion() {
    if (booted && !reduce) ScrollTrigger.refresh();
}

/**
 * Kept as a no-op so existing callers keep working: the flying photo and cart wobble were removed
 * (owner, 2026-12-12: no gimmicky motion). The cart count and toast confirm the add.
 */
export function flyToCart() {}

export function pageTransition() {
    if (reduce) return;
    // clearProps: a leftover transform on <main> would trap position:fixed children (sticky buy bar).
    gsap.fromTo('main', { opacity: 0, y: 10 }, { opacity: 1, y: 0, duration: 0.35, ease: 'power2.out', clearProps: 'transform,opacity' });
}

/** Headlines marked data-split fade in with a small rise (was word-by-word; too showy). */
function splitHeadlines() {
    document.querySelectorAll('[data-split]').forEach((el) => {
        if (el.dataset.splitDone) return;
        el.dataset.splitDone = '1';
        gsap.from(el, { y: 10, opacity: 0, duration: 0.5, ease: 'power2.out', delay: parseFloat(el.dataset.splitDelay || 0.1), clearProps: 'transform,opacity' });
    });
}

/** Thin accent bar showing how far down the page you are. */
function scrollProgress() {
    let bar = document.querySelector('.pm-progress');
    if (!bar) {
        bar = document.createElement('div');
        bar.className = 'pm-progress';
        bar.setAttribute('aria-hidden', 'true');
        document.body.appendChild(bar);
    }
    gsap.to(bar, {
        scaleX: 1, ease: 'none',
        scrollTrigger: { trigger: document.documentElement, start: 'top top', end: 'bottom bottom', scrub: 0.3 },
    });
}

/** On the product page, a compact buy bar appears once the main Add to Cart scrolls away. */
function stickyBuyBar() {
    const bar = document.querySelector('[data-sticky-buy]');
    const anchor = document.querySelector('[data-buy-anchor]');
    if (!bar || !anchor) return;
    ScrollTrigger.create({
        trigger: anchor, start: 'bottom top+=64',
        onEnter: () => bar.classList.add('is-visible'),
        onLeaveBack: () => bar.classList.remove('is-visible'),
    });
}

export function initTilt() {
    // Tilt + glare removed (owner, 2026-12-12). [data-tilt] stays on cards as a hook for quick-add.
}

/**
 * Shared-element page transition: the product photo you click morphs into the product page's
 * main photo. The view-transition-name is given to just that one image at click time, so it is
 * always unique (the same product can appear twice on the home page).
 */
export function initProductMorph() {
    if (reduce || !('onpagereveal' in window || 'startViewTransition' in document)) return;
    document.addEventListener('click', (e) => {
        const link = e.target.closest?.('a[data-morph]');
        if (!link || e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
        const img = link.querySelector('img');
        if (!img) return;
        // Names must be unique per page — e.g. on a product page the hero photo already has it.
        document.querySelectorAll('[data-vt-hero]').forEach((el) => { el.style.viewTransitionName = 'none'; });
        img.style.viewTransitionName = 'product-hero';
    });
    // Coming back with the browser's Back button: clear the stale name so it can't clash.
    window.addEventListener('pageshow', () => {
        document.querySelectorAll('a[data-morph] img').forEach((i) => { i.style.viewTransitionName = ''; });
    });
}

/** Cards Livewire adds (filters, sorting, pagination) rise in with a short stagger instead of popping. */
let addedQueue = [];
export function animateAdded(el) {
    if (reduce || el.nodeType !== 1 || !el.matches?.('[data-tilt]')) return;
    addedQueue.push(el);
    if (addedQueue.length === 1) {
        requestAnimationFrame(() => {
            gsap.fromTo(addedQueue, { opacity: 0, y: 18, scale: 0.98 },
                // Opacity stays set: inside a [data-reveal-group] the stylesheet starts children at 0.
                { opacity: 1, y: 0, scale: 1, duration: 0.5, ease: 'expo.out', stagger: 0.035, clearProps: 'transform' });
            addedQueue = [];
        });
    }
}
