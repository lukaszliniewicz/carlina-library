/** The folders as a tree that is read level by level, beside the works of the present one (ADR-0223). */
import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useId, useMemo, useState } from '@wordpress/element';
import type { KeyboardEvent } from 'react';
import { Link } from 'react-router-dom';
import Icon from '../Icon';
import { secondaryButtonClass } from '../ui/buttonStyles';
import { folderPath, works } from './folders';
import { wayTo, type Levels } from './useLevels';

/** How many folders of one level are shown at once. */
const ROWS = 200;
/** From how many folders on there is a field to find one. */
const MANY = 12;

interface Row {
    readonly source: string;
    readonly path: string;
    readonly name: string;
    readonly works: number;
    /** Whether there are folders in it. */
    readonly folders: boolean;
}

const plain = (value: string) => value.normalize('NFKD').replace(/\p{M}/gu, '').toLocaleLowerCase();
const keyOf = (row: Row) => folderPath(row.source, row.path);

/** The folders in this one, as far as they are known. */
const rowsIn = (levels: Levels, key: string): readonly Row[] => {
    const level = levels.get(key);
    if (!level) return [];
    if ('sources' in level)
        return level.sources.map(({ id, ...source }) => ({
            ...source,
            source: id,
            path: '',
            folders: true,
        }));
    return level.folders.map((folder) => ({ ...folder, source: level.source.id }));
};

/** Where the tree begins: the sources, or the only one. */
const beginning = (levels: Levels): readonly Row[] => {
    const level = levels.get(folderPath());
    if (!level || 'sources' in level) return rowsIn(levels, folderPath());
    return [
        {
            source: level.source.id,
            path: '',
            name: level.source.name,
            works: level.total,
            folders: level.folders.length > 0,
        },
    ];
};

interface Tree {
    readonly levels: Levels;
    /** Where one is. */
    readonly source: string;
    readonly folder: string;
    readonly open: ReadonlySet<string>;
    /** While something is looked for: what is shown, and whether something in it was found. */
    readonly found: ReadonlyMap<string, boolean> | null;
    /** What somebody closed although something in it was found. */
    readonly shut: ReadonlySet<string>;
    readonly onOpen: (row: Row, open: boolean) => void;
    readonly onRetry: (row: Row) => void;
    readonly onGo: () => void;
}

function Branch({ row, tree }: { row: Row; tree: Tree }) {
    const key = keyOf(row);
    const here = row.source === tree.source && row.path === tree.folder;
    const open =
        row.folders && (tree.found?.get(key) === true ? !tree.shut.has(key) : tree.open.has(key));
    return (
        <li>
            <div
                data-folder-row=""
                className={`flex items-stretch rounded-md ${here ? 'fl-bg-selection' : 'hover:fl-bg-sunken'}`}
            >
                {row.folders ? (
                    <button
                        type="button"
                        aria-expanded={open}
                        aria-label={sprintf(
                            /* translators: %s: name of a folder. */
                            __('Folders in %s', 'free-library'),
                            row.name,
                        )}
                        onClick={() => tree.onOpen(row, !open)}
                        onKeyDown={withArrows}
                        className="flex w-7 flex-none items-center justify-center rounded-md fl-text-muted hover:fl-text-text pointer-coarse:w-11"
                    >
                        <Icon name={open ? 'arrow-down-alt2' : 'arrow-right-alt2'} />
                    </button>
                ) : (
                    <span aria-hidden="true" className="w-7 flex-none pointer-coarse:w-11" />
                )}
                <Link
                    to={key}
                    aria-current={here ? 'page' : undefined}
                    onClick={tree.onGo}
                    onKeyDown={withArrows}
                    className={`flex min-h-9 min-w-0 flex-1 items-center gap-2 py-1.5 pe-2 text-sm fl-text-text pointer-coarse:min-h-11 ${here ? 'font-semibold' : ''}`}
                >
                    <span className="min-w-0 flex-1 break-words">{row.name}</span>
                    <span className="flex-none text-xs tabular-nums fl-text-muted">
                        <span aria-hidden="true">{row.works.toLocaleString()}</span>
                        <span className="sr-only">{works(row.works)}</span>
                    </span>
                </Link>
            </div>
            {open && <Inside row={row} tree={tree} />}
        </li>
    );
}

/** What is in an open folder, or how far reading it has come. */
function Inside({ row, tree }: { row: Row; tree: Tree }) {
    const level = tree.levels.get(keyOf(row));
    if (level) return <Rows rows={rowsIn(tree.levels, keyOf(row))} tree={tree} label={row.name} />;
    return (
        <p role="status" className="m-0 py-1.5 ps-7 text-sm fl-text-muted">
            {level === undefined ? (
                __('Loading...', 'free-library')
            ) : (
                <button type="button" onClick={() => tree.onRetry(row)} className="underline">
                    {__('The folders could not be read.', 'free-library')}{' '}
                    {__('Try again', 'free-library')}
                </button>
            )}
        </p>
    );
}

