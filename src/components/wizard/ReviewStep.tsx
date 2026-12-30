import { __ } from '@wordpress/i18n';
import Icon from '../Icon';
import { useEffect, useId } from '@wordpress/element';
import type { Dispatch, SetStateAction } from 'react';
import { useSettings } from '../../contexts/SettingsContext';

interface ReviewStepDraft {
    visibility: string;
    access_level: string;
    is_unlisted: boolean;
    post_to_activity: boolean;
}
interface ReviewStepProps<T extends ReviewStepDraft> {
    formData: T;
    setFormData: Dispatch<SetStateAction<T>>;
    isForcedPrivate?: boolean;
    /** The question who sees it, where people have books of their own. It takes the place of the settings below. */
    audience?: React.ReactNode;
}

function ReviewStep<T extends ReviewStepDraft>({
    formData,
    setFormData,
    isForcedPrivate = false,
    audience = null,
}: ReviewStepProps<T>) {
    const prefix = useId();
    const settings = useSettings();
    // The writer publishes activity only through the optional host; without it
    // the option would promise a feed that does not exist.
    const activityAvailable = settings?.features?.activity !== false;
    const activityId = `${prefix}-post-to-activity`;
    const privateId = `${prefix}-private-item`;
    const unlistedId = `${prefix}-unlisted-item`;
    const accessId = `${prefix}-access-level`;
    const activityBlocked =
        isForcedPrivate || formData.is_unlisted || formData.visibility === 'private';
    useEffect(() => {
        if (activityAvailable) return;
        setFormData((current) =>
            current.post_to_activity ? { ...current, post_to_activity: false } : current,
        );
    }, [activityAvailable, setFormData]);
    const handleUnlistedChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        const isChecked = e.target.checked;
        setFormData((current) =>
            isForcedPrivate
                ? current
                : {
                      ...current,
                      is_unlisted: isChecked,
                      post_to_activity: isChecked ? false : current.post_to_activity,
                  },
        );
    };

    const lookThrough = (
        <div className="fl-bg-selection p-4 rounded border fl-border-border text-sm fl-text-link flex items-start">
            <Icon name="info" className="mr-2 mt-0.5" />
            {__('Look through the steps before this one, then save.', 'free-library')}
        </div>
    );
    if (audience)
        return (
            <div className="space-y-6">
                <h3 className="text-xl font-bold">{__('Review & Settings', 'free-library')}</h3>
                <div className="fl-bg-surface p-6 rounded border fl-border-border shadow-sm">
                    {audience}
                </div>
                {lookThrough}
            </div>
        );

    return (
        <div className="space-y-6">
            <h3 className="text-xl font-bold">{__('Review & Settings', 'free-library')}</h3>

            <div className="fl-bg-surface p-6 rounded border fl-border-border shadow-sm space-y-4">
                {/* Activity Stream Option */}
                {activityAvailable && (
                    <label
                        htmlFor={activityId}
                        aria-label={__('Publish to Activity Stream', 'free-library')}
                        className={`flex items-center p-3 rounded border border-transparent transition-colors ${activityBlocked ? 'opacity-50 cursor-not-allowed fl-bg-sunken' : 'cursor-pointer hover:fl-bg-sunken hover:border-gray-200'}`}
                    >
                        <input
                            id={activityId}
                            type="checkbox"
                            checked={formData.post_to_activity && !activityBlocked}
                            disabled={activityBlocked}
                            onChange={({ target: { checked } }) =>
                                setFormData((current) =>
                                    isForcedPrivate ||
                                    current.is_unlisted ||
                                    current.visibility === 'private'
                                        ? current
                                        : { ...current, post_to_activity: checked },
                                )
                            }
                            className="mr-3 h-5 w-5 fl-text-link rounded focus:fl-ring-focus disabled:text-gray-400"
                        />
                        <div>
                            <span className="block font-bold fl-text-text">
                                {__('Publish to Activity Stream', 'free-library')}
                            </span>
                            <span className="text-sm fl-text-muted">
                                {activityBlocked
                                    ? __(
                                          'Disabled because item is Unlisted or Private.',
                                          'free-library',
                                      )
                                    : __(
                                          'Post an update to the site-wide activity feed when this item is published.',
                                          'free-library',
                                      )}
                            </span>
                        </div>
                    </label>
                )}

                {activityAvailable && <div className="border-t fl-border-border my-2"></div>}

                <label
                    htmlFor={privateId}
                    aria-label={__('Private Item', 'free-library')}
                    className={`flex items-center p-3 rounded border border-transparent transition-colors ${isForcedPrivate ? 'opacity-60 cursor-not-allowed fl-bg-selection' : 'cursor-pointer hover:fl-bg-sunken hover:border-gray-200'}`}
                >
                    <input
                        id={privateId}
                        type="checkbox"
                        checked={formData.visibility === 'private'}
                        onChange={({ target: { checked } }) =>
                            setFormData((current) =>
                                isForcedPrivate
                                    ? current
                                    : {
                                          ...current,
                                          visibility: checked ? 'private' : 'public',
                                      },
                            )
                        }
                        disabled={isForcedPrivate}
                        className="mr-3 h-5 w-5 fl-text-link rounded focus:fl-ring-focus disabled:text-blue-400"
                    />
                    <div>
                        <span className="block font-bold fl-text-text">
                            {__('Private Item', 'free-library')}
                        </span>
                        <span className="text-sm fl-text-muted">
                            {isForcedPrivate
                                ? __(
                                      'Locked to Private because this is a Group Library resource.',
                                      'free-library',
                                  )
                                : __(
                                      'Visible only to you and users you share it with.',
                                      'free-library',
                                  )}
                        </span>
                    </div>
                </label>

                <div className="border-t fl-border-border my-2"></div>

                <label
                    htmlFor={unlistedId}
                    aria-label={__('Unlisted Item', 'free-library')}
                    className={`flex items-center p-3 rounded border border-transparent transition-colors ${isForcedPrivate ? 'opacity-60 cursor-not-allowed fl-bg-selection' : 'cursor-pointer hover:fl-bg-sunken hover:border-gray-200'}`}
                >
                    <input
                        id={unlistedId}
                        type="checkbox"
                        checked={formData.is_unlisted}
                        onChange={handleUnlistedChange}
                        disabled={isForcedPrivate}
                        className="mr-3 h-5 w-5 fl-text-link rounded focus:fl-ring-focus disabled:text-blue-400"
                    />
                    <div>
                        <span className="block font-bold fl-text-text">
                            {__('Unlisted', 'free-library')}
                        </span>
                        <span className="text-sm fl-text-muted">
                            {isForcedPrivate
                                ? __(
                                      'Locked to Unlisted because this is a Group Library resource.',
                                      'free-library',
                                  )
                                : __(
                                      'Leave this item out of the lists in the catalogue. It then opens only with its address.',
                                      'free-library',
                                  )}
                        </span>
                    </div>
                </label>

                <div className="p-3">
                    <label htmlFor={accessId} className="block font-bold mb-1 fl-text-text">
                        {__('Access Level', 'free-library')}
                    </label>
                    <select
                        id={accessId}
                        value={formData.access_level}
                        onChange={({ target: { value } }) =>
                            setFormData((current) => ({ ...current, access_level: value }))
                        }
                        className="w-full p-2 border fl-border-control-border rounded max-w-xs focus:fl-border-focus focus:fl-ring-focus"
                    >
                        <option value="default">
                            {__('As set for the whole library', 'free-library')}
                        </option>
                        {/* Set by other ways in. Without it the choice would show something else. */}
                        {formData.access_level === 'public' && (
                            <option value="public">{__('Public', 'free-library')}</option>
                        )}
                        <option value="members_only">{__('Members Only', 'free-library')}</option>
                        <option value="public_view_private_access">
                            {__('Public View (Private Access)', 'free-library')}
                        </option>
                    </select>
                </div>
            </div>

            {lookThrough}
        </div>
    );
}

export default ReviewStep;
