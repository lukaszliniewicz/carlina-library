import { useId, useLayoutEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import Modal from '../Modal';
import { useNotifications } from '../../contexts/NotificationsContext';
import { useSettings } from '../../contexts/SettingsContext';
import { dangerButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import {
    isCurrentEditorSession,
    readEditorSession,
    type EditorSession,
} from '../../utils/editorSession';
import { libraryRestTransport } from '../../utils/libraryRestTransport';
import { isLibraryReadSessionError } from '../../utils/libraryReadRequest';
import {
    isAuthorMergeResult,
    isConfirmedAuthorMerge,
    readMergeAuthorId,
} from '../../utils/authorMergeCompletion';

interface MergeAuthorChoice {
    id: number | string;
    name: string;
    author_type?: string;
}

interface Props {
    isOpen: boolean;
    onClose: () => void;
    authorsToMerge: MergeAuthorChoice[];
    onSuccess: () => void;
    isCurrentScope: () => boolean;
}

type Phase = 'idle' | 'confirming' | 'merging' | 'unconfirmed' | 'done';
type Failure = 'session' | 'unconfirmed' | 'completion';

const MergeAuthorsDialog = ({
    onClose,
    authorsToMerge,
    onSuccess,
    isCurrentScope,
    session,
    restUrl,
}: Props & { session: EditorSession; restUrl: string | undefined }) => {
    const idPrefix = useId();
    const [primaryId, setPrimaryId] = useState<number | null>(null);
    const [makePseudonyms, setMakePseudonyms] = useState(true);
    const [state, setState] = useState<Phase>('idle');
    const [error, setError] = useState<Failure | null>(null);
    const phase = useRef<Phase>('idle');
    const mounted = useRef(false);
    const expected = useRef({ ...session, restUrl }).current;
    const callbacks = useRef({ onClose, onSuccess, isCurrentScope });
    useLayoutEffect(() => {
        callbacks.current = { onClose, onSuccess, isCurrentScope };
    }, [onClose, onSuccess, isCurrentScope]);
    useLayoutEffect(() => {
        mounted.current = true;
        return () => {
            mounted.current = false;
        };
    }, []);
    const current = () => {
        if (
            !mounted.current ||
            !isCurrentEditorSession(expected) ||
            window.freeLibrarySettings?.rest_url !== expected.restUrl
        )
            return false;
        try {
            return callbacks.current.isCurrentScope() === true;
        } catch {
            return false;
        }
    };
    const changePhase = (next: Phase) => {
        phase.current = next;
        setState(next);
    };
    const refuse = (kind: Failure) => {
        if (!mounted.current) return;
        changePhase('unconfirmed');
        setError(kind);
    };
    const { notify, confirm } = useNotifications();
    const choices = authorsToMerge.map((author) => ({ author, id: readMergeAuthorId(author.id) }));
    const choiceIds = choices.map(({ id }) => id);
    const selectionValid =
        choiceIds.length > 1 &&
        choiceIds.length <= 101 &&
        choiceIds.every((id) => id !== null) &&
        new Set(choiceIds).size === choiceIds.length;

    const handleMerge = async () => {
        if (
            phase.current !== 'idle' ||
            !primaryId ||
            !selectionValid ||
            !choiceIds.includes(primaryId)
        )
            return;
        if (!current()) {
            refuse('session');
            return;
        }
        const idsToMerge = choiceIds.filter((id): id is number => id !== null && id !== primaryId);
        changePhase('confirming');
        setError(null);
        let accepted = false;
        try {
            accepted = await confirm({
                message: __('Are you sure? This cannot be undone.', 'free-library'),
                destructive: true,
                confirmLabel: __('Merge Selected', 'free-library'),
                cancelLabel: __('Cancel', 'free-library'),
            });
        } catch {
            /* A failed confirmation never dispatches. */
        }
        if (!mounted.current) return;
        if (!current()) {
            refuse('session');
            return;
        }
        if (!accepted) {
            changePhase('idle');
            return;
        }
        changePhase('merging');
        let reply: Awaited<ReturnType<typeof libraryRestTransport>>;
        try {
            reply = await libraryRestTransport({
                restUrl: expected.restUrl ?? '',
                path: 'authors/merge',
                method: 'POST',
                headers: { 'X-WP-Nonce': expected.nonce },
                data: {
                    primary_id: primaryId,
                    merge_ids: idsToMerge,
                    make_pseudonyms: makePseudonyms,
                },
            });
        } catch {
            refuse(current() ? 'unconfirmed' : 'session');
            return;
        }
        if (!mounted.current) return;
        if (!current()) {
            refuse('session');
            return;
        }
        const completionIncomplete =
            !reply.ok &&
            reply.status === 500 &&
            isConfirmedAuthorMerge(reply.data, primaryId, idsToMerge);
        if (
            !completionIncomplete &&
            !(reply.ok && reply.status === 200 && isAuthorMergeResult(reply.data, primaryId))
        ) {
            refuse(
                reply.status === 403 && isLibraryReadSessionError(reply.data)
                    ? 'session'
                    : 'unconfirmed',
            );
            return;
        }
        changePhase('done');
        try {
            if (completionIncomplete) {
                notify(
                    __(
                        'Authors were merged, but final processing could not be confirmed. Review the author list before continuing.',
                        'free-library',
                    ),
                    'info',
                );
            }
            if (current()) callbacks.current.onSuccess();
            if (current()) callbacks.current.onClose();
        } catch {
            if (current()) setError('completion');
        }
    };
    const isMerging = state === 'confirming' || state === 'merging';
    const blocked = state !== 'idle';
    const failures = {
        session: __(
            'The session changed. Reload and check the author list before merging again.',
            'free-library',
        ),
        unconfirmed: __(
            'The merge could not be confirmed. Reload and check the author list before trying again.',
            'free-library',
        ),
        completion: __(
            'The authors were merged, but the view could not be refreshed. Reload the author list before continuing.',
            'free-library',
        ),
    };

    return (
        <Modal
            title={__('Merge Authors', 'free-library')}
            isOpen
            onClose={isMerging ? () => undefined : onClose}
        >
            <div className="space-y-4">
                {error && (
                    <p role="alert" className="fl-text-danger">
                        {failures[error]}
                    </p>
                )}
                <p className="fl-text-muted">
                    {__(
                        'Select the primary author profile. All other profiles selected will be deleted, and their items will be moved to the primary author.',
                        'free-library',
                    )}
                </p>

                <div className="fl-bg-sunken border fl-border-border rounded max-h-60 overflow-y-auto">
                    {choices.map(({ author, id }) => (
                        <label
                            htmlFor={`${idPrefix}-primary-author-${author.id}`}
                            key={author.id}
                            className={`flex items-center p-3 border-b fl-border-border last:border-0 cursor-pointer hover:fl-bg-selection ${id !== null && primaryId === id ? 'fl-bg-selection' : ''}`}
                        >
                            <input
                                id={`${idPrefix}-primary-author-${author.id}`}
                                type="radio"
                                name="primary_author"
                                value={author.id}
                                checked={id !== null && primaryId === id}
                                onChange={() => setPrimaryId(id)}
                                disabled={id === null || blocked}
                                className="mr-3 h-4 w-4 fl-text-link"
                            />
                            <div className="flex-grow">
                                <span className="font-bold block">{author.name}</span>
                                <span className="text-xs fl-text-muted">
                                    ID: {author.id} • {author.author_type}
                                </span>
                            </div>
                            {id !== null && primaryId === id && (
                                <span className="text-xs font-bold fl-text-link uppercase fl-bg-selection px-2 py-1 rounded">
                                    {__('Primary', 'free-library')}
                                </span>
                            )}
                        </label>
                    ))}
                </div>

                <div className="fl-bg-warning-surface p-4 rounded border fl-border-border">
                    <label
                        htmlFor="merge-save-pseudonyms"
                        aria-label={__('Save merged names as pseudonyms', 'free-library')}
                        className="flex items-start cursor-pointer"
                    >
                        <input
                            id="merge-save-pseudonyms"
                            type="checkbox"
                            checked={makePseudonyms}
                            disabled={blocked}
                            onChange={(e) => setMakePseudonyms(e.target.checked)}
                            className="mr-3 h-5 w-5 fl-text-warning mt-0.5"
                        />
                        <div>
                            <span className="block font-bold fl-text-warning">
                                {__('Save merged names as Pseudonyms', 'free-library')}
                            </span>
                            <span className="text-sm fl-text-warning">
                                {__(
                                    "Items currently linked to merged authors will display their specific name but link to the Primary Author's profile.",
                                    'free-library',
                                )}
                            </span>
                        </div>
                    </label>
                </div>

                <div className="flex justify-end gap-2 pt-4 border-t">
                    <button className={secondaryButtonClass} onClick={onClose} disabled={isMerging}>
                        {__('Cancel', 'free-library')}
                    </button>
                    <button
                        className={dangerButtonClass}
                        onClick={handleMerge}
                        disabled={
                            !primaryId ||
                            !choiceIds.includes(primaryId) ||
                            !selectionValid ||
                            blocked
                        }
                    >
                        {isMerging
                            ? __('Merging...', 'free-library')
                            : __('Merge Selected', 'free-library')}
                    </button>
                </div>
            </div>
        </Modal>
    );
};

const MergeAuthorsModal = (props: Props) => {
    const settings = useSettings();
    const session = readEditorSession(settings);
    const restUrl = settings?.rest_url;
    if (!props.isOpen) return null;
    if (!isCurrentEditorSession(session) || window.freeLibrarySettings?.rest_url !== restUrl)
        return (
            <Modal title={__('Merge Authors', 'free-library')} isOpen onClose={props.onClose}>
                <p role="alert">
                    {__(
                        'Your session is unavailable. Reload the library to continue.',
                        'free-library',
                    )}
                </p>
            </Modal>
        );
    const scope = JSON.stringify([
        session.isLoggedIn,
        session.userId,
        session.nonce,
        restUrl,
        props.authorsToMerge.map(({ id, name, author_type: authorType }) => [
            readMergeAuthorId(id),
            name,
            authorType,
        ]),
    ]);
    return <MergeAuthorsDialog key={scope} {...props} session={session} restUrl={restUrl} />;
};

export default MergeAuthorsModal;
