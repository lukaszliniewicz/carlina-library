/**
 * The product name the server configured, or the neutral default.
 *
 * A saved catalogue presentation name stays authoritative where it exists;
 * this is only the fallback for pages that have none.
 */
export const productName = (): string =>
    window.freeLibrarySettings?.product_name?.trim() || 'Carlina Library';