function Rows({ rows, tree, label }: { rows: readonly Row[]; tree: Tree; label?: string }) {
    const [more, setMore] = useState(ROWS);
    const wanted = tree.found ? rows.filter((row) => tree.found?.has(keyOf(row))) : rows;
    // The way to the present folder is never among those left out.
    const way = wanted.findIndex(
        ({ source, path }) =>
            source === tree.source && (!path || `${tree.folder}/`.startsWith(`${path}/`)),
    );
    const shown = Math.max(more, way + 1);
    return (
        <ul aria-label={label} className={`m-0 list-none p-0 ${label ? 'ps-3.5' : ''}`}>
            {wanted.slice(0, shown).map((row) => (
                <Branch key={keyOf(row)} row={row} tree={tree} />
            ))}
            {wanted.length > shown && (
                <li>
                    <button
                        type="button"
                        onClick={() => setMore(shown + ROWS)}
                        className={`my-2 ${secondaryButtonClass}`}
                    >
                        {__('Show more', 'free-library')}
                    </button>
                </li>
            )}
        </ul>
    );
}

/** Up and down go from folder to folder; left and right close and open them, or lead out and in. */
const withArrows = (event: KeyboardEvent<HTMLElement>) => {
    const row = event.currentTarget.closest('[data-folder-row]');
    const tree = row?.closest('nav');
    if (!row || !tree || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
    const rows = [...tree.querySelectorAll('[data-folder-row]')];
    const toggle = row.querySelector<HTMLButtonElement>('button[aria-expanded]');
    const open = toggle?.getAttribute('aria-expanded');
    const above = row.parentElement?.parentElement?.closest('li')?.firstElementChild;
    const moves: Record<string, Element | HTMLButtonElement | null | undefined> = {
        ArrowDown: rows[rows.indexOf(row) + 1],
        ArrowUp: rows[rows.indexOf(row) - 1],
        ArrowRight:
            open === 'false' ? toggle : open === 'true' ? rows[rows.indexOf(row) + 1] : null,
        ArrowLeft: open === 'true' ? toggle : above,
    };
    if (!(event.key in moves)) return;
    event.preventDefault();
    const to = moves[event.key];
    if (to && to === toggle) toggle.click();
    else to?.querySelector('a')?.focus();
};

interface FolderTreeProps {
    levels: Levels;
    ask: (source: string, folder: string, again?: boolean) => void;
    /** Where one is. */
    source: string;
    folder: string;
    onGo: () => void;
}

export default function FolderTree({ levels, ask, source, folder, onGo }: FolderTreeProps) {
    const id = useId();
    const [open, setOpen] = useState<ReadonlySet<string>>(new Set());
    const [shut, setShut] = useState<ReadonlySet<string>>(new Set());
    const [words, setWords] = useState('');
    const looked = plain(words.trim());
    useEffect(() => {
        if (!source) return;
        const way = ['', ...wayTo(folder)].map((path) => folderPath(source, path));
        setOpen((before) => new Set([...before, ...way]));
    }, [source, folder]);
    const top = useMemo(() => beginning(levels), [levels]);
    const [number, found] = useMemo(() => {
        let count = 0;
        const kept = new Map<string, boolean>();
        const look = (row: Row): boolean => {
            count += 1;
            const key = keyOf(row);
            const below = rowsIn(levels, key).filter(look).length > 0;
            if (!below && !plain(row.name).includes(looked)) return false;
            kept.set(key, below);
            return true;
        };
        top.forEach(look);
        return [count, looked ? kept : null] as const;
    }, [levels, top, looked]);
    const tree: Tree = {
        levels,
        source,
        folder,
        open,
        found,
        shut,
        onOpen: (row, opened) => {
            if (opened) ask(row.source, row.path);
            // Closing one in which something was found is for this search only.
            if (found?.get(keyOf(row))) {
                setShut((before) => {
                    const next = new Set(before);
                    if (opened) next.delete(keyOf(row));
                    else next.add(keyOf(row));
                    return next;
                });
                return;
            }
            setOpen((before) => {
                const next = new Set(before);
                if (opened) next.add(keyOf(row));
                else next.delete(keyOf(row));
                return next;
            });
        },
        onRetry: (row) => ask(row.source, row.path, true),
        onGo,
    };
    return (
        <nav aria-label={__('Folders', 'free-library')}>
            {number > MANY && (
                <div className="mb-3">
                    <label htmlFor={id} className="sr-only">
                        {__('Find among the open folders', 'free-library')}
                    </label>
                    <input
                        id={id}
                        type="search"
                        value={words}
                        placeholder={__('Find among the open folders', 'free-library')}
                        onChange={(event) => {
                            setWords(event.target.value);
                            setShut(new Set());
                        }}
                        className="h-10 w-full rounded-md border px-3 text-sm fl-border-control-border fl-bg-surface pointer-coarse:h-11 pointer-coarse:text-base"
                    />
                </div>
            )}
            <Rows rows={top} tree={tree} />
            {found?.size === 0 && (
                <p role="status" className="text-sm fl-text-muted">
                    {__('No open folder has such a name.', 'free-library')}
                </p>
            )}
        </nav>
    );
}
