import { __ } from '@wordpress/i18n';
import { useId } from '@wordpress/element';
import AuthorFilter from './AuthorFilter';
import CategoryFilter from './CategoryFilter';
import TypeFilter from './TypeFilter';
import Icon from '../Icon';
import { CatalogueFacets, facetChoices } from '../../services/catalogueFacets';
import type {
    CatalogueFilterState,
    CatalogueTypeChoice,
    DraftsChoice,
} from '../../utils/catalogueMetadata';
import { getItemLanguageLabel } from '../item-view/languagePresentation';
import { useSettings } from '../../contexts/SettingsContext';
import { recommendationsAreUsed } from '../../utils/recommendationsUse';
type FilterKey =
    | 'type'
    | 'category'
    | 'language'
    | 'authors'
    | 'contentLanguage'
    | 'includeRecommendations'
    | 'drafts';

interface FilterPanelProps {
    showHeading: boolean;
    types: readonly CatalogueTypeChoice[];
    facets: CatalogueFacets | null;
    /** What the catalogue is asked now. */
    question: string;
    availability: 'ready' | 'loading' | 'unavailable' | 'session';
    onRetry: () => void;
    onClear: () => void;
    languageLabels?: Record<string, string>;
    contentLanguages?: readonly { code: string; label: string }[];
    filters: Pick<CatalogueFilterState, FilterKey>;
    onChange: <Key extends FilterKey>(key: Key, value: CatalogueFilterState[Key]) => void;
    metadataStatus: 'ready' | 'error' | 'session';
    onRetryMetadata: () => void;
    isRecommendationView: boolean;
    /** Whether this person looks after the catalogue and so may see what is not published yet. */
    mayListDrafts?: boolean;
}

