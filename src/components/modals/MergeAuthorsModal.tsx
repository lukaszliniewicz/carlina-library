import { useEffect, useId, useLayoutEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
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
import AddPerson from './merge/AddPerson';
import MergeChanges, { aboutPerson } from './merge/MergeChanges';
import { bestToKeep, mergeRequest } from './merge/mergeLook';
import { useMergeLook } from './merge/useMergeLook';

interface MergeAuthorChoice {
    id: number | string;
    /** Empty when only the number is known, as from an address. */
    name: string;
}

interface Props {
    isOpen: boolean;
    onClose: () => void;
    authorsToMerge: MergeAuthorChoice[];
    onSuccess: () => void;
    isCurrentScope: () => boolean;
}

type Phase = 'idle' | 'confirming' | 'merging' | 'unconfirmed' | 'done';
type Failure = 'session' | 'unconfirmed' | 'completion' | 'changed' | 'refused';

/** One who remains and a hundred who are merged, as the server allows. */
const MOST = 101;

const hasCode = (value: unknown, code: string) =>
    value !== null && typeof value === 'object' && 'code' in value && value.code === code;
const isChanged = (value: unknown) =>
    hasCode(value, 'author_merge_changed') || hasCode(value, 'author_merge_failed');
const isBusy = (value: unknown) => hasCode(value, 'author_merge_busy');

const MergeAuthorsDialog = ({
    onClose,
    authorsToMerge,
    onSuccess,
    isCurrentScope,
    session,
    restUrl,
}: Props & { session: EditorSession; restUrl: string | undefined }) => {
    const idPrefix = useId();
    const [picked, setPicked] = useState<number | null>(null);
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
    /** Records that were looked up here, under a name that the list did not show. */
    const [added, setAdded] = useState<MergeAuthorChoice[]>([]);
    const choices = [...authorsToMerge, ...added].map((author) => ({
        author,
        id: readMergeAuthorId(author.id),
    }));
    const choiceIds = choices.map(({ id }) => id);
    const selectionValid =
        choiceIds.length > 1 &&
        choiceIds.length <= MOST &&
        choiceIds.every((id) => id !== null) &&
        new Set(choiceIds).size === choiceIds.length;
    // Until somebody chooses, or the look says which one speaks for staying, it is the first.
    const primaryId = picked ?? choiceIds[0] ?? null;
    const idsToMerge = choiceIds.filter((id): id is number => id !== null && id !== primaryId);
    const looked = useMergeLook(
        { restUrl: expected.restUrl ?? '', nonce: expected.nonce },
        selectionValid && primaryId !== null
            ? { primary: primaryId, others: idsToMerge, keepNames: makePseudonyms }
            : null,
    );
    const people = new Map((looked.last?.people ?? []).map((person) => [person.id, person]));
    const nameOf = ({ author, id }: (typeof choices)[number]) =>
        (id !== null && people.get(id)?.name) || author.name;
    useEffect(() => {
        if (picked === null && looked.look) setPicked(bestToKeep(looked.look.people));
    }, [picked, looked.look]);

    const handleMerge = async () => {
        if (
            phase.current !== 'idle' ||
            !primaryId ||
            !selectionValid ||
            !choiceIds.includes(primaryId) ||
            !looked.look ||
            looked.look.refused
        )
            return;
        const seen = looked.look.state;
        if (!current()) {
            refuse('session');
            return;
        }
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
                    ...mergeRequest({
                        primary: primaryId,
                        others: idsToMerge,
                        keepNames: makePseudonyms,
                    }),
                    expected_state: seen,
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
        // These are said before anything is written.
        if (reply.status === 409 || (reply.status === 503 && isBusy(reply.data))) {
            changePhase('idle');
            setError(isChanged(reply.data) ? 'changed' : 'refused');
            looked.again();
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
        changed: __(
            'Something about these people changed in the meantime. Nothing was merged. Look again before you merge.',
            'free-library',
        ),
        refused: __('Nothing was merged. Look again before you merge.', 'free-library'),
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
            className="free-library-modal-large"
        >
            <div className="space-y-4">
                {error && (
                    <p role="alert" className="fl-text-danger">
                        {failures[error]}
                    </p>
                )}
                <fieldset className="mx-0 mb-4 mt-0 border-0 p-0" disabled={blocked}>
                    <legend className="p-0 font-bold fl-text-text">
                        {__('Which record stays?', 'free-library')}
                    </legend>
                    <p className="mb-2 mt-1 text-sm fl-text-muted">
                        {__(
                            'Everything that names the others then leads to it. The others are deleted, and their addresses lead on.',
                            'free-library',
                        )}
                    </p>
                    <ul className="m-0 max-h-72 list-none overflow-y-auto rounded border p-0 fl-border-border">
                        {choices.map(({ author, id }) => {
                            const person = id === null ? undefined : people.get(id);
                            const other = person?.aliases.join(', ');
                            return (
                                <li
                                    key={author.id}
                                    className="m-0 border-b fl-border-border last:border-0"
                                >
                                    <label
                                        htmlFor={`${idPrefix}-primary-author-${author.id}`}
                                        className={`grid cursor-pointer grid-cols-[auto_1fr] items-baseline gap-x-3 p-3 [overflow-wrap:anywhere] hover:fl-bg-selection ${id !== null && primaryId === id ? 'fl-bg-selection' : ''}`}
                                    >
                                        <input
                                            id={`${idPrefix}-primary-author-${author.id}`}
                                            type="radio"
                                            name="primary_author"
                                            value={author.id}
                                            checked={id !== null && primaryId === id}
                                            onChange={() => setPicked(id)}
                                            disabled={id === null}
                                            className="h-4 w-4"
                                        />
                                        <strong>
                                            {nameOf({ author, id }) || `#${author.id}`}
                                            {choices.filter(
                                                (choice) =>
                                                    nameOf(choice) &&
                                                    nameOf(choice) === nameOf({ author, id }),
                                            ).length > 1 && (
                                                <span className="font-normal fl-text-muted">
                                                    {` (#${author.id})`}
                                                </span>
                                            )}
                                        </strong>
                                        {[
                                            person && aboutPerson(person),
                                            other &&
                                                sprintf(
                                                    /* translators: %s: Names. */
                                                    __('Also known as: %s', 'free-library'),
                                                    other,
                                                ),
                                            person?.certainty_note,
                                        ]
                                            .filter(Boolean)
                                            .map((line) => (
                                                <span
                                                    key={line}
                                                    className="col-start-2 text-sm fl-text-muted"
                                                >
                                                    {line}
                                                </span>
                                            ))}
                                    </label>
                                </li>
                            );
                        })}
                    </ul>
                </fieldset>
                {!blocked && choiceIds.length < MOST && (
                    <AddPerson
                        restUrl={expected.restUrl ?? ''}
                        nonce={expected.nonce}
                        already={choiceIds}
                        onAdd={(person) => setAdded((previous) => [...previous, person])}
                    />
                )}

                {selectionValid && (
                    <label
                        htmlFor={`${idPrefix}-keep-names`}
                        className="grid cursor-pointer grid-cols-[auto_1fr] items-baseline gap-x-3"
                    >
                        <input
                            id={`${idPrefix}-keep-names`}
                            type="checkbox"
                            checked={makePseudonyms}
                            disabled={blocked}
                            onChange={(e) => setMakePseudonyms(e.target.checked)}
                            className="h-4 w-4"
                        />
                        <strong>{__('Keep the other names', 'free-library')}</strong>
                        <span className="col-start-2 text-sm fl-text-muted">
                            {__(
                                'Works show the name they were printed with, and the search finds the person by it. Without this, works show the name of the record that stays. That is right for a misspelt name.',
                                'free-library',
                            )}
                        </span>
                    </label>
                )}

                <div role="status" aria-live="polite" className="border-t pt-4 fl-border-border">
                    {looked.failed ? (
                        <p className="m-0 fl-text-danger">
                            {looked.refusal ||
                                __(
                                    'What would change could not be worked out. Nothing was merged.',
                                    'free-library',
                                )}{' '}
                            <button type="button" className="underline" onClick={looked.again}>
                                {__('Try again', 'free-library')}
                            </button>
                        </p>
                    ) : choiceIds.length > MOST ? (
                        <p role="alert" className="m-0 fl-text-danger">
                            {sprintf(
                                /* translators: %d: A number. */
                                __('At most %d records can be compared at once.', 'free-library'),
                                MOST,
                            )}
                        </p>
                    ) : !selectionValid ? (
                        <p className="m-0 fl-text-muted">
                            {__(
                                'Look for the second record of this person to see what a merge would change.',
                                'free-library',
                            )}
                        </p>
                    ) : looked.look ? (
                        <MergeChanges look={looked.look} />
                    ) : (
                        <p className="m-0 fl-text-muted">
                            {__('Working out what would change…', 'free-library')}
                        </p>
                    )}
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
                            !looked.look ||
                            looked.look.refused !== null ||
                            blocked
                        }
                    >
                        {state === 'merging'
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
        props.authorsToMerge.map(({ id, name }) => [readMergeAuthorId(id), name]),
    ]);
    return <MergeAuthorsDialog key={scope} {...props} session={session} restUrl={restUrl} />;
};

export default MergeAuthorsModal;
