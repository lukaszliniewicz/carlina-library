import { useId } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { LoadingStatus } from '../ui/LoadingStatus';
import Icon from '../Icon';
import { useQuickFilterSettings } from '../../hooks/useQuickFilterSettings';
import { useDraftRows } from '../../hooks/useDraftRows';
import type { QuickFilter } from '../../utils/quickFilterRecords';

const emptyFilters: QuickFilter[] = [];

const QuickFiltersManager = () => {
    const settings = useQuickFilterSettings();
    const rows = useDraftRows(settings.draft?.filters ?? emptyFilters, (filters) =>
        settings.edit({ filters }),
    );
    const idPrefix = useId();
    const editable = settings.phase === 'ready';
    const busy = settings.phase === 'loading' || settings.phase === 'saving';
    const filters = settings.draft?.filters ?? [];
    const missingLabel = filters.some((filter) => !filter.label.trim());
    const updateFilter = (
        filter: QuickFilter,
        field: 'label' | 'icon' | 'type' | 'category',
        value: string,
    ) => {
        if (field === 'label' || field === 'icon') rows.update(filter, { [field]: value });
        else rows.update(filter, (current) => ({ params: { ...current.params, [field]: value } }));
    };

    return (
        <div className="fl-bg-surface border fl-border-border rounded p-6" aria-busy={busy}>
            <h3 className="font-bold text-lg mb-4">
                {__('Quick Filters Configuration', 'free-library')}
            </h3>
            {settings.phase === 'loading' && (
                <LoadingStatus label={__('Loading quick-filter settings…', 'free-library')} />
            )}
            {settings.message && (
                <p role={settings.phase === 'ready' ? 'status' : 'alert'} className="mb-4">
                    {settings.message}
                </p>
            )}
            <fieldset disabled={!editable}>
                <legend className="sr-only">{__('Quick-filter settings', 'free-library')}</legend>
                <div className="mb-4">
                    <label htmlFor={`${idPrefix}-enabled`} className="flex items-center">
                        <input
                            id={`${idPrefix}-enabled`}
                            type="checkbox"
                            checked={settings.draft?.enabled ?? true}
                            onChange={(event) => settings.edit({ enabled: event.target.checked })}
                            className="mr-2"
                        />
                        {__('Enable Quick Filters on Catalogue', 'free-library')}
                    </label>
                </div>
                <div className="space-y-4 mb-6">
                    {settings.draft?.filters.map((filter) => (
                        <div
                            key={rows.key(filter)}
                            className="flex gap-2 items-start p-3 fl-bg-sunken border fl-border-border rounded"
                        >
                            <div className="flex-grow grid grid-cols-1 md:grid-cols-3 gap-2">
                                <input
                                    aria-label={__('Quick filter label', 'free-library')}
                                    aria-invalid={!filter.label.trim()}
                                    type="text"
                                    value={filter.label}
                                    onChange={(event) =>
                                        updateFilter(filter, 'label', event.target.value)
                                    }
                                    placeholder={__('Label (e.g. Books)', 'free-library')}
                                    className="p-2 border rounded"
                                />
                                <input
                                    aria-label={__('Quick filter icon', 'free-library')}
                                    type="text"
                                    value={filter.icon}
                                    onChange={(event) =>
                                        updateFilter(filter, 'icon', event.target.value)
                                    }
                                    placeholder={__('Lucide icon (e.g. book)', 'free-library')}
                                    className="p-2 border rounded"
                                />
                                <div className="flex gap-1">
                                    <input
                                        aria-label={__('Quick filter type slug', 'free-library')}
                                        type="text"
                                        value={filter.params.type ?? ''}
                                        onChange={(event) =>
                                            updateFilter(filter, 'type', event.target.value)
                                        }
                                        placeholder={__('Type Slug (e.g. book)', 'free-library')}
                                        className="p-2 border rounded w-1/2"
                                    />
                                    <input
                                        aria-label={__(
                                            'Quick filter category slug',
                                            'free-library',
                                        )}
                                        type="text"
                                        value={filter.params.category ?? ''}
                                        onChange={(event) =>
                                            updateFilter(filter, 'category', event.target.value)
                                        }
                                        placeholder={__('Category Slug', 'free-library')}
                                        className="p-2 border rounded w-1/2"
                                    />
                                </div>
                            </div>
                            <button
                                type="button"
                                className="fl-text-danger hover:fl-bg-danger-surface p-2 rounded transition-colors self-start md:mt-1"
                                onClick={() => rows.remove(filter)}
                                title={__('Remove', 'free-library')}
                                aria-label={__('Remove quick filter', 'free-library')}
                            >
                                <Icon name="trash" />
                            </button>
                        </div>
                    ))}
                </div>
                <div className="flex flex-wrap gap-2">
                    <button
                        type="button"
                        className="button"
                        onClick={() => rows.append({ label: '', icon: 'filter', params: {} })}
                    >
                        {__('Add Row', 'free-library')}
                    </button>
                    <button
                        type="button"
                        className="button button-primary"
                        disabled={missingLabel}
                        onClick={() => void settings.save()}
                    >
                        {settings.phase === 'saving'
                            ? __('Saving...', 'free-library')
                            : __('Save Settings', 'free-library')}
                    </button>
                </div>
                {missingLabel && (
                    <p role="alert" className="fl-text-danger mt-2">
                        {__('Give every quick filter a label before saving.', 'free-library')}
                    </p>
                )}
            </fieldset>
            <button
                type="button"
                className="button mt-4"
                disabled={busy}
                onClick={() =>
                    settings.phase === 'session' ? window.location.reload() : void settings.reload()
                }
            >
                {settings.phase === 'session'
                    ? __('Reload page', 'free-library')
                    : __('Reload settings', 'free-library')}
            </button>
        </div>
    );
};

export default QuickFiltersManager;
