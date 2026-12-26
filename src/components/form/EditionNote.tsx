/** In the item's editor: that a program made this file, and whether readers see it yet. */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useNotifications } from '../../contexts/NotificationsContext';
import { useSettings } from '../../contexts/SettingsContext';
import { editionPath, type EditionRecord } from '../../editions/edition';
import type { RightsDraft } from '../../editions/rights';
import { isCurrentEditorSession, readEditorSession } from '../../utils/editorSession';
import { getLibraryUrl } from '../../utils/libraryAccess';
import { createEditionsClient } from '../editions/editionsClient';
import { madeWith, openIt, whatItIs, whoBroughtIt, whoPublishedIt } from '../editions/editionWords';
import { PublishEdition, useFocusBack } from '../editions/PublishEdition';
import { SourcesError } from '../manage/sources/sourcesTransport';
import { errorSentence } from '../manage/sources/sourceWords';
import { secondaryButtonClass } from '../ui/buttonStyles';
import type { FileReaderOfferContext } from './useFileReaderOffer';

export function EditionNote({
    edition,
    waiting,
    versionId,
    sourceName,
    context,
    disabled,
}: {
    edition: EditionRecord;
    waiting: boolean;
    versionId: number;
    sourceName: string;
    context: FileReaderOfferContext | undefined;
    disabled: boolean;
}) {
    const settings = useSettings();
    const { notify } = useNotifications();
    const [busy, setBusy] = useState(false);
    /** Whether the server asked why the work may be published. */
    const [asked, setAsked] = useState(false);
    const { button, cancelled } = useFocusBack();
    const mounted = useRef(true);
    useEffect(() => {
        mounted.current = true;
        return () => {
            mounted.current = false;
        };
    }, []);

    const publish = async (rights: RightsDraft | null) => {
        const revision = context?.revision ?? null;
        const onPublished = context?.onPublished;
        if (busy || disabled || !context || !onPublished || revision === null) return;
        const session = readEditorSession(settings);
        const here = () => mounted.current && isCurrentEditorSession(session);
        setBusy(true);
        try {
            const answer = await createEditionsClient({
                rest_url: settings.rest_url ?? '',
                rest_nonce: session.nonce ?? '',
            }).publish(context.itemId, versionId, rights);
            if (!here()) return;
            onPublished({
                versionId,
                edition: answer.edition,
                previousRevision: revision,
                revision: answer.content_revision,
            });
            notify(
                edition.kind === 'audio'
                    ? __('Readers can listen to the audiobook now.', 'free-library')
                    : __('Readers can open the e-book now.', 'free-library'),
                'success',
            );
        } catch (error) {
            if (!here()) return;
            if (error instanceof SourcesError && error.code === 'edition_rights_missing')
                setAsked(true);
            else notify(errorSentence(error), 'error');
        } finally {
            if (mounted.current) setBusy(false);
        }
    };

    return (
        <div className="mb-4 rounded-lg border fl-border-border fl-bg-surface p-3 text-sm">
            {waiting && (
                <strong className="block">
                    {__('Readers do not see this file yet', 'free-library')}
                </strong>
            )}
            <span className={waiting ? 'mt-1 block' : 'block'}>
                {whatItIs(edition.kind, edition.source_format, sourceName)}
            </span>
            <span className="mt-1 block fl-text-muted">
                {madeWith(edition.made_with)} {whoBroughtIt(edition.brought)}{' '}
                {edition.published && whoPublishedIt(edition.published)}
            </span>
            {waiting && context && (
                <div className="mt-3 flex flex-wrap gap-2.5">
                    <a
                        href={getLibraryUrl(settings, editionPath(edition.kind, versionId))}
                        target="_blank"
                        rel="noreferrer"
                        className={secondaryButtonClass}
                    >
                        {openIt(edition.kind)}
                        <span className="sr-only">
                            {' '}
                            {__('(opens in a new tab)', 'free-library')}
                        </span>
                    </a>
                    {!asked && (
                        <button
                            ref={button}
                            type="button"
                            className={secondaryButtonClass}
                            disabled={busy || disabled || context.revision === null}
                            onClick={() => void publish(null)}
                        >
                            {__('Publish', 'free-library')}
                        </button>
                    )}
                </div>
            )}
            {waiting && asked && (
                <PublishEdition
                    busy={busy || disabled}
                    onPublish={(rights) => void publish(rights)}
                    onCancel={() => {
                        cancelled();
                        setAsked(false);
                    }}
                />
            )}
        </div>
    );
}
