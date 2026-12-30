/** After the setup: what to do first. */
import { lazy, Suspense, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { RefObject } from 'react';
import { AllowFolders, AllowServers } from '../../components/manage/sources/PrepareSite';
import { primaryButtonClass, secondaryButtonClass } from '../../components/ui/buttonStyles';
import { LoadingStatus } from '../../components/ui/LoadingStatus';
import { useSettings } from '../../contexts/SettingsContext';
import type { Answers, SourceKind } from './answers';
import { WhoseWorkQuestion } from './WhoseWorkQuestion';

const ConnectAssistant = lazy(() => import('../../components/manage/ConnectAssistant'));

/** An address on this site with other parameters than it came with. */
const addressWith = (address: string, params: Record<string, string>): string => {
    const url = new URL(address, window.location.href);
    url.search = new URLSearchParams(params).toString();
    return url.href;
};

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
    const [assisted, setAssisted] = useState(false);
    const words: Record<SourceKind, string> = {
        folder: __('Choose folders on this server', 'free-library'),
        server: __('Connect your Nextcloud', 'free-library'),
        bucket: __('Connect S3 storage', 'free-library'),
    };
    if (preparing === 'folder') return <AllowFolders onCancel={() => setPreparing(null)} />;
    if (preparing) {
        return (
            <AllowServers
                title={words[preparing]}
                reason="no_key"
                onCancel={() => setPreparing(null)}
            />
        );
    }
    // The settings are at the front page of the site, where WordPress leads on from a page's number to its address.
    const home = settings.settings_url;
    const catalogue =
        home && pageId !== null ? addressWith(home, { page_id: String(pageId) }) : null;
    const sources = home && addressWith(home, { free_library_manage: '1', tab: 'sources' });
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
            <p className="m-0 mt-6 max-w-2xl fl-text-muted">
                {__(
                    'The settings say under Where files are kept where the files go that you upload: to this server, to Google Drive or to S3 storage.',
                    'free-library',
                )}
            </p>
            {answers.kind === 'personal_publisher' && <WhoseWorkQuestion />}
            <div className="mt-10 border-t fl-border-border pt-6">
                <h3 className="m-0 mb-2 text-lg font-bold fl-text-text">
                    {__('Do you work with an AI assistant?', 'free-library')}
                </h3>
                {assisted ? (
                    <Suspense fallback={<LoadingStatus label={__('Loading…', 'free-library')} />}>
                        <ConnectAssistant focused />
                    </Suspense>
                ) : (
                    <>
                        <p className="m-0 mb-4 max-w-2xl fl-text-muted">
                            {__(
                                'It can take in your books and check their details for you. You can also connect it later, in the settings under Assistants.',
                                'free-library',
                            )}
                        </p>
                        <button
                            type="button"
                            className={secondaryButtonClass}
                            onClick={() => setAssisted(true)}
                        >
                            {__('Connect an assistant', 'free-library')}
                        </button>
                    </>
                )}
            </div>
        </section>
    );
}
