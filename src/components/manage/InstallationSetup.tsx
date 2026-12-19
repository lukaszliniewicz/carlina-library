import { captureManagementOwner, validateManagementBootstrap } from '../../utils/managementSession';
import { useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { LoadingStatus } from '../ui/LoadingStatus';
import { useSettings } from '../../contexts/SettingsContext';
import { SetupAssistant, SetupBootstrapError } from '../../setup/SetupAssistant';
import { createSetupApiClient } from '../../setup/types';

export default function InstallationSetup() {
    const settings = useSettings();
    const {
        rest_url: restUrl,
        rest_nonce: restNonce,
        user_id: userId,
        is_logged_in: isLoggedIn,
        can_manage_settings: canManageSettings,
    } = settings;
    const [stylesReady, setStylesReady] = useState(false);
    const [styleError, setStyleError] = useState(false);
    const client = useMemo(() => {
        const bootstrap = validateManagementBootstrap({
            rest_url: restUrl,
            rest_nonce: restNonce,
        });
        return bootstrap
            ? createSetupApiClient(
                  bootstrap,
                  undefined,
                  captureManagementOwner(bootstrap, {
                      rest_url: restUrl,
                      rest_nonce: restNonce,
                      user_id: userId,
                      is_logged_in: isLoggedIn,
                      can_manage_settings: canManageSettings === true,
                  }),
              )
            : null;
    }, [restUrl, restNonce, userId, isLoggedIn, canManageSettings]);
    if (!settings.can_manage_settings) return null;
    return (
        <>
            {settings.setup_css_url && (
                <link
                    rel="stylesheet"
                    href={settings.setup_css_url}
                    onLoad={() => setStylesReady(true)}
                    onError={() => setStyleError(true)}
                />
            )}
            {styleError ? (
                <p role="alert">
                    {__(
                        'Setup styles could not load. Reload this page to try again.',
                        'free-library',
                    )}
                </p>
            ) : !stylesReady ? (
                <LoadingStatus label={__('Loading installation setup…', 'free-library')} />
            ) : client ? (
                <SetupAssistant client={client} />
            ) : (
                <SetupBootstrapError />
            )}
        </>
    );
}
