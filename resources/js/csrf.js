/**
 * Shared Fetch API helper: reads the CSRF token from the layout's <meta> tag
 * and attaches it as the X-CSRF-TOKEN header on every non-GET request.
 * No Axios/jQuery — plain fetch() only, per project constraints.
 */

function getCsrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') : null;
}

export function fetchJson(url, options = {}) {
    const method = (options.method || 'GET').toUpperCase();
    const headers = {
        Accept: 'application/json',
        ...(options.body ? { 'Content-Type': 'application/json' } : {}),
        ...options.headers,
    };

    if (method !== 'GET' && method !== 'HEAD') {
        const token = getCsrfToken();
        if (token) {
            headers['X-CSRF-TOKEN'] = token;
        }
    }

    return fetch(url, { ...options, headers, credentials: 'same-origin' });
}
