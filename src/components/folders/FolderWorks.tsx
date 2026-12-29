/** The works that lie in a folder, as the catalogue shows them. */
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { useEffect, useState } from '@wordpress/element';
import {
    LIBRARY_ITEM_PAGE_SIZE,
    readLibraryItemPage,
    type LibraryListItem,
} from '../../utils/itemListRecords';
import ItemCard from '../ItemCard';
import EmbedModal from '../modals/EmbedModal';
import { secondaryButtonClass } from '../ui/buttonStyles';
import { CardGridSkeleton } from '../ui/Skeleton';
import FoldersFailed from './FoldersFailed';
import type { FolderView } from './folderPreferences';
import { askWorksBelow, type Level } from './folders';

/** The works that lie right here, or also those below: null while they are asked for, false when that failed. */
export function useWorksIn(level: Level, below: boolean) {
    const deeper = below && level.folders.length > 0;
    const [read, setRead] = useState<readonly number[] | false | null>(null);
    const [attempt, setAttempt] = useState(0);
    const { source, folder } = level;
    useEffect(() => {
        if (!deeper) return undefined;
        let left = false;
        setRead(null);
        void askWorksBelow(source.id, folder)
            .catch(() => false as const)
            .then((ids) => {
                if (!left) setRead(ids);
            });
        return () => {
            left = true;
        };
    }, [deeper, source.id, folder, attempt]);
    return {
        ids: deeper ? read : level.works,
        retry: () => setAttempt((before) => before + 1),
    };
}

export default function FolderWorks({
    ids,
    view,
}: {
    ids: readonly number[];
    view: FolderView['view'];
}) {
    const [items, setItems] = useState<readonly LibraryListItem[]>([]);
    const [pages, setPages] = useState(1);
    const [state, setState] = useState<'loading' | 'ready' | 'failed'>('loading');
    const [attempt, setAttempt] = useState(0);
    const [embedded, setEmbedded] = useState<number | null>(null);
    const some = ids.slice((pages - 1) * LIBRARY_ITEM_PAGE_SIZE, pages * LIBRARY_ITEM_PAGE_SIZE);
    const wanted = some.join(',');
    const layout = view === 'compact' ? 'flex flex-col gap-2' : 'fl-catalogue-cards';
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
        <section aria-label={__('Works in this folder', 'free-library')}>
            <div className={layout}>
                {items.map((item) => (
                    <ItemCard
                        key={item.id}
                        item={item}
                        viewMode={view}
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
                <CardGridSkeleton label={__('Loading...', 'free-library')} className={layout} />
            )}
            {state === 'failed' && (
                <FoldersFailed onRetry={() => setAttempt((before) => before + 1)} />
            )}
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
