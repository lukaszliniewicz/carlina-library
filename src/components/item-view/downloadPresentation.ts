import { __, sprintf } from '@wordpress/i18n';

/** Shared labels for the same checked root/sidebar download row. */
export function getItemDownloadActionLabel(file: {
    readonly external: boolean;
    readonly format: string;
    readonly formatTotal: number;
    readonly occurrence: number;
}): string {
    if (file.external) return __('Visit', 'free-library');
    if (!file.format) return __('Download', 'free-library');
    if (file.formatTotal > 1) {
        // translators: 1: file format such as PDF or EPUB. 2: copy number.
        return sprintf(__('Download %1$s (%2$d)', 'free-library'), file.format, file.occurrence);
    }
    // translators: %s is a short file format, such as PDF.
    return sprintf(__('Download %s', 'free-library'), file.format);
}
