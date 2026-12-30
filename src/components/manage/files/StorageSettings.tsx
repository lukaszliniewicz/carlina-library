/** The places for new files, as the first thing in the settings about files. */
import { useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Link } from 'react-router-dom';
import { useSettings } from '../../../contexts/SettingsContext';
import { SettingsCard } from '../settingsFields';
import { PlacesForFiles } from './PlacesForFiles';
import { createStorageClient } from './storageClient';

export default function StorageSettings({
    onConnectDrive,
    onChanged,
}: {
    onConnectDrive: () => void;
    onChanged: () => void;
}) {
    const { rest_url: restUrl, rest_nonce: restNonce, can_manage_sources: sources } = useSettings();
    const client = useMemo(
        () => createStorageClient({ rest_url: restUrl, rest_nonce: restNonce }),
        [restUrl, restNonce],
    );
    const link = 'font-bold fl-text-link';
    return (
        <SettingsCard
            title={__('Where new files are stored', 'free-library')}
            description={__(
                'What somebody uploads goes to one of these places. A choice counts at once, and files that are already stored stay where they are.',
                'free-library',
            )}
        >
            <PlacesForFiles
                client={client}
                filesIn={(place) => `?tab=files&place=${place}`}
                onConnectDrive={onConnectDrive}
                onChanged={onChanged}
            >
                {() => (
                    <p className="m-0 mt-2 flex flex-wrap gap-x-6 gap-y-1">
                        <Link to="?tab=files&storage=1" className={link}>
                            {__('Move files that are already stored', 'free-library')}
                        </Link>
                        {sources && (
                            <Link to="?tab=sources" className={link}>
                                {__('Take in books from a folder or a Nextcloud', 'free-library')}
                            </Link>
                        )}
                    </p>
                )}
            </PlacesForFiles>
        </SettingsCard>
    );
}
