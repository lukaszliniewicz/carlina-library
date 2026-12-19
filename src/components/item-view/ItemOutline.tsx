import { __ } from '@wordpress/i18n';
import { Link } from 'react-router-dom';
import { withShareTokenFragment } from '../../hooks/useShareToken';
import { itemPath } from '../../utils/itemPath';
import Icon from '../Icon';
import { ListSkeleton } from '../ui/Skeleton';
import { typeLabel } from '../../utils/typeLabels';
import type { ItemOutlineRequest } from './itemOutline';
import { useItemOutlineRead } from './useItemOutlineRead';

/** A separate paged outline never represents an empty or complete editable tree. */
export default function ItemOutline({ request }: { request: ItemOutlineRequest }) {
    const { status, page, next, restart } = useItemOutlineRead(request);
    if (status === 'session') return null;
    const loading = status === 'loading';
    const announcement = loading
        ? __('Loading contents…', 'free-library')
        : status === 'error'
          ? __('Contents could not be loaded. Start over to try again.', 'free-library')
          : page?.items.length === 0
            ? __('Nothing to show on this page.', 'free-library')
            : __('Contents loaded.', 'free-library');
    return (
        <div className="space-y-4">
            <p className="text-sm fl-text-muted">
                {__('Browse the contents a page at a time.', 'free-library')}
            </p>
            {/* The live region announces every state; only the error and the
                empty page are also shown, the wait is shown as a skeleton. */}
            <div role="status" aria-live="polite" className="sr-only">
                {announcement}
            </div>
            {status === 'error' || page?.items.length === 0 ? (
                <p className="text-sm fl-text-muted">{announcement}</p>
            ) : null}
            {loading && <ListSkeleton />}
            {!loading && page && page.items.length > 0 && (
                <ul className="rounded-lg border fl-border-border fl-bg-surface">
                    {page.items.map((node) => (
                        <li
                            key={node.id}
                            className="flex items-start gap-3 border-b fl-border-border p-4 last:border-0"
                        >
                            <Icon
                                name={
                                    node.typeSlug === 'video'
                                        ? 'video-alt3'
                                        : node.kind === 'structure'
                                          ? 'menu'
                                          : 'media-document'
                                }
                                className="mt-1 shrink-0 fl-text-muted"
                            />
                            <div className="min-w-0">
                                {node.slug ? (
                                    <Link
                                        className="break-words font-semibold fl-text-link hover:underline"
                                        to={withShareTokenFragment(
                                            itemPath(node.slug),
                                            request.shareToken,
                                        )}
                                    >
                                        {node.title.trim() || __('Untitled item', 'free-library')}
                                    </Link>
                                ) : (
                                    <span className="break-words font-semibold">
                                        {node.title.trim() || __('Untitled item', 'free-library')}
                                    </span>
                                )}
                                <p className="mt-1 text-sm fl-text-muted">
                                    {typeLabel({ slug: node.typeSlug, name: node.typeName }) ||
                                        (node.kind === 'structure'
                                            ? __('Part', 'free-library')
                                            : __('Resource', 'free-library'))}
                                </p>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            <nav className="flex flex-wrap gap-3" aria-label={__('Contents pages', 'free-library')}>
                <button
                    type="button"
                    className="min-h-[44px] rounded border fl-border-control-border fl-bg-surface px-4 py-2 disabled:opacity-50"
                    disabled={loading}
                    onClick={restart}
                >
                    {__('Start over', 'free-library')}
                </button>
                <button
                    type="button"
                    className="min-h-[44px] rounded border fl-border-control-border fl-bg-surface px-4 py-2 disabled:opacity-50"
                    disabled={loading || !page?.nextCursor}
                    onClick={next}
                >
                    {__('Next page', 'free-library')}
                </button>
            </nav>
        </div>
    );
}
