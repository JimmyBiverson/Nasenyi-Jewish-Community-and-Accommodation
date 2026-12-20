const carousels = [...document.querySelectorAll('[data-post-carousel]')].filter((element) => element.querySelector('[data-carousel-controls]'));
const motion = matchMedia('(prefers-reduced-motion: reduce)');

if (carousels.length) {
    Promise.all([import('swiper'), import('swiper/modules'), import('swiper/css')]).then(([{ default: Swiper }, modules]) => {
        for (const element of carousels) {
            const track = element.querySelector('[data-posts-track]');
            const controls = element.querySelector('[data-carousel-controls]');
            const columns = (width) => Number(getComputedStyle(element).getPropertyValue('--posts-' + width)) || 1;
            const count = track.children.length;
            const desktop = Math.min(count, columns('desktop'));
            const interval = Number(element.dataset.autoplay);
            element.classList.add('swiper', 'posts-enhanced');
            track.classList.add('swiper-wrapper');
            for (const slide of track.children) slide.classList.add('swiper-slide');
            const slider = new Swiper(element, {
                modules: [modules.Navigation, modules.Autoplay, modules.A11y, modules.Keyboard],
                breakpoints: { 650: { slidesPerView: Math.min(count, columns('tablet')) }, 1000: { slidesPerView: desktop } },
                slidesPerView: Math.min(count, columns('mobile')),
                spaceBetween: parseFloat(getComputedStyle(element).getPropertyValue('--posts-gap')),
                loop: element.dataset.loop === '1' && count > desktop,
                speed: motion.matches ? 0 : 450,
                keyboard: { enabled: true, onlyInViewport: true },
                navigation: { prevEl: controls.querySelector('[data-posts-prev]'), nextEl: controls.querySelector('[data-posts-next]') },
                autoplay: interval && !motion.matches ? { delay: Math.max(interval, 750), pauseOnMouseEnter: true } : false,
            });
            const pause = controls.querySelector('[data-posts-pause]');
            if (pause) {
                pause.hidden = motion.matches;
                pause.addEventListener('click', () => {
                    if (slider.autoplay.running) {
                        slider.autoplay.stop();
                        pause.textContent = 'Play';
                    } else {
                        slider.autoplay.start();
                        pause.textContent = 'Pause';
                    }
                });
            }
            controls.hidden = false;
        }
    }).catch(() => {});
}

for (const link of document.querySelectorAll('[data-posts-more]')) {
    link.addEventListener('click', async (event) => {
        const list = link.closest('.posts-module');
        if (list.matches('[data-post-carousel]')) return;
        event.preventDefault();
        if (link.getAttribute('aria-busy') === 'true') return;
        link.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(link.href);
            if (!response.ok) throw new Error('Could not load posts');
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const next = page.getElementById(list.id);
            if (!next) throw new Error('Could not find posts');
            const target = list.querySelector('[data-posts-track]');
            for (const card of next.querySelector('[data-posts-track]').children) {
                card.removeAttribute('data-reveal');
                target.append(card.cloneNode(true));
            }
            const nextLink = next.querySelector('[data-posts-more]');
            if (nextLink) link.href = nextLink.href;
            else link.remove();
        } catch {
            location.assign(link.href);
        } finally {
            link.removeAttribute('aria-busy');
        }
    });
}
