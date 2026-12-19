interface LibraryAccessSettings {
    library_page_url?: string;
    login_url?: string;
}

/** Presentation of this response only; delivery still reauthorizes every request. */
export const canReadLibraryItemContent = (item: unknown): boolean => {
    if (item === null || typeof item !== 'object' || Array.isArray(item)) return false;
    const capabilities: unknown = (item as Record<string, unknown>).capabilities;
    return (
        capabilities !== null &&
        typeof capabilities === 'object' &&
        !Array.isArray(capabilities) &&
        (capabilities as Record<string, unknown>).read_content === true
    );
};

export const getLibraryUrl = (settings: LibraryAccessSettings, path: string) => {
    const configuredBase = String(settings.library_page_url || '').trim();
    if (!configuredBase) return '';

    const base = configuredBase.replace(/\/?$/, '/');
    const relativePath = path.replace(/^\//, '');

    if (typeof window === 'undefined') {
        return `${base}${relativePath}`;
    }

    try {
        return new URL(relativePath, new URL(base, window.location.origin)).toString();
    } catch {
        return `${base}${relativePath}`;
    }
};

export const getLoginUrl = (baseLoginUrl?: string, redirectUrl?: string) => {
    const base = String(baseLoginUrl || '/wp-login.php');
    let destination = redirectUrl || (typeof window !== 'undefined' ? window.location.href : '');

    if (!destination) return base;

    const origin = typeof window !== 'undefined' ? window.location.origin : 'http://localhost';
    try {
        // Encoding a fragment into redirect_to would send its bearer token to
        // the login server. Keep ordinary reader queries and anchors intact.
        const returnUrl = new URL(destination, origin);
        let changed = returnUrl.searchParams.has('share_token');
        returnUrl.searchParams.delete('share_token');
        const hash = returnUrl.hash.slice(1);
        if (hash.includes('=')) {
            const params = new URLSearchParams(hash);
            if (params.has('share_token')) {
                params.delete('share_token');
                returnUrl.hash = params.toString();
                changed = true;
            }
        }
        if (changed) destination = returnUrl.toString();
    } catch {
        return base;
    }

    try {
        const loginUrl = new URL(base, origin);
        loginUrl.searchParams.set('redirect_to', destination);
        return loginUrl.toString();
    } catch {
        const separator = base.includes('?') ? '&' : '?';
        return `${base}${separator}redirect_to=${encodeURIComponent(destination)}`;
    }
};
