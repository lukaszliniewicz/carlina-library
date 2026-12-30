/** What has to be in wp-config.php before a folder can be added or a server connected. */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { ReactNode } from 'react';
import { secondaryButtonClass } from '../../ui/buttonStyles';
import { ConfigLine } from './ConfigLine';
import type { SourcesAnswer } from './sourcesClient';

const FOLDERS_LINE =
    "define( 'CARLINA_LIBRARY_SOURCE_ROOTS', array( 'books' => '/path/to/your/books' ) );";

/** A line with 32 random bytes. They are made here, so that the key is in no log of the site. */
const keyLine = (): string =>
    `define( 'CARLINA_LIBRARY_SECRETS_KEY', '${btoa(
        String.fromCharCode(...crypto.getRandomValues(new Uint8Array(32))),
    )}' );`;

function Page({
    title,
    onCancel,
    children,
}: {
    title: string;
    onCancel: () => void;
    children: ReactNode;
}) {
    const heading = useRef<HTMLHeadingElement>(null);
    useEffect(() => heading.current?.focus(), []);
    return (
        <section aria-labelledby="fl-prepare-site" className="max-w-2xl">
            <h2
                id="fl-prepare-site"
                ref={heading}
                tabIndex={-1}
                className="m-0 text-xl font-bold fl-text-text"
            >
                {title}
            </h2>
            <div className="mt-2">{children}</div>
            <button type="button" className={`${secondaryButtonClass} mt-6`} onClick={onCancel}>
                {__('Back', 'free-library')}
            </button>
        </section>
    );
}

export function AllowFolders({ onCancel }: { onCancel: () => void }) {
    return (
        <Page title={__('Add a folder on the server', 'free-library')} onCancel={onCancel}>
            <ConfigLine line={FOLDERS_LINE}>
                {__(
                    'First tell the site which folders on the server it may read. Add this line to wp-config.php with the full path of your folder, then load this page again. You can name several folders.',
                    'free-library',
                )}
            </ConfigLine>
        </Page>
    );
}

export function AllowServers({
    title,
    reason,
    onCancel,
}: {
    title: string;
    reason: SourcesAnswer['connect']['reason'];
    onCancel: () => void;
}) {
    const [line] = useState(keyLine);
    return (
        <Page title={title} onCancel={onCancel}>
            {reason === 'no_curl' ? (
                <p className="m-0 text-sm fl-text-text">
                    {__(
                        'The PHP of this site has no cURL, which the Library needs to talk to another server. Ask whoever runs the server to switch it on.',
                        'free-library',
                    )}
                </p>
            ) : (
                <ConfigLine line={line}>
                    {reason === 'invalid_key'
                        ? __(
                              'The key in wp-config.php cannot be used. Replace its line with this one, then load this page again.',
                              'free-library',
                          )
                        : __(
                              'First give the site a key, with which it locks away the passwords for other servers. Add this line to wp-config.php, then load this page again.',
                              'free-library',
                          )}{' '}
                    {__(
                        'Leave it there: with another key the servers have to be connected again.',
                        'free-library',
                    )}
                </ConfigLine>
            )}
        </Page>
    );
}
