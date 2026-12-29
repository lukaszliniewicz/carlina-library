/** The library's name and description, as the reader of this page sees them. */
import { useCallback } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useChangeSettings, useSettings } from '../contexts/SettingsContext';
import type { FreeLibraryPublicPresentation } from '../types';
import { productName } from '../utils/productName';

/** The primary subtag used to compare the page language with the served copy. */
const primaryLanguage = (language: string) => language.trim().toLowerCase().split(/[-_]/)[0] ?? '';

export interface LibraryPresentation {
    name: string;
    summary: string;
    /** Set only when the text is in another language than the page. */
    lang: string | undefined;
}

export function useLibraryPresentation(): LibraryPresentation {
    const settings = useSettings();
    // What was saved on this page stands in the bootstrap.
    const presentation = window.freeLibrarySettings?.presentation ?? settings.presentation;
    const language = presentation?.display_language ?? '';
    const page = primaryLanguage(document.documentElement.lang || '');
    return {
        name: presentation?.catalogue_name ?? productName(),
        summary:
            presentation?.catalogue_summary ??
            __(
                'Explore books, articles, recordings, and other resources in the library.',
                'free-library',
            ),
        lang: language && page && primaryLanguage(language) !== page ? language : undefined,
    };
}

/** Show a saved name and description everywhere on this page. */
export function useKeepPresentation() {
    const change = useChangeSettings();
    return useCallback(
        (stored: FreeLibraryPublicPresentation | null) => {
            // The save returns the stored source copy, which is the English
            // fallback until it is retranslated.
            const presentation = stored && { ...stored, display_language: 'en' };
            if (window.freeLibrarySettings) {
                window.freeLibrarySettings.presentationSource = stored;
                window.freeLibrarySettings.presentation = presentation;
            }
            change({ presentation, presentationSource: stored });
        },
        [change],
    );
}
