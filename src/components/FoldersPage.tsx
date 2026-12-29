/** The library by the folders its files lie in, for people who manage sources (ADR-0223). */
import { __, _n, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { useEffect, useId, useMemo, useState } from '@wordpress/element';
import { Link, useSearchParams } from 'react-router-dom';
import { useInitialViewReady } from '../hooks/useInitialViewReady';
import {
    LIBRARY_ITEM_PAGE_SIZE,
    readLibraryItemPage,
    type LibraryListItem,
} from '../utils/itemListRecords';
import CollectFolder from './folders/CollectFolder';
import { askFolder, folderPath, type Level, type Sources } from './folders/folders';
import Icon from './Icon';
import ItemCard from './ItemCard';
import EmbedModal from './modals/EmbedModal';
import { primaryButtonClass, secondaryButtonClass } from './ui/buttonStyles';
import { CardGridSkeleton } from './ui/Skeleton';

/** How many folders are shown at once. */
const FOLDERS = 60;

const works = (number: number) =>
    sprintf(
        /* translators: %s: number of works. */
        _n('%s work', '%s works', number, 'free-library'),
        number.toLocaleString(),
    );

const plain = (value: string) => value.normalize('NFKD').replace(/\p{M}/gu, '').toLocaleLowerCase();

function Failed({ onRetry }: { onRetry: () => void }) {
    return (
        <div role="alert" className="my-6 flex flex-wrap items-center gap-3">
            <span>{__('The folders could not be read.', 'free-library')}</span>
            <button type="button" onClick={onRetry} className={secondaryButtonClass}>
                {__('Try again', 'free-library')}
            </button>
        </div>
    );
}

interface Shelf {
    readonly to: string;
    readonly name: string;
    readonly works: number;
}

/** Folders, or sources, as places to go to. */
function Shelves({ shelves, label }: { shelves: readonly Shelf[]; label: string }) {
    const id = useId();
    const [words, setWords] = useState('');
    const [shown, setShown] = useState(FOLDERS);
    const wanted = plain(words.trim());
    const found = useMemo(
        () => (wanted ? shelves.filter(({ name }) => plain(name).includes(wanted)) : shelves),
        [shelves, wanted],
    );
    return (
        <section aria-label={label} className="mb-8">
            {shelves.length > 12 && (
                <div className="mb-4 max-w-sm">
                    <label htmlFor={id} className="sr-only">
                        {__('Find a folder', 'free-library')}
                    </label>
                    <input
                        id={id}
                        type="search"
                        value={words}
                        placeholder={__('Find a folder', 'free-library')}
                        onChange={(event) => {
                            setWords(event.target.value);
                            setShown(FOLDERS);
                        }}
                        className="min-h-[44px] w-full rounded-md border px-3 fl-border-control-border fl-bg-surface"
                    />
                </div>
            )}
            <ul className="m-0 grid list-none grid-cols-1 gap-x-6 p-0 sm:grid-cols-2 lg:grid-cols-3">
                {found.slice(0, shown).map((shelf) => (
                    <li key={shelf.to} className="border-b fl-border-border">
                        <Link
                            to={shelf.to}
                            className="flex min-h-[52px] items-center gap-3 px-1 py-2 fl-text-text hover:fl-text-link"
                        >
                            <Icon name="folder" className="flex-shrink-0 fl-text-muted" />
                            <span className="min-w-0 flex-1 break-words font-semibold">
                                {shelf.name}
                            </span>
                            <span className="flex-shrink-0 text-sm fl-text-muted">
                                <span aria-hidden="true">{shelf.works.toLocaleString()}</span>
                                <span className="sr-only">{works(shelf.works)}</span>
                            </span>
                        </Link>
                    </li>
                ))}
            </ul>
            {wanted && found.length === 0 && (
                <p role="status" className="fl-text-muted">
                    {__('No folder has such a name.', 'free-library')}
                </p>
            )}
            {found.length > shown && (
                <button
                    type="button"
                    onClick={() => setShown((before) => before + FOLDERS)}
                    className={`mt-4 ${secondaryButtonClass}`}
                >
                    {__('Show more', 'free-library')}
                </button>
            )}
        </section>
    );
}

/** The works that lie in a folder, as the catalogue shows them. */
function Works({ ids }: { ids: readonly number[] }) {
    const [items, setItems] = useState<readonly LibraryListItem[]>([]);
    const [pages, setPages] = useState(1);
    const [state, setState] = useState<'loading' | 'ready' | 'failed'>('loading');
    const [attempt, setAttempt] = useState(0);
    const [embedded, setEmbedded] = useState<number | null>(null);
    const some = ids.slice((pages - 1) * LIBRARY_ITEM_PAGE_SIZE, pages * LIBRARY_ITEM_PAGE_SIZE);
    const wanted = some.join(',');
    useEffect(() => {
        if (!wanted) return;
        const operation = new AbortController();
        setState('loading');
        void apiFetch<unknown>({
            path: `items?include=${wanted}&per_page=${LIBRARY_ITEM_PAGE_SIZE}&status=with_drafts&hierarchy=omit`,
            signal: operation.signal,
        })
            .then((answer) => {
                if (operation.signal.aborted) return;
                const read = new Map(readLibraryItemPage(answer).map((item) => [item.id, item]));
                const next = wanted.split(',').flatMap((id) => read.get(Number(id)) ?? []);
                setItems((before) => [...before.filter(({ id }) => !read.has(id)), ...next]);
                setState('ready');
            })
            .catch(() => {
                if (!operation.signal.aborted) setState('failed');
            });
        return () => operation.abort();
    }, [wanted, attempt]);
    return (
        <section
            aria-label={__('Works in this folder', 'free-library')}
            className="fl-catalogue-main"
        >
            <div className="fl-catalogue-cards">
                {items.map((item) => (
                    <ItemCard
                        key={item.id}
                        item={item}
                        viewMode="default"
                        layout="horizontal"
                        catalogueCard
                        onEmbed={() => setEmbedded(item.id)}
                        onRemove={() =>
                            setItems((before) => before.filter(({ id }) => id !== item.id))
                        }
                    />
                ))}
            </div>
            {state === 'loading' && (
                <CardGridSkeleton
                    label={__('Loading...', 'free-library')}
                    className="fl-catalogue-cards"
                />
            )}
            {state === 'failed' && <Failed onRetry={() => setAttempt((before) => before + 1)} />}
            {state === 'ready' && ids.length > pages * LIBRARY_ITEM_PAGE_SIZE && (
                <button
                    type="button"
                    onClick={() => setPages((before) => before + 1)}
                    className={`mt-6 ${secondaryButtonClass}`}
                >
                    {__('Show more', 'free-library')}
                </button>
            )}
            {embedded !== null && (
                <EmbedModal isOpen itemId={embedded} onClose={() => setEmbedded(null)} />
            )}
        </section>
    );
}

function Folder({ level }: { level: Level }) {
    const [collecting, setCollecting] = useState(false);
    const steps = level.folder ? level.folder.split('/') : [];
    const name = steps.at(-1) ?? level.source.name;
    const crumbs = [
        { to: folderPath(), label: __('Folders', 'free-library') },
        ...[level.source.name, ...steps].slice(0, -1).map((label, depth) => ({
            to: folderPath(level.source.id, steps.slice(0, depth).join('/')),
            label,
        })),
    ];
    return (
        <>
            <header className="mb-6 border-b pb-4 fl-border-border">
                <nav aria-label={__('Breadcrumb', 'free-library')} className="mb-3 text-sm">
                    <ol className="m-0 flex list-none flex-wrap items-center gap-2 p-0 fl-text-muted">
                        {crumbs.map(({ to, label }) => (
                            <li key={to} className="flex items-center gap-2">
                                <Link to={to} className="hover:fl-text-link">
                                    {label}
                                </Link>
                                <span aria-hidden="true">/</span>
                            </li>
                        ))}
                        <li aria-current="page">{name}</li>
                    </ol>
                </nav>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="min-w-0">
                        <h1 className="m-0 break-words text-2xl font-bold fl-text-text">{name}</h1>
                        <p className="mb-0 mt-1 text-sm fl-text-muted">{works(level.total)}</p>
                    </div>
                    {level.total > 0 && (
                        <button
                            type="button"
                            onClick={() => setCollecting(true)}
                            className={primaryButtonClass}
                        >
                            <Icon name="portfolio" />
                            {__('Make a collection', 'free-library')}
                        </button>
                    )}
                </div>
            </header>
            {level.folders.length > 0 && (
                <Shelves
                    label={__('Folders', 'free-library')}
                    shelves={level.folders.map((folder) => ({
                        to: folderPath(level.source.id, folder.path),
                        name: folder.name,
                        works: folder.works,
                    }))}
                />
            )}
            {level.works.length > 0 && <Works ids={level.works} />}
            {level.total === 0 && (
                <p className="fl-text-muted">
                    {__('No work of the library lies here.', 'free-library')}
                </p>
            )}
            {collecting && (
                <CollectFolder level={level} name={name} onClose={() => setCollecting(false)} />
            )}
        </>
    );
}

export default function FoldersPage() {
    const [address] = useSearchParams();
    const source = address.get('source') ?? '';
    const folder = source ? (address.get('folder') ?? '') : '';
    const asked = folderPath(source, folder);
    const [attempt, setAttempt] = useState(0);
    const [read, setRead] = useState<{
        asked: string;
        answer: Level | Sources | null;
    } | null>(null);
    useEffect(() => {
        const operation = new AbortController();
        setRead(null);
        void askFolder(source, folder, operation.signal)
            .catch(() => null)
            .then((answer) => {
                if (!operation.signal.aborted) setRead({ asked, answer });
            });
        return () => operation.abort();
    }, [source, folder, asked, attempt]);
    const now = read?.asked === asked ? read : null;
    useInitialViewReady(now !== null);
    if (now === null)
        return (
            <CardGridSkeleton
                label={__('Loading...', 'free-library')}
                className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3"
            />
        );
    if (now.answer === null) return <Failed onRetry={() => setAttempt((before) => before + 1)} />;
    if ('source' in now.answer) return <Folder key={asked} level={now.answer} />;
    return (
        <>
            <h1 className="mb-6 border-b pb-4 text-2xl font-bold fl-border-border fl-text-text">
                {__('Folders', 'free-library')}
            </h1>
            {now.answer.sources.length > 0 ? (
                <Shelves
                    label={__('Folders', 'free-library')}
                    shelves={now.answer.sources.map((each) => ({
                        to: folderPath(each.id),
                        name: each.name,
                        works: each.works,
                    }))}
                />
            ) : (
                <p className="fl-text-muted">
                    {__('No work of the library comes from a folder yet.', 'free-library')}
                </p>
            )}
            {now.answer.unread > 0 && (
                <p role="status" className="fl-text-muted">
                    {__('Not all sources could be read.', 'free-library')}
                </p>
            )}
        </>
    );
}
