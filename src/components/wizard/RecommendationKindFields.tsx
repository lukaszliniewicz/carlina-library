import { __ } from '@wordpress/i18n';
import { useId } from '@wordpress/element';

interface RecommendationFieldValues {
    recommendation_kind?: 'community' | 'editorial';
    recommendation_provider_name?: string;
    recommendation_provider_url?: string;
    recommendation_editorial_note?: string;
}

export default function RecommendationKindFields({
    values,
    onChange,
}: {
    values: RecommendationFieldValues;
    onChange: (patch: RecommendationFieldValues) => void;
}) {
    const id = useId();
    const settings = window.freeLibrarySettings;
    const canCurate = Boolean(settings?.can_curate_recommendations);
    const enabled = Boolean(settings?.recommendation_settings?.enabled);
    const editorial = values.recommendation_kind === 'editorial';
    if (!canCurate && !editorial) return null;
    return (
        <fieldset className="mt-6 space-y-4 border-t fl-border-border pt-6" disabled={!canCurate}>
            <legend className="font-bold fl-text-text">
                {__('Recommendation attribution', 'free-library')}
            </legend>
            <label htmlFor={`${id}-kind`} className="block text-sm font-medium fl-text-text">
                {__('Recommendation kind', 'free-library')}
            </label>
            <select
                id={`${id}-kind`}
                value={values.recommendation_kind || 'community'}
                onChange={(event) =>
                    onChange(
                        event.target.value === 'editorial'
                            ? { recommendation_kind: 'editorial' }
                            : {
                                  recommendation_kind: 'community',
                                  recommendation_provider_name: '',
                                  recommendation_provider_url: '',
                                  recommendation_editorial_note: '',
                              },
                    )
                }
                className="w-full rounded border fl-border-control-border fl-bg-surface p-2"
            >
                <option value="community">{__('Community recommendation', 'free-library')}</option>
                {(enabled || editorial) && (
                    <option value="editorial">{__('Editorial selection', 'free-library')}</option>
                )}
            </select>
            {!enabled && (
                <p className="text-sm fl-text-muted">
                    {__(
                        'New editorial selections are disabled in Library settings. Existing selections retain their attribution.',
                        'free-library',
                    )}
                </p>
            )}
            {editorial && (
                <>
                    <p className="text-sm fl-text-muted">
                        {__(
                            'The resource and its provider will be featured without a personal recommendation box. Creator credits and record ownership are unchanged.',
                            'free-library',
                        )}
                    </p>
                    <label
                        htmlFor={`${id}-provider`}
                        className="block text-sm font-medium fl-text-text"
                    >
                        {__('Provider name', 'free-library')}
                    </label>
                    <input
                        id={`${id}-provider`}
                        value={values.recommendation_provider_name || ''}
                        maxLength={190}
                        onChange={(event) =>
                            onChange({ recommendation_provider_name: event.target.value })
                        }
                        className="w-full rounded border fl-border-control-border p-2"
                    />
                    <label htmlFor={`${id}-url`} className="block text-sm font-medium fl-text-text">
                        {__('Provider website (optional)', 'free-library')}
                    </label>
                    <input
                        id={`${id}-url`}
                        type="url"
                        value={values.recommendation_provider_url || ''}
                        maxLength={2048}
                        onChange={(event) =>
                            onChange({ recommendation_provider_url: event.target.value })
                        }
                        className="w-full rounded border fl-border-control-border p-2"
                    />
                    <label
                        htmlFor={`${id}-note`}
                        className="block text-sm font-medium fl-text-text"
                    >
                        {__('Editorial note (optional)', 'free-library')}
                    </label>
                    <textarea
                        id={`${id}-note`}
                        value={values.recommendation_editorial_note || ''}
                        maxLength={2000}
                        rows={3}
                        onChange={(event) =>
                            onChange({ recommendation_editorial_note: event.target.value })
                        }
                        className="w-full rounded border fl-border-control-border p-3"
                    />
                </>
            )}
        </fieldset>
    );
}
