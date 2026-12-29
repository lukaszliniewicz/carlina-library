/** The library by the folders its files lie in, for people who manage sources (ADR-0223). */
import { __ } from '@wordpress/i18n';
import { useEffect, useId, useState } from '@wordpress/element';
import { Link, useSearchParams } from 'react-router-dom';
import { useInitialViewReady } from '../hooks/useInitialViewReady';
import AppearanceSurface from './appearance/AppearanceSurface';
import { CatalogueViews } from './browse/CatalogueBar';
import CollectFolder from './folders/CollectFolder';
import { folderPath, works, type Level } from './folders/folders';
import FoldersFailed from './folders/FoldersFailed';
import { keepFolderView, readFolderView, type FolderView } from './folders/folderPreferences';
import FolderTree from './folders/FolderTree';
import FolderWorks, { useWorksIn } from './folders/FolderWorks';
import { useLevels, wayTo } from './folders/useLevels';
import Icon from './Icon';
import Modal from './Modal';
import { primaryButtonClass, secondaryButtonClass } from './ui/buttonStyles';
import { CardGridSkeleton } from './ui/Skeleton';

const WIDE = '(min-width: 1024px)';

/** Whether there is room for the tree beside the works. */
function useWide(): boolean {
    const [wide, setWide] = useState(() => window.matchMedia(WIDE).matches);
    useEffect(() => {
        const media = window.matchMedia(WIDE);
        const changed = () => setWide(media.matches);
        media.addEventListener('change', changed);
        return () => media.removeEventListener('change', changed);
    }, []);
    return wide;
}

interface Shelf {
    readonly to: string;
    readonly name: string;
    readonly works: number;
}

