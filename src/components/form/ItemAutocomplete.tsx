import { useEffect, useId, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useItemLookup } from './useItemLookup';
import type { ItemLookupSelection } from './itemLookupRecords';
import Icon from '../Icon';

interface Props {
    onSelect: (item: ItemLookupSelection) => void;
    /** Logical destination, independent of its position in a controlled draft. */
    targetKey: string | number;
    placeholder?: string;
    ariaLabel?: string;
    excludeIds?: readonly number[];
}

const ItemAutocomplete = ({ onSelect, targetKey, placeholder, ariaLabel, excludeIds }: Props) => {
    const lookup = useItemLookup(targetKey, onSelect, excludeIds);
    const [open, setOpen] = useState(false);
    const [active, setActive] = useState<ItemLookupSelection | null>(null);
    const wrapper = useRef<HTMLDivElement>(null);
    const listId = useId();
    const messageId = useId();
    const expanded = open && lookup.rows.length > 0;
    const index = expanded && active ? lookup.rows.indexOf(active) : -1;
    const loading = lookup.status === 'loading';
    const failed = lookup.status === 'error';
    const unavailable = lookup.status === 'session';
    const message = unavailable
        ? __('Your session changed. Reload the page before searching again.', 'free-library')
        : failed
          ? __('Items could not be loaded. Please try again.', 'free-library')
          : loading
            ? __('Searching library items…', 'free-library')
            : lookup.status === 'ready' && lookup.rows.length === 0
              ? __('No items found.', 'free-library')
              : '';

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

    const select = (item: ItemLookupSelection) => {
        lookup.select(item);
        setOpen(false);
        setActive(null);
    };
    return (
        <div className="relative" ref={wrapper}>
            <div className="relative">
                <input
                    role="combobox"
                    aria-autocomplete="list"
                    aria-expanded={expanded}
                    aria-controls={expanded ? listId : undefined}
                    aria-activedescendant={index >= 0 ? `${listId}-${index}` : undefined}
                    aria-describedby={message && (unavailable || open) ? messageId : undefined}
                    aria-busy={loading}
                    aria-label={
                        ariaLabel || placeholder || __('Search library items...', 'free-library')
                    }
                    type="text"
                    autoComplete="off"
                    value={lookup.query}
                    disabled={unavailable}
                    onChange={(event) => {
                        lookup.setQuery(event.target.value);
                        setOpen(true);
                        setActive(null);
                    }}
                    onFocus={() => setOpen(true)}
                    onBlur={(event) => {
                        if (!wrapper.current?.contains(event.relatedTarget)) setOpen(false);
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
                                      : (index + lookup.rows.length - 1) % lookup.rows.length;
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
                    className="w-full p-2 !pl-8 border fl-border-control-border rounded text-sm"
                    placeholder={placeholder || __('Search library items...', 'free-library')}
                />
                <Icon
                    name={loading ? 'update' : 'search'}
                    className={`absolute left-2 top-2.5 fl-text-muted ${loading ? 'animate-spin' : ''}`}
                />
            </div>
            {expanded && (
                <ul
                    id={listId}
                    role="listbox"
                    aria-label={__('Library items', 'free-library')}
                    className="free-library-item-autocomplete-results absolute z-50 m-0 mt-1 w-full list-none p-0 fl-bg-surface border fl-border-border shadow-lg max-h-60 overflow-y-auto rounded text-left"
                >
                    {lookup.rows.map((item, position) => (
                        <li
                            key={item.id}
                            role="presentation"
                            className="m-0 list-none border-b fl-border-border last:border-0"
                        >
                            <button
                                id={`${listId}-${position}`}
                                type="button"
                                role="option"
                                tabIndex={-1}
                                aria-selected={index === position}
                                className={`w-full px-3 py-2 hover:fl-bg-selection cursor-pointer text-sm fl-text-text text-left ${index === position ? 'fl-bg-selection' : ''}`}
                                onMouseDown={(event) => event.preventDefault()}
                                onClick={() => select(item)}
                            >
                                {item.title}
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            {message && (unavailable || open) && (
                <div className="mt-1 rounded border fl-border-border fl-bg-surface p-3 text-sm fl-text-muted">
                    <p id={messageId} role={unavailable || failed ? 'alert' : 'status'}>
                        {message}
                    </p>
                    {failed && !unavailable && (
                        <button
                            type="button"
                            className="mt-2 fl-text-link underline"
                            onClick={lookup.retry}
                        >
                            {__('Retry item search', 'free-library')}
                        </button>
                    )}
                </div>
            )}
        </div>
    );
};

export default ItemAutocomplete;
