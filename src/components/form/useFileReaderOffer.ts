import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { useSettings } from '../../contexts/SettingsContext';
import { useNotifications } from '../../contexts/NotificationsContext';
import { isCurrentEditorSession, readEditorSession } from '../../utils/editorSession';
import { createFileCommandKey, isWithdrawnFromReaders } from '../../utils/readerWithdrawal';
import type { EditionRecord } from '../../editions/edition';
import type { FileFormat } from './FileFormats';
import type { CopiedFile } from './useCopyIntoLibrary';

/** A committed withdraw or reinstate, for the editor to adopt. */
export interface ReaderOfferCommit {
    versionId: number;
    /** Set when the file was withdrawn; null when it was offered again. */
    withdrawnAt: string | null;
    previousRevision: number;
    expectedRevision: number;
}

/** An edition that was published from the editor, for it to adopt. */
export interface PublishedEdition {
    versionId: number;
    edition: EditionRecord;
    previousRevision: number;
    revision: number;
}

/** What the file list needs to withdraw saved files from readers. */
export interface FileReaderOfferContext {
    itemId: number;
    /** Stored item revision the command must match; null while unknown or in conflict. */
    revision: number | null;
    /** Versions stored on this item when the editor loaded; only these can be changed. */
    savedVersionIds: readonly number[];
    onCommitted: (commit: ReaderOfferCommit) => void;
    /** Takes over that a file which a program made is published. */
    onPublished?: (published: PublishedEdition) => void;
    /** Takes over a file that was copied from its source into the Library. */
    onCopied?: (copied: CopiedFile) => void;
}

type ReaderOfferOperation = 'withdraw' | 'reinstate';

interface ReaderOfferReceipt {
    expectedRevision: number;
    withdrawnAt: string | null;
}

const readReceipt = (
    value: unknown,
    operation: ReaderOfferOperation,
    itemId: number,
    versionId: number,
): ReaderOfferReceipt | null => {
    if (!value || typeof value !== 'object') return null;
    const receipt = value as Record<string, unknown>;
    const revision = receipt.expected_revision;
    if (
        receipt.command !== `files/${operation}` ||
        receipt.item_id !== itemId ||
        receipt.version_id !== versionId ||
        receipt.withdrawn !== (operation === 'withdraw') ||
        typeof revision !== 'number' ||
        !Number.isSafeInteger(revision) ||
        revision < 1
    )
        return null;
    if (operation === 'reinstate') return { expectedRevision: revision, withdrawnAt: null };
    return typeof receipt.withdrawn_at === 'string' && receipt.withdrawn_at !== ''
        ? { expectedRevision: revision, withdrawnAt: receipt.withdrawn_at }
        : null;
};

const errorMessage = (error: unknown): string => {
    const failure = (error && typeof error === 'object' ? error : {}) as {
        code?: unknown;
        message?: unknown;
    };
    if (failure.code === 'item_revision_conflict')
        return __(
            'This item changed since the editor loaded. Reload the editor, then try again.',
            'free-library',
        );
    return typeof failure.message === 'string' && failure.message.trim() !== ''
        ? failure.message
        : __('The file could not be changed. Try again.', 'free-library');
};

const roleOf = (row: FileFormat): string => row.version_role || 'main';
const isPrimary = (row: FileFormat): boolean => Boolean(Number(row.is_primary));

/**
 * Withdraw a saved file from readers, or offer it again, through the item
 * file commands. One command runs at a time; the editor adopts the new
 * revision through `onCommitted`.
 */
export function useFileReaderOffer(context: FileReaderOfferContext | undefined) {
    const settings = useSettings();
    const { notify, confirm } = useNotifications();
    const [pendingId, setPendingId] = useState<number | null>(null);
    const inFlight = useRef(false);
    const mounted = useRef(true);
    useEffect(() => {
        mounted.current = true;
        return () => {
            mounted.current = false;
        };
    }, []);

    const changeable = (row: FileFormat): boolean => {
        const id = Number(row.id);
        return (
            context !== undefined &&
            context.itemId > 0 &&
            context.revision !== null &&
            Number.isSafeInteger(id) &&
            id > 0 &&
            context.savedVersionIds.includes(id)
        );
    };

    const canWithdraw = (row: FileFormat): boolean =>
        changeable(row) &&
        (row.readiness_status || 'ready') === 'ready' &&
        !isWithdrawnFromReaders(row) &&
        !isPrimary(row) &&
        roleOf(row) !== 'subtitle';

    const canReinstate = (row: FileFormat): boolean =>
        changeable(row) && isWithdrawnFromReaders(row);

    const run = async (row: FileFormat, operation: ReaderOfferOperation): Promise<void> => {
        if (!context || inFlight.current) return;
        const allowed = operation === 'withdraw' ? canWithdraw(row) : canReinstate(row);
        const revision = context.revision;
        const versionId = Number(row.id);
        if (!allowed || revision === null) return;
        if (operation === 'withdraw') {
            const confirmed = await confirm({
                title: __('Withdraw this file from readers?', 'free-library'),
                message: __(
                    'Item pages, the catalogue and new course links will stop offering it. Courses that already use it keep opening it, and you can offer it to readers again at any time.',
                    'free-library',
                ),
                confirmLabel: __('Withdraw from readers', 'free-library'),
            });
            if (!confirmed || !mounted.current) return;
        }
        const session = readEditorSession(settings);
        const { itemId, onCommitted } = context;
        inFlight.current = true;
        setPendingId(versionId);
        try {
            const response = await apiFetch<unknown>({
                path: `items/${itemId}/files/${operation}`,
                method: 'POST',
                headers: { 'X-WP-Nonce': session.nonce },
                data: {
                    version_id: versionId,
                    expected_revision: revision,
                    idempotency_key: createFileCommandKey(),
                },
            });
            if (!mounted.current || !isCurrentEditorSession(session)) return;
            const receipt = readReceipt(response, operation, itemId, versionId);
            if (receipt === null) {
                notify(
                    __(
                        'The change could not be confirmed. Reload the editor to see the current files.',
                        'free-library',
                    ),
                    'error',
                );
                return;
            }
            onCommitted({
                versionId,
                withdrawnAt: receipt.withdrawnAt,
                previousRevision: revision,
                expectedRevision: receipt.expectedRevision,
            });
            notify(
                operation === 'withdraw'
                    ? __('The file is withdrawn from readers.', 'free-library')
                    : __('The file is offered to readers again.', 'free-library'),
                'success',
            );
        } catch (error) {
            if (mounted.current && isCurrentEditorSession(session))
                notify(errorMessage(error), 'error');
        } finally {
            inFlight.current = false;
            if (mounted.current) setPendingId(null);
        }
    };

    return { pendingId, canWithdraw, canReinstate, run };
}