/** Folders, or sources, as places to go to where the tree is not beside them. */
function Shelves({ shelves }: { shelves: readonly Shelf[] }) {
    return (
        <ul
            aria-label={__('Folders', 'free-library')}
            className="mx-0 mb-8 mt-0 grid list-none grid-cols-1 gap-x-6 p-0 sm:grid-cols-2"
        >
            {shelves.map((shelf) => (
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
    );
}

/** One folder: where it is, what can be done with it, and its works. */
function Folder({
    level,
    wide,
    chosen,
    onChoose,
}: {
    level: Level;
    wide: boolean;
    chosen: FolderView;
    onChoose: (view: FolderView) => void;
}) {
    const insideId = useId();
    const [collecting, setCollecting] = useState(false);
    const { ids, retry } = useWorksIn(level, chosen.below);
    const way = ['', ...wayTo(level.folder)];
    const nameOf = (path: string) => path.split('/').at(-1) || level.source.name;
    const name = nameOf(level.folder);
    return (
        <>
            <header className="mb-6 border-b pb-4 fl-border-border">
                {level.folder && (
                    <nav aria-label={__('Breadcrumb', 'free-library')} className="mb-2 text-sm">
                        <ol className="m-0 flex list-none flex-wrap items-center gap-2 p-0 fl-text-muted">
                            {way.slice(0, -1).map((path) => (
                                <li key={path} className="flex items-center gap-2">
                                    <Link
                                        to={folderPath(level.source.id, path)}
                                        className="hover:fl-text-link"
                                    >
                                        {nameOf(path)}
                                    </Link>
                                    <span aria-hidden="true">/</span>
                                </li>
                            ))}
                            <li aria-current="page">{name}</li>
                        </ol>
                    </nav>
                )}
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="min-w-0">
                        <h1 className="m-0 break-words text-2xl font-bold fl-text-text">{name}</h1>
                        <p className="mb-0 mt-1 text-sm fl-text-muted">{works(level.total)}</p>
                    </div>
                    {level.total > 0 && (
                        <div className="flex flex-wrap items-center gap-3">
                            {level.folders.length > 0 && (
                                <label
                                    htmlFor={insideId}
                                    className="flex min-h-11 cursor-pointer items-center gap-2 text-sm"
                                >
                                    <input
                                        id={insideId}
                                        type="checkbox"
                                        checked={chosen.below}
                                        onChange={(event) =>
                                            onChoose({ ...chosen, below: event.target.checked })
                                        }
                                    />
                                    {__('Include the folders inside', 'free-library')}
                                </label>
                            )}
                            <CatalogueViews
                                view={chosen.view}
                                onView={(view) => onChoose({ ...chosen, view })}
                            />
                            <button
                                type="button"
                                onClick={() => setCollecting(true)}
                                className={primaryButtonClass}
                            >
                                <Icon name="portfolio" />
                                {__('Make a collection', 'free-library')}
                            </button>
                        </div>
                    )}
                </div>
            </header>
            {!wide && level.folders.length > 0 && (
                <Shelves
                    shelves={level.folders.map((folder) => ({
                        ...folder,
                        to: folderPath(level.source.id, folder.path),
                    }))}
                />
            )}
            {ids === null ? (
                <CardGridSkeleton
                    label={__('Loading...', 'free-library')}
                    className="fl-catalogue-cards"
                />
            ) : ids === false ? (
                <FoldersFailed onRetry={retry} />
            ) : ids.length > 0 ? (
                <FolderWorks key={chosen.below ? 'below' : 'here'} ids={ids} view={chosen.view} />
            ) : (
                <p className="fl-text-muted">
                    {level.total === 0
                        ? __('No work of the library lies here.', 'free-library')
                        : __('The works lie in the folders inside.', 'free-library')}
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
    const asked = address.get('source') ?? '';
    const folder = asked ? (address.get('folder') ?? '') : '';
    const here = folderPath(asked, folder);
    const { levels, ask } = useLevels(asked, folder);
    const [chosen, setChosen] = useState(readFolderView);
    const [drawer, setDrawer] = useState(false);
    const wide = useWide();
    // Beside the works the tree needs no drawer, and must not come back as one.
    useEffect(() => {
        if (wide) setDrawer(false);
    }, [wide]);
    const level = levels.get(here);
    useInitialViewReady(level !== undefined);
    const choose = (view: FolderView) => {
        keepFolderView(view);
        setChosen(view);
    };
    if (level && 'sources' in level && level.sources.length === 0)
        return (
            <>
                <h1 className="mb-6 border-b pb-4 text-2xl font-bold fl-border-border fl-text-text">
                    {__('Folders', 'free-library')}
                </h1>
                <p className="fl-text-muted">
                    {level.unread > 0
                        ? __('Not all sources could be read.', 'free-library')
                        : __('No work of the library comes from a folder yet.', 'free-library')}
                </p>
            </>
        );
    const tree = (
        <FolderTree
            levels={levels}
            ask={ask}
            source={asked || (level && 'source' in level ? level.source.id : '')}
            folder={folder}
            onGo={() => setDrawer(false)}
        />
    );
    return (
        <AppearanceSurface className="free-library-browse fl-catalogue-columns">
            {wide && <aside className="fl-catalogue-sidebar">{tree}</aside>}
            <div className="fl-catalogue-main min-w-0">
                {!wide && (
                    <button
                        type="button"
                        aria-haspopup="dialog"
                        aria-expanded={drawer}
                        onClick={() => setDrawer(true)}
                        className={`mb-4 ${secondaryButtonClass}`}
                    >
                        <Icon name="folder" />
                        {__('All folders', 'free-library')}
                    </button>
                )}
                {level === undefined ? (
                    <CardGridSkeleton
                        label={__('Loading...', 'free-library')}
                        className="fl-catalogue-cards"
                    />
                ) : level === null ? (
                    <FoldersFailed onRetry={() => ask(asked, folder, true)} />
                ) : 'source' in level ? (
                    <Folder
                        key={here}
                        level={level}
                        wide={wide}
                        chosen={chosen}
                        onChoose={choose}
                    />
                ) : (
                    <>
                        <h1 className="mb-6 border-b pb-4 text-2xl font-bold fl-border-border fl-text-text">
                            {__('Folders', 'free-library')}
                        </h1>
                        <Shelves
                            shelves={level.sources.map((source) => ({
                                ...source,
                                to: folderPath(source.id),
                            }))}
                        />
                        {level.unread > 0 && (
                            <p role="status" className="fl-text-muted">
                                {__('Not all sources could be read.', 'free-library')}
                            </p>
                        )}
                    </>
                )}
            </div>
            {!wide && (
                <Modal
                    appearance="v1"
                    title={__('Folders', 'free-library')}
                    isOpen={drawer}
                    onClose={() => setDrawer(false)}
                    trapFocus
                    stickyHeader
                    className="fl-catalogue-drawer"
                >
                    {tree}
                </Modal>
            )}
        </AppearanceSurface>
    );
}