const FilterPanel = ({
    showHeading,
    types,
    languageLabels = {},
    contentLanguages = [],
    filters,
    onChange,
    isRecommendationView,
    mayListDrafts = false,
    facets,
    question,
    availability,
    onRetry,
    onClear,
    metadataStatus,
    onRetryMetadata,
}: FilterPanelProps) => {
    const fieldIdPrefix = useId();
    const languageId = `${fieldIdPrefix}-language`;
    const usesRecommendations = recommendationsAreUsed(useSettings());
    const offersRecommendations = usesRecommendations && !isRecommendationView;
    const recommendationsId = `${fieldIdPrefix}-recommendations`;
    const draftsId = `${fieldIdPrefix}-drafts`;
    const languageLabel = (code: string) =>
        Object.prototype.hasOwnProperty.call(languageLabels, code)
            ? languageLabels[code]
            : getItemLanguageLabel(code);

    const visibleTypes = facetChoices(facets?.type, filters.type).map((slug) => {
        const type = types.find((candidate) => candidate.slug === slug);
        return { ...type, slug, name: type?.name || slug };
    });
    const visibleLanguages = facetChoices(facets?.language, filters.language);

    return (
        <div
            id="free-library-catalogue-filters"
            className="rounded-lg border fl-border-border fl-bg-surface p-4 shadow-sm"
        >
            {showHeading && (
                <h2 className="mb-4 text-base font-semibold fl-text-text">
                    {__('Filters', 'free-library')}
                </h2>
            )}
            <div
                role="status"
                className={
                    availability === 'ready' || availability === 'loading'
                        ? 'sr-only'
                        : 'mb-4 text-sm fl-text-muted'
                }
            >
                {availability === 'loading' && __('Checking available filters…', 'free-library')}
                {availability === 'session' &&
                    __(
                        'Your sign-in changed. Reload this page to load available filters.',
                        'free-library',
                    )}
                {availability === 'unavailable' && (
                    <>
                        {__(
                            'Filter availability could not be loaded. Your selections can still be removed.',
                            'free-library',
                        )}{' '}
                        <button type="button" className="fl-text-link underline" onClick={onRetry}>
                            {__('Retry', 'free-library')}
                        </button>
                    </>
                )}
                {availability === 'ready' &&
                    __('Available for your current search and filters.', 'free-library')}
            </div>
            {metadataStatus !== 'ready' && (
                <p role="alert" className="mb-4 text-sm fl-text-muted">
                    {metadataStatus === 'session'
                        ? __(
                              'Your sign-in changed. Reload this page to load filter names.',
                              'free-library',
                          )
                        : __(
                              'Some filter names could not be loaded. Available choices and selections remain usable.',
                              'free-library',
                          )}{' '}
                    {metadataStatus === 'error' && (
                        <button
                            type="button"
                            className="fl-text-link underline"
                            onClick={onRetryMetadata}
                        >
                            {__('Retry', 'free-library')}
                        </button>
                    )}
                </p>
            )}
            <div className="space-y-4">
                {/* Resource types */}
                <TypeFilter
                    types={visibleTypes}
                    selectedSlug={filters.type}
                    onChange={(slug) => onChange('type', slug)}
                />

                <div className="border-t fl-border-border"></div>

                {/* Category, language and recommendations */}
                <div className="space-y-4">
                    {/* Category */}
                    <div>
                        <div className="block text-xs font-bold fl-text-muted uppercase tracking-wide mb-2">
                            {__('Subject / Category', 'free-library')}
                        </div>
                        <CategoryFilter
                            selectedSlugs={filters.category}
                            available={facets?.content_category || []}
                            onChange={(slugs) => onChange('category', slugs)}
                        />
                    </div>

                    <AuthorFilter
                        authors={facets?.author ?? null}
                        question={question}
                        chosen={filters.authors}
                        onChange={(authors) => onChange('authors', authors)}
                    />

                    {/* Language */}
                    {(visibleLanguages.length > 0 || filters.language) && (
                        <div>
                            <label
                                htmlFor={languageId}
                                className="block text-xs font-bold fl-text-muted uppercase tracking-wide mb-2"
                            >
                                {__('Resource language', 'free-library')}
                            </label>
                            <select
                                id={languageId}
                                value={filters.language}
                                onChange={(e) => onChange('language', e.target.value)}
                                className="block w-full rounded-md fl-border-control-border shadow-sm focus:fl-border-focus focus:fl-ring-focus sm:text-sm p-2.5 border fl-bg-surface"
                            >
                                <option value="">{__('Any Language', 'free-library')}</option>
                                {visibleLanguages.map((l) => (
                                    <option key={l} value={l}>
                                        {languageLabel(l)}
                                    </option>
                                ))}
                            </select>
                        </div>
                    )}

                    {mayListDrafts && (
                        <div>
                            <label
                                htmlFor={draftsId}
                                className="block text-xs font-bold fl-text-muted uppercase tracking-wide mb-2"
                            >
                                {__('Drafts', 'free-library')}
                            </label>
                            <select
                                id={draftsId}
                                value={filters.drafts}
                                onChange={(event) =>
                                    onChange('drafts', event.target.value as DraftsChoice)
                                }
                                className="block w-full rounded-md fl-border-control-border shadow-sm focus:fl-border-focus focus:fl-ring-focus sm:text-sm p-2.5 border fl-bg-surface"
                            >
                                <option value="">{__('Leave them out', 'free-library')}</option>
                                <option value="with">{__('Show them too', 'free-library')}</option>
                                <option value="only">{__('Only drafts', 'free-library')}</option>
                            </select>
                        </div>
                    )}

                    {/* Toggles */}
                    {offersRecommendations && (
                        <div className="flex items-end">
                            <label
                                htmlFor={recommendationsId}
                                className="flex items-center p-3 border fl-border-border rounded-md w-full cursor-pointer hover:fl-bg-sunken transition-colors"
                            >
                                <input
                                    id={recommendationsId}
                                    type="checkbox"
                                    className="me-3 h-4 w-4 fl-text-link fl-border-control-border rounded focus:fl-ring-focus"
                                    checked={filters.includeRecommendations}
                                    onChange={(e) =>
                                        onChange('includeRecommendations', e.target.checked)
                                    }
                                />
                                <span className="text-sm font-medium fl-text-text">
                                    {__('Recommendations', 'free-library')}
                                </span>
                            </label>
                        </div>
                    )}
                </div>
            </div>

            {(filters.type ||
                filters.category ||
                filters.language ||
                filters.authors ||
                filters.drafts ||
                (offersRecommendations && filters.includeRecommendations)) && (
                <div className="mt-6 pt-4 border-t fl-border-border flex justify-end">
                    <button
                        type="button"
                        onClick={onClear}
                        className="text-sm fl-text-danger hover:fl-text-danger font-medium flex items-center"
                    >
                        <Icon name="trash" className="me-1" /> {__('Clear Filters', 'free-library')}
                    </button>
                </div>
            )}
            {contentLanguages.length > 0 && (
                <details className="mt-5 border-t fl-border-border pt-4">
                    <summary className="cursor-pointer text-xs font-semibold fl-text-muted">
                        {__('Catalogue display', 'free-library')}
                    </summary>
                    <p className="mt-3 mb-3 text-xs fl-text-muted">
                        {__(
                            'Choose translated listing text where available. Resource languages stay the same.',
                            'free-library',
                        )}
                    </p>
                    <label
                        className="block text-xs font-semibold uppercase fl-text-muted"
                        htmlFor={`${fieldIdPrefix}-content-language`}
                    >
                        {__('Catalogue language', 'free-library')}
                    </label>
                    <select
                        id={`${fieldIdPrefix}-content-language`}
                        value={filters.contentLanguage}
                        onChange={(event) => onChange('contentLanguage', event.target.value)}
                        className="mt-2 block w-full rounded-md border fl-border-border fl-bg-surface py-2 ps-2 pe-8 text-sm font-normal normal-case fl-text-text"
                    >
                        {contentLanguages.map(({ code, label }) => (
                            <option key={code} value={code}>
                                {label}
                            </option>
                        ))}
                    </select>
                </details>
            )}
        </div>
    );
};

export default FilterPanel;
