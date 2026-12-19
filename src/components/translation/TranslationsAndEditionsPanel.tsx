import { __ } from '@wordpress/i18n';
import useShareToken from '../../hooks/useShareToken';
import { getItemLanguageLabel } from '../item-view/languagePresentation';
import EditionRecordList from './EditionRecordList';
import { SkeletonBlock, SkeletonRegion } from '../ui/Skeleton';
import { useRelatedEditionsRead } from './useRelatedEditionsRead';

/** Directed sources and undirected discovery retain the descriptor's distinct meanings. */
const TranslationsAndEditionsPanel = ({ itemId }: { itemId: number | string }) => {
    const shareToken = useShareToken();
    const { status, model, current, retry } = useRelatedEditionsRead(itemId, shareToken);
    if (status === 'loading')
        return (
            <SkeletonRegion label={__('Loading translations', 'free-library')} className="mb-10">
                <SkeletonBlock className="h-16 w-full rounded" />
            </SkeletonRegion>
        );
    if (status === 'error' || status === 'session')
        return (
            <div role="status" className="mb-6 text-sm fl-text-muted">
                <p>
                    {status === 'session'
                        ? __('Refresh the page to load related editions.', 'free-library')
                        : __('Could not load related editions.', 'free-library')}
                </p>
                {status === 'error' && (
                    <button type="button" onClick={retry} className="mt-2 fl-text-link underline">
                        {__('Retry', 'free-library')}
                    </button>
                )}
            </div>
        );
    if (!model || model.sources.length + model.group.length === 0) return null;
    const actualLanguages = model.languages.map(getItemLanguageLabel).filter(Boolean);

    return (
        <section
            aria-label={__('Translations and editions', 'free-library')}
            className="mb-10"
            data-testid="translations-and-editions"
        >
            <h2 className="mb-3 flex items-center gap-2 text-lg font-bold fl-text-text">
                {__('Translations and editions', 'free-library')}
            </h2>
            <p className="mb-4 text-xs fl-text-muted">
                {__('Explore related translations and editions.', 'free-library')}
                {actualLanguages.length > 0 &&
                    ` ${__('Language:', 'free-library')} ${actualLanguages.join(', ')}.`}
            </p>
            {model.sources.length > 0 && (
                <div className="mb-4">
                    <h3 className="mb-2 text-sm font-bold uppercase fl-text-muted">
                        {__('Sources and originals', 'free-library')}
                    </h3>
                    <EditionRecordList records={model.sources} current={current} />
                </div>
            )}
            {model.group.length > 0 && (
                <div>
                    <h3 className="mb-2 text-sm font-bold uppercase fl-text-muted">
                        {__('Related editions', 'free-library')}
                    </h3>
                    <EditionRecordList records={model.group} current={current} />
                </div>
            )}
        </section>
    );
};

export default TranslationsAndEditionsPanel;
