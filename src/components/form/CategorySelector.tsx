import { useId, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { expandedCategoryRows, type CategoryRegistry } from '../../utils/categoryRegistry';
import Icon from '../Icon';

interface CategorySelectorProps {
    categories: CategoryRegistry;
    selectedCategories: number[];
    onChange: (selected: number[]) => void;
}

/** Passive editor view: initial reads and availability belong to the editor owner. */
const CategorySelector = ({ categories, selectedCategories, onChange }: CategorySelectorProps) => {
    const idPrefix = useId();
    const [expanded, setExpanded] = useState<ReadonlySet<number>>(() => new Set());
    const rows = expandedCategoryRows(categories.rows, expanded);
    return (
        <div className="free-library-category-selector border fl-border-control-border rounded-md p-2 max-h-80 overflow-y-auto fl-bg-surface shadow-inner">
            {rows.length ? (
                <ul className="list-none m-0 p-0">
                    {rows.map(({ category, depth }) => {
                        const open = expanded.has(category.id);
                        const children = category.children.length > 0;
                        return (
                            <li
                                key={category.id}
                                className="mb-1"
                                style={{ marginInlineStart: `${depth * 20}px` }}
                            >
                                <div className="flex items-center hover:fl-bg-sunken rounded p-1">
                                    <button
                                        type="button"
                                        aria-label={
                                            open
                                                ? sprintf(
                                                      /* translators: %s: category name. */
                                                      __('Collapse %s', 'free-library'),
                                                      category.name,
                                                  )
                                                : sprintf(
                                                      /* translators: %s: category name. */
                                                      __('Expand %s', 'free-library'),
                                                      category.name,
                                                  )
                                        }
                                        aria-expanded={children ? open : undefined}
                                        tabIndex={children ? 0 : -1}
                                        aria-hidden={!children}
                                        onClick={() =>
                                            setExpanded((previous) => {
                                                const next = new Set(previous);
                                                if (next.has(category.id)) next.delete(category.id);
                                                else next.add(category.id);
                                                return next;
                                            })
                                        }
                                        className={`p-1 mr-1 fl-text-muted hover:fl-text-text transition-colors focus-visible:ring-2 focus-visible:fl-ring-focus ${children ? '' : 'invisible'}`}
                                    >
                                        <Icon
                                            name={open ? 'arrow-down-alt2' : 'arrow-right-alt2'}
                                            className="text-sm"
                                        />
                                    </button>
                                    <label
                                        htmlFor={`${idPrefix}-category-${category.id}`}
                                        className="flex min-w-0 items-center cursor-pointer flex-grow select-none"
                                    >
                                        <input
                                            id={`${idPrefix}-category-${category.id}`}
                                            type="checkbox"
                                            checked={selectedCategories.includes(category.id)}
                                            onChange={(event) =>
                                                onChange(
                                                    event.target.checked
                                                        ? [
                                                              ...new Set([
                                                                  ...selectedCategories,
                                                                  category.id,
                                                              ]),
                                                          ]
                                                        : selectedCategories.filter(
                                                              (id) => id !== category.id,
                                                          ),
                                                )
                                            }
                                            className="mr-2 h-4 w-4 shrink-0 fl-text-link fl-border-control-border rounded focus:fl-ring-focus"
                                        />
                                        <span className="min-w-0 break-words text-sm fl-text-text">
                                            {category.name}
                                        </span>
                                    </label>
                                </div>
                            </li>
                        );
                    })}
                </ul>
            ) : (
                <p className="text-sm fl-text-muted p-2">
                    {__('No categories found.', 'free-library')}
                </p>
            )}
        </div>
    );
};
export default CategorySelector;
