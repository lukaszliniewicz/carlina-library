import { useState, useEffect } from '@wordpress/element';
import Icon from './Icon';
import { getCachedApiResponse } from '../services/apiCache';
import { readQuickFilterState, type QuickFilter } from '../utils/quickFilterRecords';
import { draftRowKey } from '../utils/draftRowIdentity';
import type { CatalogueFilterState } from '../utils/catalogueMetadata';

interface QuickFiltersProps {
    onApplyParams: (params: Record<string, string> | null) => void;
    /**
     * The catalogue's current filter values; the pressed pill is derived from
     * them. Without them (an isolated preview) the control keeps its own state.
     */
    filters?: CatalogueFilterState;
}

const STRING_FIELDS = [
    'keyword',
    'searchIn',
    'sortBy',
    'sortOrder',
    'category',
    'type',
    'language',
    'contentLanguage',
] as const;

/** The catalogue field a preset key writes, or null for a key with no effect. */
const presetField = (key: string): keyof CatalogueFilterState | null =>
    (STRING_FIELDS as readonly string[]).includes(key) ||
    key === 'viewMode' ||
    key === 'includeRecommendations'
        ? (key as keyof CatalogueFilterState)
        : null;

const filterMatches = (
    filters: CatalogueFilterState,
    field: keyof CatalogueFilterState,
    value: string,
): boolean => {
    if (field === 'viewMode')
        return filters.viewMode === (value === 'compact' ? 'compact' : 'default');
    if (field === 'includeRecommendations')
        return (
            filters.includeRecommendations === (value !== '' && value !== '0' && value !== 'false')
        );
    return String(filters[field]) === value;
};

/**
 * How many of the preset's fields the catalogue already holds; 0 when one
 * differs. A preset with no effective fields is never pressed.
 */
const presetSpecificity = (filters: CatalogueFilterState, preset: QuickFilter): number => {
    let matched = 0;
    for (const [key, value] of Object.entries(preset.params)) {
        const field = presetField(key);
        if (field === null) continue;
        if (!filterMatches(filters, field, value)) return 0;
        matched++;
    }
    return matched;
};

const QuickFilters = ({ onApplyParams, filters }: QuickFiltersProps) => {
    const [presets, setPresets] = useState<QuickFilter[]>([]);
    const [chosenPreset, setChosenPreset] = useState<QuickFilter | null>(null);

    useEffect(() => {
        let active = true;
        getCachedApiResponse<unknown>('quick-filters')
            .then((raw) => {
                if (!active) return;
                const state = readQuickFilterState(raw);
                setPresets(state?.enabled ? state.filters : []);
                setChosenPreset(null);
            })
            .catch(() => {
                if (active) setPresets([]);
            });
        return () => {
            active = false;
        };
    }, []);

    if (presets.length === 0) return null;

    // One pill at most: the most specific preset the current filters hold.
    const activePreset = filters
        ? (presets.reduce<{ preset: QuickFilter; specificity: number } | null>((best, preset) => {
              const specificity = presetSpecificity(filters, preset);
              return specificity > (best?.specificity ?? 0) ? { preset, specificity } : best;
          }, null)?.preset ?? null)
        : chosenPreset;

    return (
        <div className="flex flex-wrap gap-2 mb-4">
            {presets.map((preset) => {
                const isActive = preset === activePreset;
                return (
                    <button
                        type="button"
                        key={draftRowKey(preset)}
                        aria-pressed={isActive}
                        onClick={() => {
                            if (!filters) setChosenPreset(isActive ? null : preset);
                            onApplyParams(isActive ? null : preset.params);
                        }}
                        className={`inline-flex items-center px-3 py-1.5 rounded-full text-sm border transition-colors ${
                            isActive
                                ? 'fl-bg-action fl-text-on-action fl-border-action'
                                : 'fl-bg-surface fl-text-muted fl-border-control-border hover:fl-bg-sunken'
                        }`}
                    >
                        {preset.icon && <Icon name={preset.icon} className="me-2 text-xs" />}
                        {preset.label}
                    </button>
                );
            })}
        </div>
    );
};
export default QuickFilters;
