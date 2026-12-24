import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useSettings } from '../../contexts/SettingsContext';
import { useNotifications } from '../../contexts/NotificationsContext';
import { isCurrentEditorSession, readEditorSession } from '../../utils/editorSession';
import { createSend, isRecord, SourcesError } from '../manage/sources/sourcesTransport';
import { readEditorVersions } from './editorMediaResponse';
import type { FileFormat } from './FileFormats';
import type { FileReaderOfferContext } from './useFileReaderOffer';

/** A file that is in the Library's own storage now, for the editor to adopt. */
export interface CopiedFile {
    file: FileFormat;
    previousRevision: number;
    revision: number;
}

interface CopyAnswer {
    state: 'copied' | 'copying' | 'failed';
    /** Why it failed, as a sentence. */
    reason: string | null;
    content_revision: number;
    version: unknown;
}

/** The server works on the copy during the request, so there is little to wait for between two. */
const PAUSE_MS = 1000;

const isAnswer = (value: unknown): value is CopyAnswer =>
    isRecord(value) &&
    typeof value.content_revision === 'number' &&
    (value.state === 'copying' ||
        value.state === 'failed' ||
        (value.state === 'copied' && isRecord(value.version)));

/**
 * Copy a file that is read from a source into the Library. A large one takes several
 * requests; each goes on where the last one stopped.
 */
export function useCopyIntoLibrary(context: FileReaderOfferContext | undefined) {
    const settings = useSettings();
    const { notify } = useNotifications();
    const [copyingId, setCopyingId] = useState<number | null>(null);
    const mounted = useRef(true);
    useEffect(() => {
        mounted.current = true;
        return () => {
            mounted.current = false;
        };
    }, []);

    const canCopy = (row: FileFormat): boolean =>
        context?.onCopied !== undefined &&
        context.revision !== null &&
        row.source_type === 'source_object' &&
        !row.file_gone &&
        context.savedVersionIds.includes(Number(row.id));

    const copy = async (row: FileFormat): Promise<void> => {
        const revision = context?.revision ?? null;
        const onCopied = context?.onCopied;
        if (copyingId !== null || !onCopied || revision === null || !canCopy(row)) return;
        const versionId = Number(row.id);
        const session = readEditorSession(settings);
        const send = createSend({
            rest_url: settings.rest_url ?? '',
            rest_nonce: session.nonce ?? '',
        });
        const here = () => mounted.current && isCurrentEditorSession(session);
        setCopyingId(versionId);
        try {
            for (;;) {
                const answer = await send('POST', 'source-links/copy', isAnswer, {
                    version_id: versionId,
                });
                if (!here()) return;
                if (answer.state === 'failed')
                    throw new SourcesError('failed', answer.reason ?? '');
                if (answer.state === 'copied') {
                    const [file] = readEditorVersions([answer.version]);
                    if (file?.id !== versionId) throw new SourcesError('malformed');
                    onCopied({
                        file,
                        previousRevision: revision,
                        revision: answer.content_revision,
                    });
                    notify(__('The file is in the Library now.', 'free-library'), 'success');
                    return;
                }
                await new Promise((resolve) => {
                    window.setTimeout(resolve, PAUSE_MS);
                });
                if (!here()) return;
            }
        } catch (error) {
            if (here())
                notify(
                    (error instanceof SourcesError && error.message) ||
                        __('The file could not be copied. Try again.', 'free-library'),
                    'error',
                );
        } finally {
            if (mounted.current) setCopyingId(null);
        }
    };

    return { copyingId, canCopy, copy };
}
