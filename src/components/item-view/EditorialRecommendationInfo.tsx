import { __, sprintf } from '@wordpress/i18n';
import type { RecommendationPresentation } from '../../types';

const offeredBy = (name: string) =>
    sprintf(
        /* translators: %s: the external resource provider's name. */
        __('Offered by %s', 'free-library'),
        name,
    );
const selectedBy = (name: string) =>
    sprintf(
        /* translators: %s: the library or organisation curating the selection. */
        __('Selected by %s', 'free-library'),
        name,
    );

/** Resource/provider/curator credits, never a testimonial from the record's operator. */
export default function EditorialRecommendationInfo({
    recommendation,
    compact = false,
}: {
    recommendation?: RecommendationPresentation;
    compact?: boolean;
}) {
    if (recommendation?.kind !== 'editorial') return null;
    if (compact) {
        return (
            <p
                className="mt-1 text-xs leading-5 fl-text-muted"
                data-recommendation-kind="editorial"
            >
                {recommendation.provider_name
                    ? offeredBy(recommendation.provider_name)
                    : recommendation.label || __('Editorial selection', 'free-library')}
            </p>
        );
    }
    return (
        <section
            className="mt-5 space-y-2 text-sm leading-6 fl-text-muted"
            aria-label={__('Editorial selection details', 'free-library')}
            data-recommendation-kind="editorial"
        >
            <span className="inline-flex rounded-full border fl-border-border fl-bg-selection px-3 py-1 text-xs font-semibold fl-text-link">
                {recommendation.label || __('Editorial selection', 'free-library')}
            </span>
            {recommendation.provider_name && (
                <p className="font-medium fl-text-text">
                    {offeredBy(recommendation.provider_name)}
                </p>
            )}
            {recommendation.curator_name && <p>{selectedBy(recommendation.curator_name)}</p>}
            {recommendation.editorial_note && (
                <div className="border-l-2 fl-border-border pl-4">
                    <h2 className="text-sm font-semibold fl-text-text">
                        {__('Why we selected this', 'free-library')}
                    </h2>
                    <p className="whitespace-pre-line">{recommendation.editorial_note}</p>
                </div>
            )}
        </section>
    );
}
