function initializePhotoCarousels() {
    const galleries = [...document.querySelectorAll('main .story-gallery')].filter((gallery) =>
        gallery.closest('.story-layout--seder') ||
        (document.body.dataset.storyPage === 'about' && gallery.children.length >= 5)
    );

    if (!galleries.length) return;

    const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
    const viewer = document.createElement('dialog');
    viewer.className = 'photo-carousel-dialog';
    viewer.setAttribute('aria-label', 'Full-size photo');
    viewer.innerHTML = '<button type="button" autofocus>Close photo</button><img alt="">';
    viewer.querySelector('button').addEventListener('click', () => viewer.close());
    viewer.addEventListener('click', (event) => {
        if (event.target === viewer) viewer.close();
    });
    viewer.addEventListener('close', () => viewer.querySelector('img').removeAttribute('src'));
    document.body.append(viewer);

    galleries.forEach((track) => {
        const slides = [...track.children];
        if (slides.length < 2 || !slides.every((slide) => slide.matches('figure') && slide.querySelector(':scope > img'))) return;

        const section = track.closest('.story-section');
        const title = section.querySelector('h2, h3')?.textContent.trim() || 'Photo gallery';
        const carousel = document.createElement('div');
        carousel.className = 'photo-carousel';
        carousel.setAttribute('role', 'region');
        carousel.setAttribute('aria-label', title + ' photo slider');
        track.before(carousel);
        carousel.append(track);
        track.classList.add('photo-carousel-track');
        track.tabIndex = 0;
        track.setAttribute('aria-label', 'Photos. Use the left and right arrow keys to browse.');

        slides.forEach((slide, index) => {
            const image = slide.querySelector('img');
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'photo-carousel-photo';
            button.setAttribute('aria-label', 'Open photo ' + (index + 1) + (image.alt ? ': ' + image.alt : ''));
            image.before(button);
            button.append(image);

        });

        track.addEventListener('click', (event) => {
            const image = event.target.closest('.photo-carousel-photo')?.querySelector('img');
            if (!image) return;
            const fullImage = viewer.querySelector('img');
            fullImage.alt = image.alt;
            fullImage.src = image.getAttribute('src');
            viewer.showModal();
        });

        const buffer = Math.min(4, slides.length);
        const makeEdge = (slide) => {
            const copy = slide.cloneNode(true);
            copy.setAttribute('aria-hidden', 'true');
            copy.querySelector('button').tabIndex = -1;
            return copy;
        };
        track.prepend(...slides.slice(-buffer).map(makeEdge));
        track.append(...slides.slice(0, buffer).map(makeEdge));

        const controls = document.createElement('div');
        controls.className = 'photo-carousel-controls';
        controls.innerHTML = '<button type="button" aria-label="Previous photo">←</button>' +
            '<output aria-live="off"></output>' +
            '<button type="button" aria-label="Next photo">→</button>' +
            '<button type="button">Pause</button>';
        carousel.prepend(controls);
        const [previous, next, playback] = controls.querySelectorAll('button');
        const counter = controls.querySelector('output');

        let slideIndex = buffer;
        const stride = () => track.children[1].offsetLeft - track.children[0].offsetLeft;
        const normalize = (index) => buffer + ((index - buffer) % slides.length + slides.length) % slides.length;
        let viewed = false;
        let playing = !reducedMotion.matches;
        let settleTimer;
        let autoplayTimer;

        const moveTo = (index, smooth = false) => {
            slideIndex = index;
            track.scrollTo({
                left: track.children[index].offsetLeft,
                behavior: smooth && !reducedMotion.matches ? 'smooth' : 'instant',
            });
        };

        const update = () => {
            counter.textContent = (normalize(slideIndex) - buffer + 1) + ' / ' + slides.length;
            playback.textContent = playing ? 'Pause' : 'Play';
            playback.setAttribute('aria-label', playing ? 'Pause photo slideshow' : 'Play photo slideshow');
            slides.forEach((slide, index) => {
                const offset = (index - (normalize(slideIndex) - buffer) + slides.length) % slides.length;
                const visible = index + buffer >= slideIndex && offset < Math.floor((track.clientWidth + 1) / (stride() || 1));
                slide.querySelector('button').tabIndex = visible ? 0 : -1;
            });
        };

        const settle = () => {
            if (!stride()) return;
            slideIndex = Math.round(track.scrollLeft / stride());
            const normalized = normalize(slideIndex);
            if (slideIndex !== normalized) moveTo(normalized);
            update();
        };

        const schedule = () => {
            clearTimeout(autoplayTimer);
            if (!playing || !viewed || document.hidden || viewer.open || (matchMedia('(hover: hover)').matches && carousel.matches(':hover')) || track.matches(':focus-within')) return;
            autoplayTimer = setTimeout(() => {
                moveTo(normalize(slideIndex) + 1, true);
                schedule();
            }, 4400);
        };

        const step = (direction) => {
            const index = normalize(slideIndex);
            if (slideIndex !== index) moveTo(index);
            moveTo(index + direction, true);
            schedule();
        };

        track.addEventListener('scroll', () => {
            clearTimeout(settleTimer);
            settleTimer = setTimeout(settle, 140);
        }, { passive: true });
        track.addEventListener('keydown', (event) => {
            if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
            event.preventDefault();
            step(event.key === 'ArrowLeft' ? -1 : 1);
        });
        previous.addEventListener('click', () => step(-1));
        next.addEventListener('click', () => step(1));
        playback.addEventListener('click', () => {
            playing = !playing;
            update();
            schedule();
        });

        ['pointerenter', 'pointerleave', 'focusin', 'focusout'].forEach((event) => {
            carousel.addEventListener(event, () => requestAnimationFrame(schedule));
        });
        document.addEventListener('visibilitychange', schedule);
        viewer.addEventListener('close', schedule);
        reducedMotion.addEventListener('change', () => {
            playing = !reducedMotion.matches;
            update();
            schedule();
        });
        new ResizeObserver(() => moveTo(slideIndex)).observe(track);
        new IntersectionObserver(([entry]) => {
            viewed = entry.isIntersecting;
            schedule();
        }, { threshold: .15 }).observe(carousel);

        moveTo(buffer);
        update();
    });
}


