/** Choosing a folder, for a new source as a rule, one level at a time, the way a file dialog does it. */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import Icon from '../../Icon';
import { LoadingStatus } from '../../ui/LoadingStatus';
import { primaryButtonClass, quietButtonClass, secondaryButtonClass } from '../../ui/buttonStyles';
import type { FolderAnswer, Owner, Source } from './sourcesClient';
import { blockedSentence, count, errorSentence } from './sourceWords';
import { WhoseBooks } from './WhoseBooks';

/** Where browsing starts: a folder that wp-config.php allows, or a server that was connected. */
interface Root {
    id: string;
    label: string;
    ready: boolean;
}

interface Place {
    root: Root;
    folder: string | null;
}

interface Props<Added> {
    title: string;
    /** What a person should know of the files there. */
    note?: string;
    /** The words where the folder is chosen for something other than a source. It then gets no name. */
    words?: { intro: string; action: string; doing: string };
    roots: Root[];
    folders: (root: string, folder: string | null) => Promise<FolderAnswer>;
    /** Who can own the source, if anybody. */
    owners: Owner[];
    add: (root: string, folder: string | null, label: string, owner: number) => Promise<Added>;
    onAdded: (added: Added) => void;
    onCancel: () => void;
}

const lastPart = ({ root, folder }: Place): string => folder?.split('/').pop() || root.label;

/** The folders above a place, from the root down, ending with the place itself. */
function trail({ root, folder }: Place): Place[] {
    const steps: Place[] = [{ root, folder: null }];
    if (folder)
        folder.split('/').forEach((_part, index, parts) => {
            steps.push({ root, folder: parts.slice(0, index + 1).join('/') });
        });
    return steps;
}

const rowClass =
    'flex min-h-[44px] w-full items-center gap-3 px-2 py-2 text-start text-sm fl-text-text';

