const screen = document.querySelector('.ac-site');
const motion = matchMedia('(prefers-reduced-motion: reduce)');

if (screen) {
    screen.querySelectorAll('[data-ac-gallery]').forEach((gallery) => {
        const photo = gallery.querySelector('[data-ac-photo]');
        const dialog = gallery.querySelector('dialog');
        const full = gallery.querySelector('[data-ac-full]');
        gallery.querySelectorAll('[data-ac-thumb]').forEach((button) => {
            button.addEventListener('click', () => {
                photo.src = button.dataset.acThumb;
                full.href = button.dataset.acThumb;
                gallery.querySelectorAll('[data-ac-thumb]').forEach((thumb) => thumb.setAttribute('aria-pressed', String(thumb === button)));
            });
        });
        full.addEventListener('click', (event) => {
            if (!dialog.showModal) return;
            event.preventDefault();
            dialog.querySelector('img').src = full.href;
            dialog.showModal();
        });
    });

    const routeSelect = screen.querySelector('select[name=transfer_id]');
    const transfer = screen.querySelector('[data-ac-transfer]');
    if (routeSelect && transfer) {
        const direction = transfer.querySelector('[name=direction]');
        const sync = () => {
            transfer.hidden = !routeSelect.value;
            transfer.querySelectorAll('input, select').forEach(field => { field.disabled = transfer.hidden; });
            transfer.querySelectorAll('[data-ac-return]').forEach((element) => {
                element.hidden = direction.value !== 'return';
                const input = element.querySelector('input');
                input.disabled = element.hidden || transfer.hidden;
                input.required = !input.disabled;
            });
        };
        routeSelect.addEventListener('change', sync);
        direction.addEventListener('change', sync);
        sync();
    }

    const carousels = [...screen.querySelectorAll('[data-ac-carousel]')].filter((element) => element.querySelectorAll('.swiper-slide').length > 1);
    if (carousels.length) {
        Promise.all([import('swiper'), import('swiper/modules'), import('swiper/css')]).then(([{ default: Swiper }, { Navigation, A11y, Keyboard, Autoplay }]) => {
            carousels.forEach((element) => {
                const count = element.querySelectorAll('.swiper-slide').length;
                const controls = element.querySelector('.ac-controls');
                const desktop = Math.min(Number(element.dataset.count), count);
                const interval = Number(element.dataset.autoplay);
                element.classList.add('swiper');
                const slider = new Swiper(element, {
                    modules: [Navigation, A11y, Keyboard, Autoplay],
                    slidesPerView: 1.15, spaceBetween: 14,
                    breakpoints: { 650: { slidesPerView: Math.min(2, count) }, 1080: { slidesPerView: desktop } },
                    loop: count > Math.max(2, desktop), speed: motion.matches ? 0 : 480,
                    keyboard: { enabled: true, onlyInViewport: true },
                    navigation: { prevEl: controls.querySelector('[data-ac-prev]'), nextEl: controls.querySelector('[data-ac-next]') },
                    autoplay: interval && !motion.matches && screen.hasAttribute('data-ac-motion') ? { delay: Math.max(1200, interval), pauseOnMouseEnter: true, disableOnInteraction: false } : false,
                });
                controls.hidden = false;
                if (!slider.params.autoplay.enabled) return;
                const observer = new IntersectionObserver(([entry]) => {
                    if (entry.isIntersecting && !element.contains(document.activeElement) && !motion.matches) slider.autoplay.start();
                    else slider.autoplay.stop();
                });
                observer.observe(element);
                element.addEventListener('focusin', () => slider.autoplay.stop());
                element.addEventListener('focusout', () => setTimeout(() => {
                    if (!element.contains(document.activeElement) && !motion.matches && element.getBoundingClientRect().bottom > 0) slider.autoplay.start();
                }, 0));
                motion.addEventListener('change', () => { if (motion.matches) slider.autoplay.stop(); });
            });
        }).catch(() => {});
    }
}

if (screen?.hasAttribute('data-ac-motion')) {
    const desktopMotion = matchMedia('(min-width: 1024px) and (pointer: fine) and (prefers-reduced-motion: no-preference)');
    const loadAccommodationMotion = () => {
        if (!desktopMotion.matches) return;
        desktopMotion.removeEventListener('change', loadAccommodationMotion);
        Promise.all([import('gsap'), import('gsap/ScrollTrigger')]).then(([{ gsap }, { ScrollTrigger }]) => {
            gsap.registerPlugin(ScrollTrigger);
            gsap.matchMedia().add(desktopMotion.media, () => {
                screen.querySelectorAll('[data-ac-reveal]').forEach((section) => {
                    gsap.from(section.children, {
                        opacity: .3, y: 18, stagger: .09, duration: .55, clearProps: 'all',
                        scrollTrigger: { trigger: section, start: 'top 88%', once: true },
                    });
                });
                screen.querySelectorAll('[data-ac-cta] > img').forEach((photo) => {
                    gsap.fromTo(photo, { scale: 1.13, yPercent: 2 }, {
                        scale: 1, yPercent: 0,
                        scrollTrigger: { trigger: photo.parentElement, start: 'top bottom', end: 'bottom 72%', scrub: .7 },
                    });
                });
            });
        }).catch(error => console.error('[accommodation motion]', error));
    };
    desktopMotion.addEventListener('change', loadAccommodationMotion);
    if (document.readyState === 'complete') loadAccommodationMotion();
    else window.addEventListener('load', loadAccommodationMotion, { once: true });
}
