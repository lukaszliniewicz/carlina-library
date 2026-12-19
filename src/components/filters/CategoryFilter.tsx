import { useState, useEffect, useId, useRef, useCallback } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { categoryChoiceRows } from '../../utils/categoryRegistry';
import { useCategoryRegistry } from '../../hooks/useCategoryRegistry';
import Icon from '../Icon';
import ActionPopover from '../ActionPopover';
import { FacetValue, facetChoices } from '../../services/catalogueFacets';

interface Props {
    available: FacetValue[];
    selectedSlugs: string; // Comma separated
    onChange: (slugs: string) => void;
}

const CategoryFilter = ({ selectedSlugs, onChange, available }: Props) => {
    const fieldIdPrefix = useId();
    const [isOpen, setIsOpen] = useState(false);
    const trigger = useRef<HTMLButtonElement>(null);
    const close = useCallback(() => setIsOpen(false), []);
    const read = useCategoryRegistry(isOpen);
    const selectedArray = selectedSlugs ? selectedSlugs.split(',').filter(Boolean) : [];

    const toggleCategory = (slug: string) => {
        if (!read.current()) return;
        const newSelection = selectedArray.includes(slug)
            ? selectedArray.filter((s) => s !== slug)
            : [...selectedArray, slug];
        onChange(newSelection.join(','));
    };

    const [expanded, setExpanded] = useState<string[]>([]);

    // A selection made elsewhere (a URL, a quick filter, an earlier session of
    // this control) opens its ancestors, so the checked box is visible. Only a
    // newly selected slug opens anything: a branch the member collapsed stays
    // collapsed when they tick a category elsewhere.
    const expandedFor = useRef<string[]>([]);
    useEffect(() => {
        const registry = read.model;
        if (!registry) return;
        const selected = selectedSlugs ? selectedSlugs.split(',').filter(Boolean) : [];
        const newlySelected = selected.filter((slug) => !expandedFor.current.includes(slug));
        expandedFor.current = selected;
        if (newlySelected.length === 0) return;
        const ancestors: string[] = [];
        registry.rows.forEach((row, index) => {
            if (!newlySelected.includes(row.category.slug)) return;
            let depth = row.depth;
            for (let previous = index - 1; previous >= 0 && depth > 0; previous--) {
                const candidate = registry.rows[previous];
                if (!candidate || candidate.depth >= depth) continue;
                ancestors.push(candidate.category.slug);
                depth = candidate.depth;
            }
        });
        if (ancestors.length === 0) return;
        setExpanded((previous) => {
            const merged = [...previous];
            for (const slug of ancestors) if (!merged.includes(slug)) merged.push(slug);
            return merged.length === previous.length ? previous : merged;
        });
    }, [selectedSlugs, read.model]);

    const toggleExpand = (e: React.MouseEvent, slug: string) => {
        e.preventDefault();
        e.stopPropagation();
        setExpanded((prev) =>
            prev.includes(slug) ? prev.filter((s) => s !== slug) : [...prev, slug],
        );
    };

    const choices = new Set(facetChoices(available, selectedSlugs));
    const rows = categoryChoiceRows(read.model, choices);
    let foldedDepth = Infinity;
    const visibleRows = rows.filter((row) => {
        if (row.depth > foldedDepth) return false;
        foldedDepth = row.hasChildren && !expanded.includes(row.slug) ? row.depth : Infinity;
        return true;
    });
    const renderTree = () => (
        <ul className="list-none m-0 p-0">
            {visibleRows.map((cat) => {
                const isExpanded = expanded.includes(cat.slug);
                return (
                    <li
                        key={cat.slug}
                        className="mb-1"
                        style={{ marginInlineStart: `${cat.depth * 20}px` }}
                    >
                        <div className="flex items-center hover:fl-bg-sunken rounded px-1 py-2">
                            <button
                                type="button"
                                aria-label={cat.name}
                                aria-expanded={cat.hasChildren ? isExpanded : undefined}
                                tabIndex={cat.hasChildren ? 0 : -1}
                                aria-hidden={!cat.hasChildren}
                                onClick={(event) => toggleExpand(event, cat.slug)}
                                className={`p-1 me-1 fl-text-muted hover:fl-text-text transition-colors focus-visible:ring-2 focus-visible:fl-ring-focus ${cat.hasChildren ? '' : 'invisible'}`}
                            >
                                <Icon
                                    name={isExpanded ? 'arrow-down-alt2' : 'arrow-right-alt2'}
                                    className="text-sm"
                                />
                            </button>
                            <label
                                htmlFor={`${fieldIdPrefix}-${cat.slug}`}
                                className="flex min-w-0 items-center cursor-pointer flex-grow select-none"
                            >
                                <input
                                    id={`${fieldIdPrefix}-${cat.slug}`}
                                    type="checkbox"
                                    disabled={!choices.has(cat.slug) || !read.current()}
                                    checked={selectedArray.includes(cat.slug)}
                                    onChange={() => toggleCategory(cat.slug)}
                                    className="me-2 h-4 w-4 shrink-0 fl-text-link fl-border-control-border rounded focus:fl-ring-focus"
                                />
                                <span className="min-w-0 break-words text-sm fl-text-text">
                                    {cat.name}
                                </span>
                            </label>
                        </div>
                    </li>
                );
            })}
        </ul>
    );

    return (
        <>
            <button
                type="button"
                ref={trigger}
                aria-haspopup="dialog"
                className="w-full text-start p-2 border fl-border-control-border rounded fl-bg-surface flex justify-between items-center shadow-sm h-10"
                aria-expanded={isOpen}
                aria-controls={`${fieldIdPrefix}-categories`}
                onClick={() => setIsOpen(!isOpen)}
            >
                <span className="truncate block me-2 text-sm">
                    {selectedArray.length
                        ? sprintf(
                              /* translators: %d: number of selected entries. */
                              _n(
                                  '%d selected',
                                  '%d selected',
                                  selectedArray.length,
                                  'free-library',
                              ),
                              selectedArray.length,
                          )
                        : __('All Categories', 'free-library')}
                </span>
                <Icon name="arrow-down-alt2" />
            </button>

            {isOpen && (
                <ActionPopover
                    id={`${fieldIdPrefix}-categories`}
                    label={__('Categories', 'free-library')}
                    anchor={trigger}
                    onClose={close}
                    width={400}
                    align="start"
                >
                    <div className="flex items-center justify-between gap-3 border-b fl-border-border px-4 py-3">
                        <h3 className="text-base font-semibold fl-text-text">
                            {__('Categories', 'free-library')}
                        </h3>
                        <button
                            type="button"
                            onClick={() => {
                                close();
                                trigger.current?.focus();
                            }}
                            className="rounded p-2 fl-text-muted hover:fl-bg-sunken"
                            aria-label={__('Close categories', 'free-library')}
                        >
                            <Icon name="no-alt" />
                        </button>
                    </div>
                    <div className="max-h-[min(60dvh,28rem)] overflow-y-auto p-3">
                        {read.status === 'session' ? (
                            <p role="alert" className="p-3 fl-text-muted">
                                {__(
                                    'Your sign-in changed. Reload this page to load categories.',
                                    'free-library',
                                )}
                            </p>
                        ) : read.status === 'loading' || read.status === 'idle' ? (
                            <p role="status" className="p-3 fl-text-muted">
                                {__('Loading categories…', 'free-library')}
                            </p>
                        ) : (
                            <>
                                {read.status === 'error' && (
                                    <div role="alert" className="p-3 text-sm fl-text-muted">
                                        <p>
                                            {__(
                                                'Could not load category names. Available filter choices are shown below.',
                                                'free-library',
                                            )}
                                        </p>
                                        <button
                                            type="button"
                                            onClick={read.reload}
                                            className="mt-2 fl-text-link underline"
                                        >
                                            {__('Try again', 'free-library')}
                                        </button>
                                    </div>
                                )}
                                {read.status === 'ready' && visibleRows.length === 0 ? (
                                    <div className="py-4 text-sm fl-text-muted">
                                        {__(
                                            'No categories available for these filters.',
                                            'free-library',
                                        )}
                                    </div>
                                ) : (
                                    renderTree()
                                )}
                            </>
                        )}
                    </div>
                    {selectedArray.length > 0 && (
                        <div className="border-t fl-border-border px-4 py-3">
                            <button
                                type="button"
                                className="fl-text-link underline"
                                onClick={() => onChange('')}
                            >
                                {__('Clear categories', 'free-library')}
                            </button>
                        </div>
                    )}
                </ActionPopover>
            )}
        </>
    );
};
export default CategoryFilter;