export function ChooseFolder<Added = Source>({
    title,
    note,
    words,
    roots,
    folders,
    owners,
    add,
    onAdded,
    onCancel,
}: Props<Added>) {
    const ready = roots.filter((root) => root.ready);
    const only = ready.length === 1 ? ready[0] : undefined;
    const [place, setPlace] = useState<Place | null>(only ? { root: only, folder: null } : null);
    const [answer, setAnswer] = useState<FolderAnswer | null>(null);
    const [name, setName] = useState('');
    /** The name follows the folder until the person types one. */
    const [named, setNamed] = useState(false);
    const [owner, setOwner] = useState(0);
    const [error, setError] = useState('');
    const [saving, setSaving] = useState(false);
    const [attempt, setAttempt] = useState(0);
    const heading = useRef<HTMLHeadingElement>(null);
    const here = useRef<HTMLSpanElement>(null);
    /** Opening a folder replaces the button that was pressed: go on from the folder's name. */
    const moved = useRef(false);
    const ask = useRef(folders);
    ask.current = folders;

    useEffect(() => heading.current?.focus(), []);

    useEffect(() => {
        setAnswer(null);
        setError('');
        if (!place) return undefined;
        if (moved.current) here.current?.focus();
        let live = true;
        ask.current(place.root.id, place.folder).then(
            (value) => live && setAnswer(value),
            (reason: unknown) => live && setError(errorSentence(reason)),
        );
        return () => {
            live = false;
        };
    }, [place, attempt]);

    const open = (next: Place | null) => {
        moved.current = true;
        setPlace(next);
        if (!named) setName(next ? lastPart(next) : '');
    };
    const shownName = named || !place ? name : name || lastPart(place);
    const usable =
        place !== null &&
        answer !== null &&
        answer.blocked === null &&
        Boolean(words || shownName.trim());

    const submit = async () => {
        if (!place || !usable) return;
        setSaving(true);
        setError('');
        try {
            onAdded(await add(place.root.id, place.folder, shownName.trim(), owner));
        } catch (reason) {
            setError(errorSentence(reason));
            setSaving(false);
        }
    };

    return (
        <section aria-labelledby="fl-add-folder" className="max-w-2xl">
            <h2
                id="fl-add-folder"
                ref={heading}
                tabIndex={-1}
                className="m-0 text-xl font-bold fl-text-text"
            >
                {title}
            </h2>
            <p className="m-0 mt-2 text-sm fl-text-muted">
                {words?.intro ??
                    __(
                        'Open the folder that holds your books, with everything below it. The Library reads the files where they are and changes nothing in the folder.',
                        'free-library',
                    )}
                {note && ` ${note}`}
            </p>

            {place && (
                <nav
                    aria-label={__('Folders above', 'free-library')}
                    className="-ms-3 mt-5 flex flex-wrap items-center gap-x-1 text-sm"
                >
                    {ready.length > 1 && (
                        <button
                            type="button"
                            className={quietButtonClass}
                            onClick={() => open(null)}
                        >
                            {__('All folders', 'free-library')}
                        </button>
                    )}
                    {trail(place).map((step, index, steps) => (
                        <span key={step.folder ?? ''} className="inline-flex items-center">
                            {(index > 0 || ready.length > 1) && (
                                <Icon name="arrow-right" className="h-4 w-4 fl-text-muted" />
                            )}
                            {index === steps.length - 1 ? (
                                <span
                                    ref={here}
                                    tabIndex={-1}
                                    aria-current="location"
                                    className="px-3 font-bold fl-text-text"
                                >
                                    {lastPart(step)}
                                </span>
                            ) : (
                                <button
                                    type="button"
                                    className={quietButtonClass}
                                    onClick={() => open(step)}
                                >
                                    {lastPart(step)}
                                </button>
                            )}
                        </span>
                    ))}
                </nav>
            )}

            <div className="mt-2 border-y fl-border-border" aria-busy={place !== null && !answer}>
                {!place && (
                    <ul className="m-0 list-none divide-y divide-fl-border-border p-0">
                        {roots.map((root) => (
                            <li key={root.id}>
                                <button
                                    type="button"
                                    disabled={!root.ready}
                                    className={`${rowClass} hover:fl-bg-sunken disabled:cursor-not-allowed disabled:opacity-60`}
                                    onClick={() => open({ root, folder: null })}
                                >
                                    <Icon name="folder" className="h-5 w-5 fl-text-muted" />
                                    <span className="flex-1 break-words">{root.label}</span>
                                    {!root.ready && (
                                        <span className="fl-text-muted">
                                            {__('Cannot be opened now', 'free-library')}
                                        </span>
                                    )}
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
                {place && !answer && !error && (
                    <LoadingStatus
                        className="px-2"
                        label={__('Opening the folder…', 'free-library')}
                    />
                )}
                {place && answer && answer.folders.length === 0 && (
                    <p className="px-2 py-4 text-sm fl-text-muted">
                        {__('No folders inside this one.', 'free-library')}
                    </p>
                )}
                {place && answer && answer.folders.length > 0 && (
                    <ul className="m-0 max-h-96 list-none divide-y divide-fl-border-border overflow-y-auto p-0">
                        {answer.folders.map((child) => (
                            <li key={child.folder}>
                                <button
                                    type="button"
                                    className={`${rowClass} hover:fl-bg-sunken`}
                                    onClick={() => open({ root: place.root, folder: child.folder })}
                                >
                                    <Icon
                                        name="folder"
                                        className="h-5 w-5 shrink-0 fl-text-muted"
                                    />
                                    <span className="min-w-0 flex-1 break-words">
                                        {child.name}
                                        {child.blocked && (
                                            <span className="block fl-text-muted">
                                                {blockedSentence(child.blocked)}
                                            </span>
                                        )}
                                    </span>
                                    <Icon name="arrow-right" className="h-4 w-4 fl-text-muted" />
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
            {answer?.more && (
                <p className="mt-2 text-sm fl-text-muted">
                    {sprintf(
                        /* translators: %s: number of folders. */
                        __('Only the first %s folders are shown.', 'free-library'),
                        count(answer.folders.length),
                    )}
                </p>
            )}

            {error && (
                <p role="alert" className="mt-4 text-sm fl-text-danger">
                    {error}{' '}
                    {!answer && (
                        <button
                            type="button"
                            className="font-bold underline"
                            onClick={() => setAttempt((value) => value + 1)}
                        >
                            {__('Try again', 'free-library')}
                        </button>
                    )}
                </p>
            )}
            {answer?.blocked && answer.blocked.reason !== 'whole_drive' && (
                <p role="status" className="mt-4 text-sm fl-text-text">
                    {sprintf(
                        /* translators: 1: folder name, 2: a sentence with the reason. */
                        __('%1$s cannot be added. %2$s', 'free-library'),
                        place ? lastPart(place) : '',
                        blockedSentence(answer.blocked),
                    )}
                </p>
            )}

            <form
                className="mt-6"
                onSubmit={(event) => {
                    event.preventDefault();
                    void submit();
                }}
            >
                {!words && (
                    <>
                        <label
                            htmlFor="fl-source-name"
                            className="block text-sm font-bold fl-text-text"
                        >
                            {__('Name', 'free-library')}
                        </label>
                        <input
                            id="fl-source-name"
                            type="text"
                            maxLength={191}
                            value={shownName}
                            disabled={!place}
                            onChange={(event) => {
                                setNamed(true);
                                setName(event.target.value);
                            }}
                            className="mt-1 block w-full max-w-md rounded-md border px-3 py-2 fl-border-control-border fl-bg-surface fl-text-text"
                        />
                    </>
                )}
                <WhoseBooks
                    id="fl-source-owner"
                    owners={owners}
                    value={owner}
                    disabled={saving}
                    onChange={setOwner}
                />
                <div className="mt-5 flex flex-wrap gap-3">
                    <button
                        type="submit"
                        className={primaryButtonClass}
                        disabled={!usable || saving}
                    >
                        {saving
                            ? (words?.doing ?? __('Adding…', 'free-library'))
                            : (words?.action ?? __('Add this folder and scan it', 'free-library'))}
                    </button>
                    <button
                        type="button"
                        className={secondaryButtonClass}
                        disabled={saving}
                        onClick={onCancel}
                    >
                        {__('Cancel', 'free-library')}
                    </button>
                </div>
            </form>
        </section>
    );
}
