import { useEffect, useId, useLayoutEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { ParentItemChoice } from './parentItemRecords';
import { useParentItemLookup } from './useParentItemLookup';

interface Props {
    typeKey: string;
    parentId: string | number;
    label: string;
    onChange: (item: ParentItemChoice | null) => void;
}

export default function ParentItemSelector({ typeKey, parentId, label, onChange }: Props) {
    const lookup = useParentItemLookup(typeKey, parentId, onChange);
    const [open, setOpen] = useState(false);
    const [active, setActive] = useState<ParentItemChoice | null>(null);
    const wrapper = useRef<HTMLDivElement>(null);
    const searchInput = useRef<HTMLInputElement>(null);
    const returnFocus = useRef<{ typeKey: string; parentKey: string } | null>(null);
    const prefix = useId();
    const expanded = !lookup.hasParent && open && lookup.rows.length > 0;
    const index = expanded && active ? lookup.rows.indexOf(active) : -1;
    const unavailable = lookup.status === 'session';
    const failed = lookup.status === 'error';
    const loading = lookup.status === 'loading';
    const title = lookup.rows[0]?.title;
    const message = unavailable
        ? __('Your session changed. Reload the page before searching again.', 'free-library')
        : failed
          ? lookup.hasParent
              ? __('The selected parent could not be loaded.', 'free-library')
              : __('Parent items could not be loaded. Please try again.', 'free-library')
          : loading
            ? lookup.hasParent
                ? __('Loading parent item…', 'free-library')
                : __('Searching parent items…', 'free-library')
            : !lookup.hasParent && lookup.status === 'ready' && lookup.rows.length === 0
              ? __('No parent items found.', 'free-library')
              : '';
    const select = (item: ParentItemChoice) => {
        lookup.change(item);
        setOpen(false);
        setActive(null);
    };
    useLayoutEffect(() => {
        const pending = returnFocus.current;
        if (!pending) return;
        if (
            pending.typeKey !== typeKey ||
            unavailable ||
            (lookup.hasParent && pending.parentKey !== String(parentId))
        ) {
            returnFocus.current = null;
        } else if (!lookup.hasParent) {
            returnFocus.current = null;
            searchInput.current?.focus();
        }
    }, [lookup.hasParent, typeKey, parentId, unavailable]);
    useEffect(() => {
        const outside = (event: MouseEvent) => {
            if (wrapper.current && !event.composedPath().includes(wrapper.current)) setOpen(false);
        };
        document.addEventListener('mousedown', outside);
        return () => document.removeEventListener('mousedown', outside);
    }, []);
    useEffect(() => {
        if (index >= 0)
            wrapper.current
                ?.querySelector<HTMLElement>('[aria-selected="true"]')
                ?.scrollIntoView?.({ block: 'nearest' });
    }, [index]);

    return (
        <div className="fl-bg-sunken p-4 rounded border fl-border-border" ref={wrapper}>
            {lookup.hasParent ? (
                <>
                    <div className="block font-bold mb-1">{label}</div>
                    <div className="flex items-center justify-between gap-3 rounded border fl-border-border fl-bg-surface p-2">
                        <span className="min-w-0 break-words">
                            {lookup.status === 'ready'
                                ? title || __('Untitled item', 'free-library')
                                : __('Selected parent', 'free-library')}
                        </span>
                        <button
                            type="button"
                            aria-label={__('Remove parent item', 'free-library')}
                            className="shrink-0 p-2 fl-text-danger"
                            disabled={unavailable}
                            onClick={() => {
                                returnFocus.current = { typeKey, parentKey: String(parentId) };
                                lookup.change(null);
                            }}
                        >
                            &times;
                        </button>
                    </div>
                </>
            ) : (
                <>
                    <label htmlFor={`${prefix}-input`} className="block font-bold mb-1">
                        {label}
                    </label>
                    <div className="relative">
                        <input
                            ref={searchInput}
                            id={`${prefix}-input`}
                            type="text"
                            role="combobox"
                            aria-autocomplete="list"
                            aria-expanded={expanded}
                            aria-controls={expanded ? `${prefix}-list` : undefined}
                            aria-activedescendant={index >= 0 ? `${prefix}-${index}` : undefined}
                            aria-describedby={message && open ? `${prefix}-message` : undefined}
                            aria-busy={loading}
                            autoComplete="off"
                            value={lookup.query}
                            disabled={unavailable}
                            placeholder={__('Search for parent item...', 'free-library')}
                            className="w-full p-2 border fl-border-control-border rounded"
                            onFocus={() => setOpen(true)}
                            onBlur={(event) => {
                                if (!wrapper.current?.contains(event.relatedTarget)) setOpen(false);
                            }}
                            onChange={(event) => {
                                lookup.setQuery(event.target.value);
                                setOpen(true);
                                setActive(null);
                            }}
                            onKeyDown={(event) => {
                                if (event.nativeEvent.isComposing) return;
                                if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                                    if (!lookup.rows.length) return;
                                    event.preventDefault();
                                    setOpen(true);
                                    const next =
                                        event.key === 'ArrowDown'
                                            ? (index + 1) % lookup.rows.length
                                            : index < 0
                                              ? lookup.rows.length - 1
                                              : (index + lookup.rows.length - 1) %
                                                lookup.rows.length;
                                    setActive(lookup.rows[next] ?? null);
                                } else if (event.key === 'Enter') {
                                    event.preventDefault();
                                    const item = lookup.rows[index];
                                    if (item) select(item);
                                } else if (event.key === 'Escape' && open) {
                                    event.preventDefault();
                                    event.stopPropagation();
                                    setOpen(false);
                                    setActive(null);
                                }
                            }}
                        />
                        {expanded && (
                            <ul
                                id={`${prefix}-list`}
                                role="listbox"
                                aria-label={__('Parent items', 'free-library')}
                                className="free-library-item-autocomplete-results absolute z-50 m-0 mt-1 w-full list-none p-0 fl-bg-surface border fl-border-border shadow-lg max-h-48 overflow-y-auto rounded"
                            >
                                {lookup.rows.map((item, position) => (
                                    <li key={item.id} role="presentation" className="m-0 list-none">
                                        <button
                                            id={`${prefix}-${position}`}
                                            type="button"
                                            role="option"
                                            tabIndex={-1}
                                            aria-selected={index === position}
                                            className={`w-full p-2 text-left text-sm hover:fl-bg-selection ${index === position ? 'fl-bg-selection' : ''}`}
                                            onMouseDown={(event) => event.preventDefault()}
                                            onClick={() => select(item)}
                                        >
                                            {item.title || __('Untitled item', 'free-library')}
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                </>
            )}
            {message && (lookup.hasParent || unavailable || open) && (
                <div className="mt-2 text-sm fl-text-muted">
                    <p id={`${prefix}-message`} role={failed || unavailable ? 'alert' : 'status'}>
                        {message}
                    </p>
                    {failed && !lookup.invalidParent && (
                        <button
                            type="button"
                            className="mt-2 fl-text-link underline"
                            onClick={lookup.retry}
                        >
                            {__('Retry parent lookup', 'free-library')}
                        </button>
                    )}
                </div>
            )}
        </div>
    );
}
