import { __ } from '@wordpress/i18n';
import { ShareLinks } from '../sharing/ShareLinks';
import type { WorkspaceProfileSettings } from './workspaceRecords';

interface SettingsTabProps {
    userId: number;
    profileSettings: WorkspaceProfileSettings;
    isSavingProfileVisibility: boolean;
    onSaveVisibility: (value: 'public' | 'private') => void;
}

export default function SettingsTab({
    userId,
    profileSettings,
    isSavingProfileVisibility,
    onSaveVisibility,
}: SettingsTabProps) {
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
                                        'Whoever can open this library sees your saved books and what you added.',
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

                {profileSettings.profile_visibility === 'private' && userId > 0 && (
                    <ShareLinks type="list" id={userId} />
                )}
            </div>
        </div>
    );
}
