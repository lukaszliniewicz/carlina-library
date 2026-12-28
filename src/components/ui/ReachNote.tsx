/** Said where the library's address opens on this computer alone, or without HTTPS. */
import { __, sprintf } from '@wordpress/i18n';

const GUIDE = 'https://github.com/lukaszliniewicz/carlina-library/blob/main/docs/ACCESS.md';

export const onThisComputerOnly = (host = window.location.hostname) =>
    /^(localhost|127(\.\d{1,3}){3}|\[::1\]|.+\.localhost)\.?$/.test(host);

export const withoutHttps = () => window.location.protocol !== 'https:';

/** The way to the guide, in a sentence of its own. */
export function ReachGuide() {
    return (
        <a href={GUIDE} target="_blank" rel="noreferrer" className="font-bold fl-text-link">
            {__('How to reach the library from elsewhere', 'free-library')}
        </a>
    );
}

/** Beside an address that is about to be given to somebody. */
export function ReachNote({ url }: { url: string }) {
    // The library's own address counts, which need not be the one this page was opened at.
    const { hostname, origin } = new URL(url, window.location.href);
    if (!onThisComputerOnly(hostname)) return null;
    return (
        <p className="m-0 text-sm fl-text-warning">
            {sprintf(
                /* translators: %s: address of the library, such as http://localhost:8080. */
                __(
                    'The library answers at %s, which opens on this computer only. Nobody else can use this address yet.',
                    'free-library',
                ),
                origin,
            )}{' '}
            <ReachGuide />
        </p>
    );
}