function initializeNasenyiDesign() {
    const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
    const heroPhotos = [...document.querySelectorAll('.home-hero .hero-media')];
    document.querySelectorAll('.home-hero [data-slide-to]').forEach((button, index) => {
        const picture = heroPhotos[index];
        const source = picture?.querySelector('source')?.getAttribute('srcset') || picture?.querySelector('img')?.getAttribute('src');
        if (!source) return;
        const image = document.createElement('img');
        image.alt = '';
        image.loading = 'lazy';
        image.decoding = 'async';
        image.src = source;
        button.append(image);
    });

    const donationForm = document.querySelector('.contact-layout form[action$="/donation"]');
    const donationPicture = document.querySelector('.page-hero .page-hero-photo');
    if (donationForm && donationPicture) {
        const layout = donationForm.closest('.contact-layout');
        const copy = donationPicture.cloneNode(true);
        copy.className = 'nasenyi-donate-photo';
        copy.querySelector('img').loading = 'lazy';
        copy.querySelector('img').removeAttribute('fetchpriority');
        layout.classList.add('nasenyi-donate');
        layout.querySelector('.prose')?.prepend(copy);
    }

    document.querySelectorAll('[data-story-page="about"] .story-body > .story-section').forEach((section) => {
        const title = section.querySelector('h2, h3')?.textContent.trim() || '';
        if (/^(1919|1979|Timeline block)/i.test(title)) section.classList.add('nasenyi-timeline');
    });

    if (reducedMotion.matches) return;
    const reveal = new IntersectionObserver((entries, observer) => {
        entries.forEach(({ target, isIntersecting }) => {
            if (!isIntersecting) return;
            target.classList.add('nasenyi-visible');
            observer.unobserve(target);
        });
    }, { threshold: .12 });
    document.querySelectorAll('.story-layout--topics .story-card, .nasenyi-timeline').forEach((item, index) => {
        item.style.setProperty('--nas-delay', (index % 3) * 90 + 'ms');
        item.classList.add('nasenyi-reveal');
        reveal.observe(item);
    });
}


