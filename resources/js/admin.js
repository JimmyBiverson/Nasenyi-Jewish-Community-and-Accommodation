import Chart from 'chart.js/auto';

const reduced = matchMedia('(prefers-reduced-motion: reduce)');
const colors = ['#1556df', '#268a57', '#a77214'];

if (!reduced.matches && 'IntersectionObserver' in window) {
    const format = new Intl.NumberFormat();
    const observer = new IntersectionObserver((entries) => {
        for (const { target, isIntersecting } of entries) {
            if (!isIntersecting) continue;
            observer.unobserve(target);
            const value = Number(target.dataset.counter);
            if (!Number.isFinite(value) || value < 2) continue;
            const start = performance.now();
            const update = (now) => {
                const progress = reduced.matches ? 1 : Math.min((now - start) / 420, 1);
                target.textContent = format.format(Math.round(value * (1 - (1 - progress) ** 3)));
                if (progress < 1) requestAnimationFrame(update);
            };
            requestAnimationFrame(update);
        }
    });
    document.querySelectorAll('[data-counter]').forEach((counter) => observer.observe(counter));
}
for (const chart of document.querySelectorAll('[data-dashboard-chart]')) {
    const { labels, series, type } = JSON.parse(chart.querySelector('script').textContent);
    new Chart(chart.querySelector('canvas'), {
        type,
        data: { labels, datasets: Object.entries(series).map(([label, data], index) => ({
            label, data, borderColor: colors[index % colors.length],
            backgroundColor: colors[index % colors.length] + (type === 'line' ? '26' : ''),
            fill: type === 'line', tension: .25, pointRadius: 2, borderWidth: 2,
        })) },
        options: {
            responsive: true, maintainAspectRatio: false, animation: reduced.matches ? false : { duration: 400 },
            interaction: { mode: 'index', intersect: false },
            plugins: { legend: { display: Object.keys(series).length > 1, position: 'bottom' } },
            scales: { y: { beginAtZero: true, ticks: { precision: 0 } }, x: { ticks: { maxTicksLimit: 8 } } },
        },
    });
}
const shell = document.querySelector('[data-admin-shell]');
const toggle = document.querySelector('[data-sidebar-toggle]');
if (shell && toggle) {
    const setClosed = (closed) => {
        shell.toggleAttribute('data-sidebar-closed', closed);
        toggle.setAttribute('aria-expanded', String(!closed));
    };
    const mobile = matchMedia('(max-width: 850px)');
    setClosed(mobile.matches);
    mobile.addEventListener('change', ({ matches }) => setClosed(matches));
    toggle.addEventListener('click', () => setClosed(!shell.hasAttribute('data-sidebar-closed')));
}
for (const pulse of document.querySelectorAll('[data-pulse-url]')) {
    const accommodation = pulse.dataset.pulseScope === 'accommodation';
    const submissions = document.querySelector(accommodation
        ? '[data-website-alerts="accommodation"]'
        : '[data-website-alerts]:not([data-website-alerts="accommodation"])');
    const feed = accommodation ? null : document.querySelector('[data-live-feed]');
    let refreshing = false;
    let feedSignature = '';
    let websiteSignature = '';
    const number = new Intl.NumberFormat();
    const refresh = async () => {
        if (document.hidden || refreshing) return;
        refreshing = true;
        try {
            const response = await fetch(pulse.dataset.pulseUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (!response.ok) return;
            const { unread, active, recent, today, website } = await response.json();
            pulse.querySelector('[data-unread]').textContent = unread;
            if (today) {
                document.querySelectorAll('[data-live-active]').forEach((indicator) => { indicator.textContent = active; });
                document.querySelectorAll('[data-live-visits]').forEach((item) => { item.textContent = number.format(today.visits); });
                document.querySelectorAll('[data-live-views]').forEach((item) => { item.textContent = number.format(today.views); });
            }
            const currentWebsite = JSON.stringify(website);
            if (submissions && Array.isArray(website) && currentWebsite !== websiteSignature && !submissions.contains(document.activeElement)) {
                websiteSignature = currentWebsite;
                if (!website.length && accommodation) {
                    const empty = document.createElement('p');
                    empty.className = 'subtle';
                    empty.textContent = 'No reservation or enquiry notifications yet.';
                    submissions.replaceChildren(empty);
                } else {
                    submissions.replaceChildren(...website.map((entry) => {
                        const item = document.createElement('div');
                        item.className = 'notification-row';
                        const link = document.createElement('a');
                        link.href = entry.url;
                        link.textContent = entry.label;
                        const detail = document.createElement('p');
                        detail.textContent = 'Email ' + entry.delivery + ' · ' + entry.time;
                        item.append(link, detail);
                        return item;
                    }));
                }
            }
            const signature = JSON.stringify(recent);
            if (feed && signature !== feedSignature && !feed.contains(document.activeElement)) {
                feedSignature = signature;
                if (!recent.length) {
                    feed.textContent = 'New sessions appear here after visitors allow analytics.';
                    return;
                }
                feed.replaceChildren(...recent.map((entry) => {
                    const item = document.createElement('div');
                    item.className = 'notification-row';
                    const button = document.createElement('button');
                    button.className = 'link-button';
                    button.type = 'button';
                    button.dataset.sessionUrl = entry.url;
                    button.textContent = entry.label;
                    const detail = document.createElement('p');
                    detail.textContent = entry.context;
                    const time = document.createElement('small');
                    time.textContent = entry.time;
                    item.append(button, detail, time);
                    return item;
                }));
            }
        } catch {
            // Leave the last known counts visible.
        } finally {
            refreshing = false;
        }
    };
    refresh();
    setInterval(refresh, 5000);
    document.addEventListener('visibilitychange', refresh);
}
const drawer = document.querySelector('#visitor-drawer');
if (drawer) {
    let controller;
    const content = drawer.querySelector('[data-session-content]');
    const openSession = async (url) => {
        controller?.abort();
        controller = new AbortController();
        const { signal } = controller;
        if (!drawer.open) drawer.showModal();
        content.textContent = 'Loading visitor session…';
        try {
            const response = await fetch(url, { signal, headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (!response.ok) throw new Error('Session unavailable');
            const session = await response.json();
            if (signal.aborted) return;
            const title = document.createElement('h3');
            title.textContent = session.label;
            const fields = document.createElement('dl');
            for (const [label, value] of [
                ['Visitor type', session.type], ['Country', session.country], ['Device', session.device],
                ['Browser', session.browser], ['Platform', session.platform], ['Traffic source', session.source],
                ['Landing page', session.landing], ['Page views', session.views],
            ]) {
                const term = document.createElement('dt');
                const description = document.createElement('dd');
                term.textContent = label;
                description.textContent = value ?? 'Unknown';
                fields.append(term, description);
            }
            const history = document.createElement('ol');
            for (const entry of session.activity) {
                const row = document.createElement('li');
                row.textContent = entry.path + ' · ' + entry.time + ' EAT';
                history.append(row);
            }
            content.replaceChildren(title, fields, history);
        } catch {
            if (!signal.aborted) content.textContent = 'This visitor session could not be loaded.';
        }
    };
    drawer.addEventListener('close', () => controller?.abort());
    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-session-url]');
        if (button) openSession(button.dataset.sessionUrl);
    });
    if (drawer.dataset.initialSession) openSession(drawer.dataset.initialSession);
}
document.querySelector('[data-print]')?.addEventListener('click', () => window.print());

for (const config of document.querySelectorAll('[data-posts-config]')) {
    const preview = config.querySelector('[data-posts-preview]');
    const get = (key) => config.querySelector('[data-option=' + key + ']').value;
    const refresh = () => {
        preview.style.backgroundColor = get('background');
        preview.style.color = get('text');
        preview.style.borderRadius = Math.max(0, Math.min(48, Number(get('radius')))) + 'px';
        preview.style.fontFamily = get('font');
        preview.querySelector('[data-preview-label]').textContent = get('more_text') || 'Read story';
    };
    config.addEventListener('input', refresh);
    refresh();
}
