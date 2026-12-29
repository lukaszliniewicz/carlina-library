/** Makes a collection of the works in a folder, or adds them to one there is (ADR-0223). */
import { __, _n, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { useId, useRef, useState } from '@wordpress/element';
import { useSettings } from '../../contexts/SettingsContext';
import { createCollection } from '../../services/collectionCreation';
import {
    COLLECTION_MEMBERSHIP_LIMIT,
    CollectionMembershipFollowupError,
    mutateCollectionMembership,
} from '../../services/collectionMembership';
import { isRecord } from '../../utils/records';
import { useCollectionChoices } from '../form/useCollectionChoices';
import Modal from '../Modal';
import { primaryButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import SelectField from '../ui/SelectField';
import { askFolder, askWorksBelow, type Level } from './folders';

const field =
    'mt-1.5 block h-11 w-full rounded-md border fl-border-control-border fl-bg-surface px-3 text-base font-normal fl-text-text';

const works = (number: number) =>
    sprintf(
        /* translators: %s: number of works. */
        _n('%s work', '%s works', number, 'free-library'),
        number.toLocaleString(),
    );

/** The page of a collection. Not being able to tell it is no failure. */
async function pageOf(id: number): Promise<string> {
    try {
        const answer = await apiFetch<unknown>({ path: `collections/${id}?navigation_only=true` });
        return isRecord(answer) && typeof answer.permalink === 'string' ? answer.permalink : '';
    } catch {
        return '';
    }
}

const NOTHING = {
    done: 0,
    all: 0,
    added: 0,
    /** Some answer did not arrive, so that works may have been added that nobody counted. */
    unsure: false,
    /** The works are in, but the catalogue still shows what it knew before. */
    stale: false,
};

interface CollectFolderProps {
    level: Level;
    name: string;
    onClose: () => void;
}

export default function CollectFolder({ level, name, onClose }: CollectFolderProps) {
    const settings = useSettings();
    const mayPublish = settings.is_editor_or_admin === true;
    const id = useId();
    const choices = useCollectionChoices('folders');
    const [into, setInto] = useState<'new' | 'existing'>('new');
    const [title, setTitle] = useState(name);
    const [visibility, setVisibility] = useState<'public' | 'private'>(
        mayPublish ? 'public' : 'private',
    );
    const [existing, setExisting] = useState('');
    const [deep, setDeep] = useState(true);
    const [phase, setPhase] = useState<'asking' | 'working' | 'stopped' | 'unclear' | 'done'>(
        'asking',
    );
    const [progress, setProgress] = useState(NOTHING);
    const [page, setPage] = useState('');
    /** What there is to do still, so that it can go on where it stopped. */
    const rest = useRef<{ collection: number; ids: number[] } | null>(null);
    const number = deep ? level.total : level.works.length;
    const working = phase === 'working';

    /** The works that lie there now. */
    const lying = async (): Promise<readonly number[]> => {
        if (deep) return askWorksBelow(level.source.id, level.folder);
        const now = await askFolder(level.source.id, level.folder, new AbortController().signal);
        return 'works' in now ? now.works : [];
    };
    const run = async () => {
        setPhase('working');
        try {
            const ids = await lying();
            if (rest.current === null) {
                let collection = Number(existing);
                if (into === 'new') {
                    const made = await createCollection(
                        {
                            title,
                            description: '',
                            parent_id: 0,
                            visibility,
                            display_mode: 'items',
                        },
                        new AbortController().signal,
                    );
                    if (made.kind === 'unverified') return setPhase('unclear');
                    if (made.kind === 'refused') return setPhase('stopped');
                    collection = made.id;
                }
                rest.current = { collection, ids: [...ids] };
                setProgress({ ...NOTHING, all: ids.length });
            } else {
                // A work that has gone meanwhile would stop this again and again.
                const there = new Set(ids);
                const left = rest.current.ids.filter((work) => there.has(work));
                rest.current.ids = left;
                setProgress((before) => ({ ...before, all: before.done + left.length }));
            }
            const job = rest.current;
            while (job.ids.length > 0) {
                const some = job.ids.slice(0, COLLECTION_MEMBERSHIP_LIMIT);
                let stale = false;
                const receipt = await mutateCollectionMembership(
                    job.collection,
                    { add_item_ids: some, remove_item_ids: [] },
                    new AbortController().signal,
                ).catch((reason: unknown) => {
                    if (!(reason instanceof CollectionMembershipFollowupError)) throw reason;
                    stale = true;
                    return reason.receipt;
                });
                job.ids = job.ids.slice(some.length);
                setProgress((before) => ({
                    ...before,
                    done: before.done + some.length,
                    added: before.added + receipt.added_count,
                    stale: before.stale || stale,
                }));
            }
            setPage(await pageOf(job.collection));
            setPhase('done');
        } catch {
            setProgress((before) => ({ ...before, unsure: before.all > 0 }));
            setPhase('stopped');
        }
    };

    return (
        <Modal
            title={__('Make a collection', 'free-library')}
            isOpen
            onClose={onClose}
            className="free-library-modal-medium"
        >
            {phase === 'asking' ? (
                <form
                    className="space-y-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        void run();
                    }}
                >
                    <fieldset className="m-0 border-0 p-0">
                        <legend className="sr-only">{__('Where to', 'free-library')}</legend>
                        {(
                            [
                                ['new', __('A new collection', 'free-library')],
                                ['existing', __('An existing collection', 'free-library')],
                            ] as const
                        ).map(([value, label]) => (
                            <label
                                key={value}
                                htmlFor={`${id}-${value}`}
                                className="flex min-h-[44px] items-center gap-3 text-sm"
                            >
                                <input
                                    id={`${id}-${value}`}
                                    type="radio"
                                    name={`${id}-into`}
                                    checked={into === value}
                                    onChange={() => setInto(value)}
                                />
                                {label}
                            </label>
                        ))}
                    </fieldset>
                    {into === 'new' ? (
                        <>
                            <label htmlFor={`${id}-title`} className="block text-sm font-bold">
                                {__('Name', 'free-library')}
                                <input
                                    id={`${id}-title`}
                                    type="text"
                                    value={title}
                                    onChange={(event) => setTitle(event.target.value)}
                                    className={field}
                                />
                            </label>
                            {mayPublish && (
                                <label htmlFor={`${id}-who`} className="block text-sm font-bold">
                                    {__('Who can see it', 'free-library')}
                                    <SelectField
                                        id={`${id}-who`}
                                        value={visibility}
                                        onChange={(event) =>
                                            setVisibility(
                                                event.target.value === 'public'
                                                    ? 'public'
                                                    : 'private',
                                            )
                                        }
                                        className={field}
                                    >
                                        <option value="public">
                                            {__(
                                                'Anyone with access to the Library',
                                                'free-library',
                                            )}
                                        </option>
                                        <option value="private">
                                            {__('Private', 'free-library')}
                                        </option>
                                    </SelectField>
                                </label>
                            )}
                        </>
                    ) : (
                        <>
                            <label htmlFor={`${id}-which`} className="block text-sm font-bold">
                                {__('Collection', 'free-library')}
                                <SelectField
                                    id={`${id}-which`}
                                    value={existing}
                                    onChange={(event) => setExisting(event.target.value)}
                                    className={field}
                                >
                                    <option value="">{__('Choose one', 'free-library')}</option>
                                    {choices.rows.map((choice) => (
                                        <option key={choice.id} value={choice.id}>
                                            {choice.title}
                                        </option>
                                    ))}
                                </SelectField>
                            </label>
                            {choices.status !== 'ready' && (
                                <div
                                    role="status"
                                    className="flex items-center gap-2 text-sm fl-text-muted"
                                >
                                    {choices.status === 'loading'
                                        ? __('Loading collections...', 'free-library')
                                        : __('Collections could not be loaded.', 'free-library')}
                                    {choices.status !== 'loading' && (
                                        <button
                                            type="button"
                                            className="fl-text-link underline"
                                            onClick={(event) => {
                                                if (choices.status === 'session')
                                                    return window.location.reload();
                                                // This button goes while the list is read.
                                                event.currentTarget
                                                    .closest('form')
                                                    ?.querySelector('select')
                                                    ?.focus();
                                                void choices.reload().catch(() => undefined);
                                            }}
                                        >
                                            {choices.status === 'session'
                                                ? __('Reload library', 'free-library')
                                                : __('Retry', 'free-library')}
                                        </button>
                                    )}
                                </div>
                            )}
                        </>
                    )}
                    {level.folders.length > 0 && level.works.length > 0 && (
                        <label
                            htmlFor={`${id}-deep`}
                            className="flex min-h-[44px] items-center gap-3 text-sm"
                        >
                            <input
                                id={`${id}-deep`}
                                type="checkbox"
                                checked={deep}
                                onChange={() => setDeep((before) => !before)}
                            />
                            {__('With the works in its folders', 'free-library')}
                        </label>
                    )}
                    <div className="flex flex-wrap items-center gap-2.5 border-t pt-4 fl-border-border">
                        <button
                            type="submit"
                            disabled={into === 'new' ? !title.trim() : !existing}
                            className={primaryButtonClass}
                        >
                            {into === 'new'
                                ? __('Create collection', 'free-library')
                                : __('Add to the collection', 'free-library')}
                        </button>
                        <button type="button" onClick={onClose} className={secondaryButtonClass}>
                            {__('Cancel', 'free-library')}
                        </button>
                        <span className="text-sm fl-text-muted">{works(number)}</span>
                    </div>
                </form>
            ) : (
                <div className="space-y-4">
                    <p role={phase === 'stopped' || phase === 'unclear' ? 'alert' : 'status'}>
                        {working &&
                            (progress.all > 0
                                ? sprintf(
                                      /* translators: 1: number of works done, 2: number of all works. */
                                      __('%1$s of %2$s works…', 'free-library'),
                                      progress.done.toLocaleString(),
                                      progress.all.toLocaleString(),
                                  )
                                : __('One moment…', 'free-library'))}
                        {phase === 'done' &&
                            (progress.added === progress.all
                                ? sprintf(
                                      /* translators: %s: number of works, such as "12 works". */
                                      __('Added to the collection: %s.', 'free-library'),
                                      works(progress.added),
                                  )
                                : progress.unsure
                                  ? sprintf(
                                        /* translators: %s: number of works, such as "12 works". */
                                        __('In the collection now: %s.', 'free-library'),
                                        works(progress.all),
                                    )
                                  : progress.added === 0
                                    ? __(
                                          'All of them were in the collection already.',
                                          'free-library',
                                      )
                                    : sprintf(
                                          /* translators: %s: number of works, such as "12 works". */
                                          __(
                                              'Added to the collection: %s. The others were in it already.',
                                              'free-library',
                                          ),
                                          works(progress.added),
                                      ))}
                        {phase === 'done' &&
                            progress.stale &&
                            ` ${__('The catalogue may show this a little later.', 'free-library')}`}
                        {phase === 'unclear' &&
                            __(
                                'It is not clear whether the collection was made. Look at the list of collections before you try again.',
                                'free-library',
                            )}
                        {phase === 'stopped' &&
                            (progress.all > 0
                                ? sprintf(
                                      /* translators: 1: number of works done, 2: number of all works. */
                                      __(
                                          'This stopped after %1$s of %2$s works. The collection keeps those it has.',
                                          'free-library',
                                      ),
                                      progress.done.toLocaleString(),
                                      progress.all.toLocaleString(),
                                  )
                                : __('That did not work. Please try again.', 'free-library'))}
                    </p>
                    {!working && (
                        <div className="flex flex-wrap gap-2.5 border-t pt-4 fl-border-border">
                            {phase === 'done' && page && (
                                <a href={page} className={primaryButtonClass}>
                                    {__('Open the collection', 'free-library')}
                                </a>
                            )}
                            {phase === 'stopped' && (
                                <button
                                    type="button"
                                    // Nothing was made yet: the name may be what was wrong.
                                    onClick={() =>
                                        progress.all > 0 ? void run() : setPhase('asking')
                                    }
                                    className={primaryButtonClass}
                                >
                                    {progress.all > 0
                                        ? __('Go on', 'free-library')
                                        : __('Try again', 'free-library')}
                                </button>
                            )}
                            <button
                                type="button"
                                onClick={onClose}
                                className={secondaryButtonClass}
                            >
                                {__('Close', 'free-library')}
                            </button>
                        </div>
                    )}
                </div>
            )}
        </Modal>
    );
}
