/** After the setup: what to do first. */
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { RefObject } from 'react';
import { AllowFolders, AllowServers } from '../../components/manage/sources/PrepareSite';
import { primaryButtonClass, secondaryButtonClass } from '../../components/ui/buttonStyles';
import { useSettings } from '../../contexts/SettingsContext';
import type { Answers, SourceKind } from './answers';

/** The page by its number: WordPress leads on to its address. This screen has the site's own address. */
const pageAddress = (pageId: number | null): string | null =>
    pageId === null
        ? null
        : `${window.location.origin}${window.location.pathname}?page_id=${pageId}`;

export function Done({
    answers,
    pageId,
    heading,
}: {
    answers: Answers;
    pageId: number | null;
    heading: RefObject<HTMLHeadingElement>;
}) {
    const settings = useSettings();
    const canAdd = settings.can_manage_sources === true;
    const [preparing, setPreparing] = useState<SourceKind | null>(null);
    if (preparing === 'folder') return <AllowFolders onCancel={() => setPreparing(null)} />;
    if (preparing) return <AllowServers reason="no_key" onCancel={() => setPreparing(null)} />;
    const catalogue = pageAddress(pageId);
    // The Sources tab is part of this page, and asks what has to be asked.
    const sources = `${window.location.pathname}?${new URLSearchParams({
        ...Object.fromEntries(new URLSearchParams(window.location.search)),
        tab: 'sources',
    }).toString()}`;
    const words: Record<SourceKind, string> = {
        folder: __('Choose folders on this server', 'free-library'),
        server: __('Connect your Nextcloud', 'free-library'),
    };
    return (
        <section aria-labelledby="fl-setup-done">
            <h2
                id="fl-setup-done"
                ref={heading}
                tabIndex={-1}
                className="m-0 text-2xl font-bold break-words fl-text-text"
            >
                {sprintf(
                    /* translators: %s: name of the library. */
                    __('%s is ready', 'free-library'),
                    answers.name,
                )}
            </h2>
            <p className="m-0 mt-2 mb-6 max-w-2xl fl-text-muted">
                {answers.sources.length > 0
                    ? __('Now show the library where your books are.', 'free-library')
                    : __('Open the catalogue to add the first book.', 'free-library')}
            </p>
            <div className="flex flex-wrap gap-3">
                {answers.sources.map((source, index) => {
                    const look = index === 0 ? primaryButtonClass : secondaryButtonClass;
                    return canAdd ? (
                        <a key={source} href={sources} className={look}>
                            {words[source]}
                        </a>
                    ) : (
                        <button
                            key={source}
                            type="button"
                            className={look}
                            onClick={() => setPreparing(source)}
                        >
                            {words[source]}
                        </button>
                    );
                })}
                {catalogue && (
                    <a
                        href={catalogue}
                        className={
                            answers.sources.length ? secondaryButtonClass : primaryButtonClass
                        }
                    >
                        {__('Open the catalogue', 'free-library')}
                    </a>
                )}
            </div>
        </section>
    );
}
