/**
 * One bar over the catalogue: what to look for, in which order, and as cards or as a list. Where a pointer can rest on
 * a symbol it says there what it does; on touch screens and in E-ink the words stand beside it. A phone has room for
 * those of the filters and the order only.
 */
import { useEffect, useId, useRef, useState } from '@wordpress/element';
import type { FormEvent, ReactNode } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import ActionPopover from '../ActionPopover';
import Icon from '../Icon';
import SearchField from '../ui/SearchField';
import SelectField from '../ui/SelectField';
import type { CatalogueFilterState } from '../../utils/catalogueMetadata';

type View = CatalogueFilterState['viewMode'];

interface Props {
    filters: Pick<CatalogueFilterState, 'keyword' | 'searchIn' | 'sortBy' | 'sortOrder'>;
    view: View;
    /** Whether works can be sorted by what this reader gave them. */
    ratings: boolean;
    onKeyword: (value: string) => void;
    onSearchIn: (value: string) => void;
    onSubmit: () => void;
    onSort: (sortBy: string, sortOrder: string) => void;
    onView: (view: View) => void;
    /** What opens the filters where they have no column of their own. */
    children?: ReactNode;
}

const onMac = () => /Mac|iPhone|iPad/.test(navigator.platform);

/** Ctrl+K, or ⌘K, goes to the field from anywhere on the page, unless a dialog has the page. */
function useSearchKey(form: { readonly current: HTMLFormElement | null }) {
    useEffect(() => {
        const listen = (event: KeyboardEvent) => {
            if (event.key.toLowerCase() !== 'k' || event.altKey || event.shiftKey) return;
            if (onMac() ? !event.metaKey || event.ctrlKey : !event.ctrlKey || event.metaKey) return;
            const field = form.current?.querySelector('input');
            const root = field?.getRootNode();
            if (!field || !(root instanceof Document || root instanceof ShadowRoot)) return;
            // A dialog may stand in the same root, or be a root of its own that keeps the focus.
            const open = '[aria-modal="true"]';
            if (event.defaultPrevented || root.querySelector(open)) return;
            if (event.composedPath().some((part) => part instanceof Element && part.matches(open)))
                return;
            event.preventDefault();
            field.focus();
            field.select();
        };
        window.addEventListener('keydown', listen);
        return () => window.removeEventListener('keydown', listen);
    }, [form]);
}

function SearchHelp({ words }: { words: string }) {
    const id = useId();
    const [open, setOpen] = useState(false);
    const button = useRef<HTMLButtonElement>(null);
    const label = __('How to search', 'free-library');
    return (
        <>
            <button
                ref={button}
                type="button"
                className="fl-bar-button"
                data-hint={open ? undefined : label}
                aria-label={label}
                aria-expanded={open}
                aria-controls={open ? id : undefined}
                onClick={() => setOpen((was) => !was)}
            >
                <Icon name="editor-help" />
            </button>
            {open && (
                <ActionPopover
                    id={id}
                    label={label}
                    anchor={button}
                    width={288}
                    onClose={() => setOpen(false)}
                >
                    <div className="space-y-2 px-4 py-2 font-normal leading-relaxed">
                        <p className="m-0">{words}</p>
                        <p className="m-0 fl-text-muted">
                            {sprintf(
                                /* translators: %s: keys such as Ctrl+K. */
                                __('%s brings you to the search field.', 'free-library'),
                                onMac() ? '⌘K' : 'Ctrl+K',
                            )}
                        </p>
                    </div>
                </ActionPopover>
            )}
        </>
    );
}

/** Cards or a list. */
export function CatalogueViews({ view, onView }: Pick<Props, 'view' | 'onView'>) {
    const views: readonly [View, string, string][] = [
        ['default', 'grid-view', __('Cards', 'free-library')],
        ['compact', 'list-view', __('List', 'free-library')],
    ];
    return (
        <div data-display-segmented="" className="fl-bar-views">
            {views.map(([value, icon, label]) => (
                <button
                    key={value}
                    type="button"
                    className="fl-bar-button"
                    data-hint={label}
                    aria-label={label}
                    aria-pressed={view === value}
                    onClick={() => onView(value)}
                >
                    <Icon name={icon} />
                    <span className="fl-bar-word" aria-hidden="true">
                        {label}
                    </span>
                </button>
            ))}
        </div>
    );
}

