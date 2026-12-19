import { useEffect, useId, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import Icon from '../Icon';

interface Option {
    value: string;
    label: string;
}

/** Search within the same authorized options as the original select. */
export default function SearchableFilter({
    label,
    value,
    options,
    onChange,
}: {
    label: string;
    value: string;
    options: Option[];
    onChange: (value: string) => void;
}) {
    const id = useId();
    const root = useRef<HTMLDivElement>(null);
    const trigger = useRef<HTMLButtonElement>(null);
    const input = useRef<HTMLInputElement>(null);
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [active, setActive] = useState(0);
    const matches = options.filter((option) =>
        option.label.toLocaleLowerCase().includes(query.toLocaleLowerCase().trim()),
    );
    const activeIndex = Math.min(active, Math.max(0, matches.length - 1));
    const close = (restoreFocus = false) => {
        setOpen(false);
        if (restoreFocus) trigger.current?.focus();
    };
    const choose = (option: Option) => {
        onChange(option.value);
        close(true);
    };
    useEffect(() => {
        if (!open) return;
        input.current?.focus();
        const outside = (event: PointerEvent) => {
            if (root.current && !event.composedPath().includes(root.current)) setOpen(false);
        };
        const doc = root.current?.ownerDocument;
        doc?.addEventListener('pointerdown', outside);
        return () => doc?.removeEventListener('pointerdown', outside);
    }, [open]);
    useEffect(() => {
        if (open)
            root.current
                ?.querySelector('[data-active="true"]')
                ?.scrollIntoView({ block: 'nearest' });
    }, [open, activeIndex]);
    return (
        <div
            ref={root}
            className="relative min-w-0"
            onBlur={(event) => {
                if (!event.currentTarget.contains(event.relatedTarget as Node)) close();
            }}
        >
            <button
                ref={trigger}
                type="button"
                aria-label={label}
                aria-describedby={`${id}-value`}
                aria-haspopup="dialog"
                aria-expanded={open}
                className="flex h-11 w-full items-center justify-between gap-2 rounded-md border fl-border-control-border fl-bg-surface px-3 text-left text-sm fl-text-text"
                onClick={() => {
                    setQuery('');
                    setActive(0);
                    setOpen(!open);
                }}
            >
                <span id={`${id}-value`} className="truncate">
                    {options.find((option) => option.value === value)?.label || label}
                </span>
                <Icon name="arrow-down-alt2" className="flex-shrink-0" />
            </button>
            {open && (
                <div
                    role="dialog"
                    aria-label={label}
                    className="absolute left-0 top-full z-40 mt-1 w-full min-w-0 rounded-lg border fl-border-control-border fl-bg-elevated p-2 shadow-lg"
                >
                    <input
                        ref={input}
                        role="combobox"
                        aria-label={label}
                        aria-expanded="true"
                        aria-autocomplete="list"
                        aria-controls={`${id}-options`}
                        aria-activedescendant={matches.length ? `${id}-${activeIndex}` : undefined}
                        value={query}
                        placeholder={__('Search…', 'free-library')}
                        className="h-9 w-full rounded border fl-border-control-border fl-bg-surface px-2 text-sm fl-text-text"
                        onChange={(event) => {
                            setQuery(event.target.value);
                            setActive(0);
                        }}
                        onKeyDown={(event) => {
                            if (event.key === 'Escape') {
                                event.preventDefault();
                                event.stopPropagation();
                                close(true);
                            } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                                event.preventDefault();
                                setActive(
                                    Math.max(
                                        0,
                                        Math.min(
                                            matches.length - 1,
                                            activeIndex + (event.key === 'ArrowDown' ? 1 : -1),
                                        ),
                                    ),
                                );
                            } else if (event.key === 'Enter' && matches[activeIndex]) {
                                event.preventDefault();
                                choose(matches[activeIndex]);
                            }
                        }}
                    />
                    <div
                        id={`${id}-options`}
                        role="listbox"
                        aria-label={label}
                        className="mt-2 max-h-60 overflow-y-auto"
                    >
                        {matches.map((option, index) => (
                            <button
                                key={option.value}
                                id={`${id}-${index}`}
                                type="button"
                                role="option"
                                aria-selected={option.value === value}
                                tabIndex={-1}
                                data-active={index === activeIndex}
                                className={`block w-full rounded px-2 py-2 text-left text-sm whitespace-normal break-words ${index === activeIndex ? 'fl-bg-selection fl-text-text' : 'fl-text-text hover:fl-bg-sunken'}`}
                                onMouseDown={(event) => event.preventDefault()}
                                onClick={() => choose(option)}
                            >
                                {option.label}
                            </button>
                        ))}
                    </div>
                    {!matches.length && (
                        <p role="status" className="p-2 text-sm fl-text-muted">
                            {__('No matches', 'free-library')}
                        </p>
                    )}
                </div>
            )}
        </div>
    );
}