function arrangeApprovedLayouts() {
    const element = (tag, className) => {
        const node = document.createElement(tag);
        node.className = className;
        return node;
    };

    const communitySource = document.querySelector('#nas-community-source');
    const communitySection = communitySource && [...communitySource.content.querySelectorAll('.story-section')].find((section) =>
        [...section.querySelectorAll('h2')].some((title) => title.textContent.trim() === 'Prayer, traditions, cultural identity, learning and festivals')
    );
    if (communitySection) {
        const overview = element('div', 'wrapper prose nas-community-overview');
        communitySection.classList.add('story-layout--topics');
        overview.append(communitySection);
        document.querySelector('main > .page-hero')?.after(overview);
        const cover = overview.querySelector('.story-card img[alt="Global connection"]');
        const heroPhoto = document.querySelector('main > .page-hero .page-hero-photo');
        const heroImage = heroPhoto?.querySelector('img');
        if (cover && heroImage && heroImage.getAttribute('src') === '/media/headers/community.webp') {
            heroPhoto.querySelectorAll('source').forEach((source) => source.remove());
            heroImage.setAttribute('src', cover.getAttribute('src'));
            const sizes = cover.getAttribute('srcset');
            if (sizes) heroImage.setAttribute('srcset', sizes);
            else heroImage.removeAttribute('srcset');
            heroImage.setAttribute('sizes', '(max-width: 48rem) 100vw, 67vw');
        }
    }

    const opening = document.querySelector('.home-story .story-layout--opening');
    const columns = opening?.querySelector(':scope > .story-columns');
    if (columns?.children.length === 2) {
        const [textColumn, imageColumn] = columns.children;
        const photo = imageColumn.querySelector(':scope > figure');
        const subtitle = textColumn.querySelector(':scope > h3');
        if (photo && subtitle) {
            const title = element('header', 'nas-opening-title');
            const split = element('div', 'nas-opening-content');
            const copy = element('div', 'nas-opening-copy');
            const stats = element('div', 'nas-stat-row');
            title.append(...textColumn.querySelectorAll(':scope > h2, :scope > h3'));
            stats.append(...columns.querySelectorAll('.story-stat'));
            copy.append(...textColumn.children);
            split.append(photo, copy);
            opening.classList.add('nas-home-opening');
            columns.replaceWith(title, split, stats, ...imageColumn.children);
        }
    }

    document.querySelectorAll('.story-layout--topics > .story-columns > .story-column').forEach((column) => {
        const [eyebrow, title] = column.querySelectorAll(':scope > h2');
        eyebrow?.classList.add('nas-topics-eyebrow');
        title?.classList.add('nas-topics-heading');
    });

    const seder = document.querySelector('.home-story .story-layout--seder');
    const sederCarousel = seder?.querySelector('.photo-carousel');
    const sederTitle = seder?.querySelector('h3');
    const sederControls = sederCarousel?.querySelector('.photo-carousel-controls');
    if (sederTitle && sederCarousel && sederControls) {
        const bar = element('header', 'nas-seder-bar');
        bar.append(sederTitle, sederControls);
        seder.prepend(bar, sederCarousel);
    }

    if (document.body.dataset.storyPage === 'about') {
        const sections = [...document.querySelectorAll('.entry-story .story-body > .story-section')];
        const intro = sections[0];
        const illustrated = sections.find((section) => section.querySelector('.story-photo-spread > figure'));
        const archivePhoto = illustrated?.querySelector('.story-photo-spread > figure');
        if (intro && archivePhoto) {
            const copy = element('div', 'nas-about-copy');
            copy.append(...intro.children);
            copy.querySelector('h2')?.classList.add('nas-about-kicker');
            const inset = archivePhoto.cloneNode(true);
            inset.removeAttribute('id');
            inset.removeAttribute('data-reveal-pending');
            inset.querySelectorAll('[data-reveal-pending]').forEach((node) => node.removeAttribute('data-reveal-pending'));
            inset.querySelectorAll('[id]').forEach((node) => node.removeAttribute('id'));
            inset.querySelector('img')?.setAttribute('alt', '');
            inset.querySelector('figcaption')?.remove();
            intro.append(copy, inset);
            intro.classList.add('nas-about-intro');
        }
        sections.forEach((section) => {
            if (!section.classList.contains('nasenyi-timeline')) return;
            section.classList.add('nas-history-row');
            const spread = section.querySelector(':scope > .story-photo-spread');
            if (spread) {
                spread.classList.add('nas-history-grid');
                spread.querySelector('figure')?.classList.add('nas-history-photo');
                return;
            }
            const figure = section.querySelector(':scope > figure');
            if (!figure) return;
            const grid = element('div', 'nas-history-grid');
            const copy = element('div', 'nas-history-copy');
            figure.classList.add('nas-history-photo');
            figure.remove();
            copy.append(...section.children);
            grid.append(copy, figure);
            section.append(grid);
        });
        const landGallery = document.querySelector('.entry-story .photo-carousel');
        const land = landGallery?.closest('.story-section');
        const landHeading = land?.querySelector(':scope > h2');
        const controls = landGallery?.querySelector('.photo-carousel-controls');
        if (landHeading && controls) {
            land.classList.add('nas-land-section');
            landHeading.classList.add('nas-land-heading');
            land.prepend(landHeading);
            landGallery.append(controls);
        }
    }

    const giving = document.querySelector('.contact-layout.nasenyi-donate');
    const givingForm = giving?.querySelector('form');
    const formTitle = givingForm?.querySelector('h2');
    const banner = giving?.previousElementSibling;
    if (formTitle && banner?.classList.contains('page-hero')) {
        const heading = element('header', 'wrapper nas-donation-heading');
        const title = element('h1', '');
        title.append(...formTitle.childNodes);
        const breadcrumb = banner.querySelector('.breadcrumbs');
        const subtitle = banner.querySelector('.page-hero-subtitle');
        if (breadcrumb) heading.append(breadcrumb);
        heading.append(title);
        formTitle.remove();
        if (subtitle) {
            subtitle.className = 'donation-intro-subtitle';
            const copy = giving.querySelector('.prose');
            copy?.querySelector('h2')?.after(subtitle);
        }
        banner.replaceWith(heading);
    }
}

document.addEventListener('DOMContentLoaded', () => requestAnimationFrame(() => {
    initializePhotoCarousels();
    initializeNasenyiDesign();
    arrangeApprovedLayouts();
}), { once: true });
