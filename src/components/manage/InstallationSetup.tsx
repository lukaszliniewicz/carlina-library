import { captureManagementOwner, validateManagementBootstrap } from '../../utils/managementSession';
import { useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { LoadingStatus } from '../ui/LoadingStatus';
import { useNotifications } from '../../contexts/NotificationsContext';
import { useSettings } from '../../contexts/SettingsContext';
import { SetupAssistant, SetupBootstrapError } from '../../setup/SetupAssistant';
import { createSetupApiClient } from '../../setup/types';
import { GuidedSetup } from '../../setup/wizard/GuidedSetup';
import { readAnswers } from '../../setup/wizard/answers';
import { quietButtonClass } from '../ui/buttonStyles';

export default function InstallationSetup({ onSetUp }: { onSetUp?: (() => void) | undefined }) {
    const settings = useSettings();
    const {
        rest_url: restUrl,
        rest_nonce: restNonce,
        user_id: userId,
        is_logged_in: isLoggedIn,
        can_manage_settings: canManageSettings,
    } = settings;
    const { confirm } = useNotifications();
    // A site that runs with a host's settings, or did before there was a setup, keeps to the full screen.
    const guidable = settings.guided_setup === true;
    const [guided, setGuided] = useState(
        () => guidable && (settings.setup_offered === true || readAnswers() !== null),
    );
    const [unsaved, setUnsaved] = useState(false);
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
    const guide = async () => {
        const agreed =
            !unsaved ||
            (await confirm({
                message: __(
                    'What you wrote here and did not save is lost when you leave this screen.',
                    'free-library',
                ),
                confirmLabel: __('Leave without saving', 'free-library'),
            }));
        if (agreed) setGuided(true);
    };
    if (guided && client)
        return (
            <GuidedSetup client={client} onAdvanced={() => setGuided(false)} onFinished={onSetUp} />
        );
    return (
        <>
            {guidable && (
                <button
                    type="button"
                    className={`${quietButtonClass} mb-3`}
                    onClick={() => void guide()}
                >
                    {__('Guided setup', 'free-library')}
                </button>
            )}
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
                <SetupAssistant client={client} onUnsaved={setUnsaved} />
            ) : (
                <SetupBootstrapError />
            )}
        </>
    );
}