export default function CatalogueBar({
    filters,
    view,
    ratings,
    onKeyword,
    onSearchIn,
    onSubmit,
    onSort,
    onView,
    children,
}: Props) {
    const form = useRef<HTMLFormElement>(null);
    const helpId = useId();
    useSearchKey(form);
    const orders = [
        ['search_relevance-desc', __('Relevance', 'free-library')],
        ['date_created-desc', __('Recently added', 'free-library')],
        ['date_created-asc', __('Earliest added', 'free-library')],
        ['title-asc', __('Title (A-Z)', 'free-library')],
        ['title-desc', __('Title (Z-A)', 'free-library')],
        ...(ratings ? [['my_rating-desc', __('My rating', 'free-library')]] : []),
    ] as const;
    const order = `${filters.sortBy}-${filters.sortOrder}`;
    const orderName = orders.find(([value]) => value === order)?.[1] ?? '';
    const words = __(
        'Use words together, "a quoted phrase", or -word to exclude a term.',
        'free-library',
    );
    const submit = (event: FormEvent) => {
        event.preventDefault();
        onSubmit();
    };

    return (
        <div className="fl-browse-controls">
            <form ref={form} role="search" className="fl-bar-search" onSubmit={submit}>
                <SearchField
                    shellClassName="fl-bar-field"
                    inputClassName="border-none focus:ring-0 fl-text-text fl-placeholder-muted sm:text-sm"
                    placeholder={__('Search library…', 'free-library')}
                    value={filters.keyword}
                    onChange={(event) => onKeyword(event.target.value)}
                    type="search"
                    enterKeyHint="search"
                    aria-label={__('Search library', 'free-library')}
                    aria-describedby={helpId}
                    maxLength={200}
                />
                <SelectField
                    shellClassName="fl-bar-scope"
                    className="border-none bg-transparent text-sm fl-text-muted focus:ring-0"
                    aria-label={__('Search in', 'free-library')}
                    value={filters.searchIn}
                    onChange={(event) => onSearchIn(event.target.value)}
                >
                    <option value="all">{__('All Fields', 'free-library')}</option>
                    <option value="title">{__('Title', 'free-library')}</option>
                    <option value="author">{__('Author', 'free-library')}</option>
                    <option value="description">{__('Description', 'free-library')}</option>
                </SelectField>
                {/* The list follows the typing. This is for whoever looks for a button. */}
                <button type="submit" className="fl-bar-submit">
                    {__('Search', 'free-library')}
                </button>
                <span id={helpId} hidden>
                    {words}
                </span>
                <SearchHelp words={words} />
            </form>
            <div className="fl-bar-options">
                {children}
                <div
                    className="fl-bar-sort"
                    data-hint={
                        orderName
                            ? /* translators: %s: the present order, such as "Recently added". */
                              sprintf(__('Sort: %s', 'free-library'), orderName)
                            : __('Sort', 'free-library')
                    }
                >
                    <Icon name="sort" className="fl-bar-sort-symbol" />
                    <select
                        aria-label={__('Sort', 'free-library')}
                        value={order}
                        onChange={(event) => {
                            const [sortBy, sortOrder] = event.target.value.split('-');
                            if (sortBy === undefined || sortOrder === undefined) return;
                            onSort(sortBy, sortOrder);
                        }}
                        className="block h-11 w-full min-w-0 rounded-md fl-border-control-border fl-bg-surface px-8 py-0 text-center text-sm [text-align-last:center] focus:fl-border-focus focus:outline-none focus:fl-ring-focus"
                    >
                        {orders.map(([value, label]) => (
                            <option key={value} value={value}>
                                {label}
                            </option>
                        ))}
                    </select>
                    <Icon
                        name="arrow-down-alt2"
                        className="fl-bar-sort-arrow pointer-events-none absolute end-2 top-1/2 mt-[0.5px] -translate-y-1/2 fl-text-text"
                    />
                </div>
                <CatalogueViews view={view} onView={onView} />
            </div>
        </div>
    );
}
