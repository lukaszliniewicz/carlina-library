import { useEffect, useId, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { ChevronRight } from 'lucide-react';
import Icon from '../Icon';
import type { ReaderContentEntry } from './readerNavigationTypes';

interface ReaderContentsProps {
    entries: readonly ReaderContentEntry[];
    onSelect: (entry: ReaderContentEntry) => void;
    onShare: (entry: ReaderContentEntry) => void;
    /** The entry the reader is in, marked "You are here", with its parents open. */
    currentId?: string;
}

/** Ids of the branches that contain `id` (its proper ancestors), outermost first. */
const ancestorKeys = (entries: readonly ReaderContentEntry[], id: string): string[] => {
    for (const entry of entries) {
        if (entry.children.some((child) => child.id === id)) return [entry.id];
        const found = ancestorKeys(entry.children, id);
        if (found.length > 0) return [entry.id, ...found];
    }
    return [];
};

/** Ids of every entry that has children. */
const branchKeys = (entries: readonly ReaderContentEntry[]): string[] =>
    entries.flatMap((entry) =>
        entry.children.length > 0 ? [entry.id, ...branchKeys(entry.children)] : [],
    );

const CHEVRON_HIT_CLASS = 'h-8 w-8 shrink-0 pointer-coarse:h-11 pointer-coarse:w-11';

/**
 * The contents tree. Open state is local: it seeds from the current entry's ancestors, and a new
 * current entry adds its ancestors without closing anything the member opened by hand.
 */
export default function ReaderContents({
    entries,
    onSelect,
    onShare,
    currentId,
}: ReaderContentsProps) {
    const baseId = useId().replace(/[^A-Za-z0-9_-]/g, '');
    const [openKeys, setOpenKeys] = useState<ReadonlySet<string>>(
        () => new Set(currentId ? ancestorKeys(entries, currentId) : []),
    );
    const previousCurrentId = useRef(currentId);
    useEffect(() => {
        if (currentId === previousCurrentId.current) return;
        previousCurrentId.current = currentId;
        if (!currentId) return;
        const ancestors = ancestorKeys(entries, currentId);
        if (ancestors.length === 0) return;
        setOpenKeys((open) => {
            if (ancestors.every((key) => open.has(key))) return open;
            return new Set([...open, ...ancestors]);
        });
    }, [currentId, entries]);

    const toggle = (id: string) =>
        setOpenKeys((open) => {
            const next = new Set(open);
            if (next.has(id)) next.delete(id);
            else next.add(id);
            return next;
        });

    const branches = branchKeys(entries);
    const nested = branches.length > 0;
    const allOpen = nested && branches.every((key) => openKeys.has(key));

    const renderEntries = (list: readonly ReaderContentEntry[], depth: number) =>
        list.map((entry) => {
            /* translators: %s: contents entry title. */
            const actionsLabel = sprintf(__('Actions for %s', 'free-library'), entry.label);
            /* translators: %s: contents entry title. */
            const shareLabel = sprintf(__('Share from %s', 'free-library'), entry.label);
            const hasChildren = entry.children.length > 0;
            const open = openKeys.has(entry.id);
            const childListId = `${baseId}-children-${entry.id}`;
            let toggleLabel: string;
            if (open) {
                /* translators: %s: contents entry title. */
                toggleLabel = sprintf(__('Hide subsections of %s', 'free-library'), entry.label);
            } else {
                /* translators: %s: contents entry title. */
                toggleLabel = sprintf(__('Show subsections of %s', 'free-library'), entry.label);
            }
            const current = currentId !== undefined && entry.id === currentId;
            const label = (
                <span className="flex min-w-0 flex-1 items-start gap-2">
                    <span className="min-w-0 flex-1 break-words">
                        <span className={`block line-clamp-2 ${current ? 'font-semibold' : ''}`}>
                            {entry.label}
                        </span>
                        {current && (
                            <span className="mt-0.5 block text-[11px] font-semibold fl-text-link">
                                {__('You are here', 'free-library')}
                            </span>
                        )}
                        {entry.byline && (
                            <span className="mt-0.5 block text-[11px] fl-text-muted line-clamp-2">
                                {entry.byline}
                            </span>
                        )}
                    </span>
                    {entry.locationLabel && (
                        <span className="flex-shrink-0 text-[11px] tabular-nums fl-text-muted">
                            {entry.locationLabel}
                        </span>
                    )}
                </span>
            );
            return (
                <li key={entry.id}>
                    <div
                        className={`fl-reader-toc-row flex items-start rounded ${current ? 'fl-bg-selection' : ''}`}
                        style={{ paddingLeft: `${Math.min(depth, 5) * 12}px` }}
                    >
                        {hasChildren ? (
                            <button
                                type="button"
                                onClick={() => toggle(entry.id)}
                                aria-expanded={open}
                                aria-controls={childListId}
                                aria-label={toggleLabel}
                                title={toggleLabel}
                                className={`flex items-center justify-center rounded fl-text-muted hover:fl-bg-selection focus:fl-bg-selection ${CHEVRON_HIT_CLASS}`}
                            >
                                <Icon
                                    name={ChevronRight}
                                    className={`h-4 w-4 transition-transform ${open ? 'rotate-90' : ''}`}
                                />
                            </button>
                        ) : (
                            <span aria-hidden="true" className={CHEVRON_HIT_CLASS} />
                        )}
                        {entry.locator ? (
                            <button
                                type="button"
                                onClick={() => onSelect(entry)}
                                aria-current={current ? 'location' : undefined}
                                className={`flex min-w-0 flex-1 items-start rounded px-1.5 py-2 text-left text-sm leading-snug fl-text-text hover:fl-bg-selection focus:fl-bg-selection pointer-coarse:min-h-11`}
                            >
                                {label}
                            </button>
                        ) : (
                            <div className="min-w-0 flex-1 py-2 text-sm font-semibold fl-text-text">
                                {label}
                            </div>
                        )}
                        {Boolean(entry.locator) && (
                            <details className="fl-toc-actions group relative flex-shrink-0">
                                <summary
                                    className="flex h-9 w-9 cursor-pointer list-none items-center justify-center rounded fl-text-muted hover:fl-bg-selection pointer-coarse:h-11 pointer-coarse:w-11 [&::-webkit-details-marker]:hidden"
                                    aria-label={actionsLabel}
                                    title={actionsLabel}
                                >
                                    <Icon name="ellipsis" />
                                </summary>
                                <div className="absolute right-0 top-full z-20 rounded-lg border fl-border-border fl-bg-surface p-1 shadow-lg">
                                    <button
                                        type="button"
                                        className="inline-flex min-h-11 items-center gap-2 whitespace-nowrap rounded px-3 text-sm fl-text-link hover:fl-bg-selection"
                                        aria-label={shareLabel}
                                        onClick={(event) => {
                                            const details = event.currentTarget.closest('details');
                                            if (details) {
                                                details.open = false;
                                                details.querySelector('summary')?.focus();
                                            }
                                            onShare(entry);
                                        }}
                                    >
                                        <Icon name="share" />
                                        {__('Share', 'free-library')}
                                    </button>
                                </div>
                            </details>
                        )}
                    </div>
                    {hasChildren && (
                        <ul
                            id={childListId}
                            hidden={!open}
                            className="m-0 mt-1 list-none space-y-1 p-0"
                        >
                            {renderEntries(entry.children, depth + 1)}
                        </ul>
                    )}
                </li>
            );
        });

    return (
        <div>
            {nested && (
                <div className="mb-1 flex justify-end">
                    <button
                        type="button"
                        onClick={() => setOpenKeys(allOpen ? new Set<string>() : new Set(branches))}
                        className="inline-flex min-h-8 items-center rounded px-2 text-xs font-semibold fl-text-link hover:fl-bg-selection pointer-coarse:min-h-11"
                    >
                        {allOpen
                            ? __('Collapse all', 'free-library')
                            : __('Expand all', 'free-library')}
                    </button>
                </div>
            )}
            <ul className="m-0 list-none space-y-1 p-0">{renderEntries(entries, 0)}</ul>
        </div>
    );
}
