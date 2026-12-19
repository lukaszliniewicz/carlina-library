/* IARF appearance contract 1.0.0. Classic, synchronous, dependency-free. */
(function (window, document) {
    'use strict';
    // A compatible or foreign owner is never replaced by a later script.
    if ('IARFAppearanceV1' in window) return;
    const script = document.currentScript;
    if (!script) return;
    const owner = script.getAttribute('data-iarf-owner');
    const scope = script.getAttribute('data-iarf-scope');
    const policy = script.getAttribute('data-iarf-storage-policy');
    // The host names its consent cookie; the IARF host's is the default.
    const consentCookie = script.getAttribute('data-iarf-consent-cookie') || 'iarf_cookie_consent';
    if (!owner || !['document', 'products'].includes(scope)) return;
    const key = 'iarf.appearance.v1';
    const listeners = new Set();
    const valid = (value) => ['system', 'light', 'dark'].includes(value);
    let media;
    try {
        media = window.matchMedia?.('(prefers-color-scheme: dark)');
    } catch {
        // System preference is optional; inaccessible media defaults to light.
    }
    const systemMode = () => (media?.matches ? 'dark' : 'light');
    // A policy that is neither allowed nor functional-consent (a conflict, an
    // unknown value) denies storage outright: consent cannot change it.
    const denied = policy !== 'allowed' && policy !== 'functional-consent';
    const permitted = () => {
        if (policy === 'allowed') return true;
        if (policy !== 'functional-consent') return false;
        try {
            const prefix = `${consentCookie}=`;
            const cookie = document.cookie.split(';').find((part) => part.trim().startsWith(prefix));
            if (!cookie) return false;
            const consent = JSON.parse(decodeURIComponent(cookie.trim().slice(prefix.length)));
            return consent?.version === '1.0' && consent.functional === true;
        } catch {
            return false;
        }
    };
    let permission = permitted();
    let localChoice = false;
    let preference = 'system';
    let persistence = permission ? 'available' : denied ? 'denied' : 'consent-required';
    const read = () => {
        try {
            const saved = window.localStorage.getItem(key);
            persistence = 'available';
            return valid(saved) ? saved : 'system';
        } catch {
            persistence = 'unavailable';
            return 'system';
        }
    };
    const write = () => {
        try {
            window.localStorage.setItem(key, preference);
            persistence = 'available';
        } catch {
            persistence = 'unavailable';
        }
    };
    if (permission) preference = read();
    let state = Object.freeze({
        preference,
        mode: preference === 'system' ? systemMode() : preference,
        persistence,
        revision: 0,
    });
    const metadata = () => {
        document.documentElement.setAttribute('data-iarf-preference', state.preference);
        document.documentElement.setAttribute('data-iarf-mode', state.mode);
    };
    const notify = (listener) => {
        try {
            listener(state);
        } catch {
            // Consumers own their failures; one subscriber cannot block another.
        }
    };
    const commit = () => {
        const mode = preference === 'system' ? systemMode() : preference;
        if (
            state.preference === preference &&
            state.mode === mode &&
            state.persistence === persistence
        )
            return;
        state = Object.freeze({ preference, mode, persistence, revision: state.revision + 1 });
        metadata();
        for (const listener of [...listeners]) notify(listener);
        window.dispatchEvent(new CustomEvent('iarf:appearance-change:v1', { detail: state }));
    };
    const revalidate = (emit = true) => {
        const allowed = permitted();
        if (allowed === permission) return;
        permission = allowed;
        if (!allowed) {
            try {
                window.localStorage.removeItem(key);
            } catch {
                // Revocation denies access even when removal is unavailable.
            }
            persistence = denied ? 'denied' : 'consent-required';
        } else if (localChoice) {
            write();
        } else {
            preference = read();
        }
        if (emit) commit();
    };
    const capability = Object.freeze({
        version: '1.0.0',
        owner,
        scope,
        getState: () => state,
        setPreference(value) {
            if (!valid(value)) return false;
            revalidate(false);
            // An unavailable write can be retried explicitly, without emitting
            // an event unless the persistence state really changes.
            if (value === preference && persistence !== 'unavailable') {
                commit();
                return true;
            }
            preference = value;
            localChoice = true;
            if (permission) write();
            commit();
            return true;
        },
        subscribe(listener) {
            if (typeof listener !== 'function') return () => {};
            listeners.add(listener);
            notify(listener);
            return () => listeners.delete(listener);
        },
    });
    window.IARFAppearanceV1 = capability;
    metadata();
    media?.addEventListener?.('change', () => {
        revalidate();
        commit();
    });
    window.addEventListener('iarf-cookie-consent-updated', revalidate);
    window.addEventListener('pageshow', revalidate);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') revalidate();
    });
    window.addEventListener('storage', (event) => {
        revalidate();
        if (!permission || (event.key !== key && event.key !== null)) return;
        try {
            if (event.storageArea !== window.localStorage) return;
        } catch {
            return;
        }
        preference = valid(event.newValue) ? event.newValue : 'system';
        localChoice = false;
        commit();
    });
})(window, document);
