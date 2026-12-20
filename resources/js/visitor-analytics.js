const analytics = document.querySelector('[data-visitor-analytics]');
const protectedBrowser = navigator.globalPrivacyControl === true || [navigator.doNotTrack, window.doNotTrack].includes('1');

const eventId = () => {
    if (window.crypto?.randomUUID) return window.crypto.randomUUID();
    if (!window.crypto?.getRandomValues) return null;

    // getRandomValues is available on LAN HTTP where randomUUID is unavailable.
    const bytes = window.crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
    return [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-');
};

if (analytics && !protectedBrowser) {
    const key = 'nasenyi.analytics-consent';
    const dialog = analytics.querySelector('[data-analytics-dialog]');
    const preferences = analytics.querySelector('[data-analytics-preferences]');
    const send = (data) => fetch(analytics.dataset.visitorAnalytics, {
        method: 'POST', credentials: 'same-origin', keepalive: true,
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(data),
    }).catch(() => {});
    let tracked = false;
    const track = () => {
        if (tracked) return;
        const event = eventId();
        if (!event) return;
        tracked = true;
        const campaign = {};
        const search = new URLSearchParams(location.search);
        for (const key of ['source', 'medium', 'campaign']) {
            const value = search.get('utm_' + key);
            if (value && /^[a-z0-9_-]{1,50}$/i.test(value)) campaign[key] = value;
        }
        const referrer = document.referrer ? new URL(document.referrer) : null;
        send({ consent: true, event, path: location.pathname,
            referrer: referrer?.origin !== location.origin ? referrer?.hostname : null, ...campaign });
    };

    preferences.hidden = false;
    let choice;
    try { choice = localStorage.getItem(key); } catch { /* The selection still works for this page. */ }
    preferences.addEventListener('click', () => { if (!dialog.open) dialog.showModal(); });
    analytics.querySelectorAll('[data-analytics-choice]').forEach((button) => {
        button.addEventListener('click', () => {
            const next = button.dataset.analyticsChoice;
            try { localStorage.setItem(key, next); } catch { /* Respect the selection for this page. */ }
            dialog.close();
            if (next === 'granted') track();
            else send({ withdraw: true });
        });
    });
    if (choice === 'granted') track();
    else if (!choice) {
        dialog.show();
        dialog.addEventListener('cancel', () => { try { localStorage.setItem(key, 'denied'); } catch {} });
    }
}
