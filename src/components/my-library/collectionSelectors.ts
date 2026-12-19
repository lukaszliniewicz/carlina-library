import { WorkspaceCollection } from './workspaceCollections';
import { CollectionSortOption } from './workspaceModel';
import { htmlToPlainText } from '../../utils/htmlText';

type Visibility = 'all' | 'public' | 'private';

const activityTime = (collection: WorkspaceCollection): number => {
    const value = collection.date_modified || collection.date_created;
    if (!value || value === '0000-00-00 00:00:00') return 0;
    const time = new Date(value.replace(' ', 'T')).getTime();
    return Number.isNaN(time) ? 0 : time;
};

/** Search, count and sort one validated snapshot without changing its order. */
export function selectWorkspaceCollections(
    collections: WorkspaceCollection[],
    search: string,
    visibility: Visibility,
    sort: CollectionSortOption,
) {
    const query = search.trim().toLowerCase();
    const counts = { all: 0, public: 0, private: 0 };
    const rows = collections
        .map((collection, index) => ({ collection, index }))
        .filter(({ collection }) => {
            const matches =
                !query ||
                [
                    collection.title,
                    htmlToPlainText(collection.description),
                    collection.visibility,
                    collection.display_mode,
                    collection.slug,
                ]
                    .filter(Boolean)
                    .join(' ')
                    .toLowerCase()
                    .includes(query);
            if (!matches) return false;
            counts.all++;
            if (collection.visibility !== null) counts[collection.visibility]++;
            return visibility === 'all' || collection.visibility === visibility;
        });
    rows.sort((a, b) => {
        if (sort === 'title') {
            return (
                a.collection.title
                    .trim()
                    .toLowerCase()
                    .localeCompare(b.collection.title.trim().toLowerCase()) || a.index - b.index
            );
        }
        if (sort === 'items') {
            const diff = b.collection.item_count - a.collection.item_count;
            if (diff !== 0) return diff;
        }
        if (sort === 'visibility') {
            const diff = (a.collection.visibility || '').localeCompare(
                b.collection.visibility || '',
            );
            if (diff !== 0) return diff;
        }
        return activityTime(b.collection) - activityTime(a.collection) || a.index - b.index;
    });
    return { counts, collections: rows.map(({ collection }) => collection) };
}
