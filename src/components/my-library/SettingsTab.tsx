import { __ } from '@wordpress/i18n';
import { withShareTokenFragment } from '../../hooks/useShareToken';
import { useNotifications } from '../../contexts/NotificationsContext';
import { primaryButtonClass } from '../ui/buttonStyles';
import type { WorkspaceProfileSettings } from './workspaceRecords';

interface SettingsTabProps {
    profileSettings: WorkspaceProfileSettings;
    isSavingProfileVisibility: boolean;
    onSaveVisibility: (value: 'public' | 'private') => void;
}

export default function SettingsTab({
    profileSettings,
    isSavingProfileVisibility,
    onSaveVisibility,
}: SettingsTabProps) {
    const { notify } = useNotifications();
    return (
        <div className="max-w-2xl fl-bg-surface p-6 rounded-lg border fl-border-border shadow-sm space-y-6">
            <h3 className="text-lg font-bold fl-text-text border-b pb-2">
                {__('Library Profile Settings', 'free-library')}
            </h3>

            <div className="space-y-4">
                <div>
                    <span className="block text-sm font-bold fl-text-text mb-2">
                        {__('Profile Visibility', 'free-library')}
                    </span>
                    <div className="flex gap-4">
                        <label
                            htmlFor="library-profile-public"
                            aria-label={__('Public profile visibility', 'free-library')}
                            className="flex items-center cursor-pointer"
                        >
                            <input
                                id="library-profile-public"
                                type="radio"
                                name="profile_visibility"
                                disabled={isSavingProfileVisibility}
                                checked={profileSettings.profile_visibility === 'public'}
                                onChange={() => onSaveVisibility('public')}
                                className="mr-2"
                            />
                            <div>
                                <span className="font-medium">{__('Public', 'free-library')}</span>
                                <p className="text-xs fl-text-muted">
                                    {__(
                                        'Anyone can view your library bookmarks and contributions.',
                                        'free-library',
                                    )}
                                </p>
                            </div>
                        </label>
                    </div>
                    <div className="mt-4">
                        <label
                            htmlFor="library-profile-private"
                            aria-label={__('Private profile visibility', 'free-library')}
                            className="flex items-center cursor-pointer"
                        >
                            <input
                                id="library-profile-private"
                                type="radio"
                                name="profile_visibility"
                                disabled={isSavingProfileVisibility}
                                checked={profileSettings.profile_visibility === 'private'}
                                onChange={() => onSaveVisibility('private')}
                                className="mr-2"
                            />
                            <div>
                                <span className="font-medium">{__('Private', 'free-library')}</span>
                                <p className="text-xs fl-text-muted">
                                    {__(
                                        'Only you can view your library dashboard.',
                                        'free-library',
                                    )}
                                </p>
                            </div>
                        </label>
                    </div>
                </div>

                {profileSettings.profile_visibility === 'private' &&
                    profileSettings.profile_sharing_token && (
                        <div className="p-4 fl-bg-selection rounded border fl-border-border space-y-2">
                            <span className="block text-xs font-bold fl-text-link uppercase">
                                {__('Private Access Link', 'free-library')}
                            </span>
                            <div className="flex gap-2">
                                <input
                                    aria-label={__('Private Access Link', 'free-library')}
                                    type="text"
                                    readOnly
                                    value={withShareTokenFragment(
                                        `${window.location.origin}${window.location.pathname}`,
                                        profileSettings.profile_sharing_token,
                                    )}
                                    className="flex-grow p-2 text-xs font-mono fl-bg-surface border rounded"
                                />
                                <button
                                    onClick={async () => {
                                        try {
                                            await navigator.clipboard.writeText(
                                                withShareTokenFragment(
                                                    `${window.location.origin}${window.location.pathname}`,
                                                    profileSettings.profile_sharing_token,
                                                ),
                                            );
                                            notify(__('Copied!', 'free-library'), 'success');
                                        } catch {
                                            notify(
                                                __(
                                                    'Could not copy to the clipboard.',
                                                    'free-library',
                                                ),
                                                'error',
                                            );
                                        }
                                    }}
                                    className={primaryButtonClass}
                                >
                                    {__('Copy', 'free-library')}
                                </button>
                            </div>
                            <p className="text-[10px] fl-text-link italic">
                                {__(
                                    'Use this link to share your private profile with trusted colleagues.',
                                    'free-library',
                                )}
                            </p>
                        </div>
                    )}
            </div>
        </div>
    );
}
