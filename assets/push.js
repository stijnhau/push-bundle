/*
 * Browser side of stijnhau/push-bundle: subscribes this browser to Web Push and saves the
 * subscription on the server. No UI: wire enable()/disable() to your own button or setting.
 *
 *     import { configFrom, enable, disable, sync, current } from '@stijnhau/push-bundle/push.js';
 *     const config = configFrom(document.querySelector('[data-push-public-key]'));
 *     await sync(config);              // on every page load: keeps the server's copy current
 *     await enable(config);            // on a click: asks permission, subscribes, saves
 *
 * config: {
 *     publicKey,                       // push_public_key()
 *     url,                             // path('stijnhau_push_subscribe')
 *     csrfToken, csrfHeader,           // csrf_token(<stijnhau_push.csrf_token_id>), default header X-CSRF-Token
 *     serviceWorker: '/sw.js',
 *     save: async (method, body) => {} // optional: replaces the POST/DELETE to url
 * }
 */
const SYNCED_KEY = 'stijnhau-push-synced-endpoint';

export function isSupported() {
    return 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
}

/** Reads data-push-public-key, data-push-url, data-push-csrf-token and data-push-csrf-header. */
export function configFrom(element) {
    const data = element?.dataset ?? {};

    return {
        publicKey: data.pushPublicKey || '',
        url: data.pushUrl || '',
        csrfToken: data.pushCsrfToken || '',
        csrfHeader: data.pushCsrfHeader || 'X-CSRF-Token',
    };
}

/**
 * This browser's subscription, or null. One made with old VAPID keys can't receive anything
 * any more: it's dropped and null returned.
 */
export async function current(config) {
    if (!isSupported() || !config.publicKey) {
        return null;
    }
    const registration = await register(config);
    const subscription = await registration.pushManager.getSubscription();
    if (subscription && !sameKey(subscription.options.applicationServerKey, toBytes(config.publicKey))) {
        await subscription.unsubscribe();
        remember(null);

        return null;
    }

    return subscription;
}

/** Asks for permission if needed, subscribes and saves. Null when the user said no. */
export async function enable(config) {
    if (!isSupported() || !config.publicKey) {
        return null;
    }
    if ('granted' !== await Notification.requestPermission()) {
        return null;
    }
    const registration = await register(config);
    const subscription = (await current(config)) ?? await registration.pushManager.subscribe({
        userVisibleOnly: true,
        applicationServerKey: toBytes(config.publicKey),
    });
    await save(config, 'POST', subscription.toJSON());
    remember(subscription.endpoint);

    return subscription;
}

export async function disable(config) {
    const subscription = await current(config);
    if (!subscription) {
        return;
    }
    await save(config, 'DELETE', { endpoint: subscription.endpoint });
    await subscription.unsubscribe();
    remember(null);
}

/**
 * For every page load. Once per session, makes sure the server has this browser's subscription
 * and for the user now logged in (shared computers); after a VAPID key change, subscribes again
 * if notifications are still allowed. Returns the subscription, or null.
 */
export async function sync(config) {
    if (!isSupported() || !config.publicKey) {
        return null;
    }
    const hadOne = !!(await (await register(config)).pushManager.getSubscription());
    const subscription = await current(config);
    if (!subscription) {
        return hadOne && 'granted' === Notification.permission ? enable(config) : null;
    }
    if (remembered() !== subscription.endpoint) {
        await save(config, 'POST', subscription.toJSON());
        remember(subscription.endpoint);
    }

    return subscription;
}

function register(config) {
    return navigator.serviceWorker.register(config.serviceWorker || '/sw.js');
}

async function save(config, method, body) {
    if (config.save) {
        return config.save(method, body);
    }
    const response = await fetch(config.url, {
        method,
        headers: { 'Content-Type': 'application/json', [config.csrfHeader || 'X-CSRF-Token']: config.csrfToken },
        body: JSON.stringify(body),
        credentials: 'same-origin',
    });
    if (!response.ok) {
        throw new Error(`Saving the push subscription failed (${response.status})`);
    }
}

// PushManager.subscribe() needs the VAPID public key as bytes, not the base64url string.
function toBytes(base64url) {
    const base64 = (base64url + '='.repeat((4 - (base64url.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');

    return Uint8Array.from(atob(base64), (c) => c.charCodeAt(0));
}

function sameKey(a, b) {
    return !!a && a.byteLength === b.byteLength && new Uint8Array(a).every((byte, i) => byte === b[i]);
}

function remember(endpoint) {
    try {
        endpoint ? sessionStorage.setItem(SYNCED_KEY, endpoint) : sessionStorage.removeItem(SYNCED_KEY);
    } catch {
        // Storage blocked: sync() just saves again next time.
    }
}

function remembered() {
    try {
        return sessionStorage.getItem(SYNCED_KEY);
    } catch {
        return null;
    }
}
