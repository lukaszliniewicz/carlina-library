import { isRecord as record } from '../../utils/records';
import { __ } from '@wordpress/i18n';
import { Link } from 'react-router-dom';
import Icon from '../Icon';
import { withShareTokenFragment } from '../../hooks/useShareToken';
import { slugSegment } from '../../utils/itemPath';

interface VisibleCollection {
    id: number;
    title: string;
    slug: string;
    visibility: 'public' | 'private';
    requires_share_token?: boolean;
}

/** Keep optional membership navigation complete; malformed rows never become links. */
function readCollections(value: unknown): readonly VisibleCollection[] {
    if (!Array.isArray(value)) return [];
    const rows: readonly unknown[] = value;
    const collections: VisibleCollection[] = [];
    const ids = new Set<number>();
    for (const row of rows) {
        if (
            !record(row) ||
            typeof row.id !== 'number' ||
            !Number.isSafeInteger(row.id) ||
            row.id <= 0 ||
            ids.has(row.id) ||
            typeof row.title !== 'string' ||
            typeof row.slug !== 'string' ||
            (row.visibility !== 'public' && row.visibility !== 'private') ||
            (row.requires_share_token !== undefined &&
                typeof row.requires_share_token !== 'boolean')
        )
            return [];
        ids.add(row.id);
        collections.push({
            id: row.id,
            title: row.title,
            slug: row.slug,
            visibility: row.visibility,
            requires_share_token: row.requires_share_token === true,
        });
    }
    return collections;
}

/** Only the server's authorized membership projection belongs here. */
export default function ItemCollections({
    collections = [],
    shareToken = '',
}: {
    collections?: unknown;
    shareToken?: string;
}) {
    const visible = readCollections(collections).filter(
        (collection) => collection.slug && (!collection.requires_share_token || shareToken),
    );
    if (!visible.length) return null;
    return (
        <section className="mb-8" aria-label={__('In collections', 'free-library')}>
            <h3 className="mb-3 text-sm font-semibold fl-text-muted">
                {__('In collections', 'free-library')}
            </h3>
            <ul className="m-0 flex list-none flex-wrap gap-2 p-0">
                {visible.map((collection) => (
                    <li key={collection.id} className="max-w-full">
                        <Link
                            to={withShareTokenFragment(
                                `/collection/${slugSegment(collection.slug)}`,
                                collection.requires_share_token ? shareToken : '',
                            )}
                            className="inline-flex max-w-full items-center gap-2 rounded-lg border fl-border-border fl-bg-surface px-3 py-2 text-sm fl-text-text hover:fl-bg-sunken hover:fl-border-control-border"
                        >
                            <Icon name="portfolio" className="h-4 w-4 shrink-0 fl-text-muted" />
                            <span className="min-w-0 break-words">{collection.title}</span>
                            {collection.visibility === 'private' && (
                                <span className="shrink-0 text-xs fl-text-muted">
                                    {__('Private', 'free-library')}
                                </span>
                            )}
                        </Link>
                    </li>
                ))}
            </ul>
        </section>
    );
}
