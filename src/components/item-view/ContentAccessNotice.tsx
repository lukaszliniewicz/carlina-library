import { __ } from '@wordpress/i18n';
import useAuth from '../../hooks/useAuth';
import { useSettings } from '../../contexts/SettingsContext';
import { getLoginUrl } from '../../utils/libraryAccess';
import Icon from '../Icon';

const ContentAccessNotice = () => {
    const { isLoggedIn } = useAuth();
    const settings = useSettings();
    return (
        <div role="status" className="rounded border fl-border-border fl-bg-sunken p-4 text-center">
            <Icon name="lock" className="mb-2 fl-text-muted" />
            <p className="text-sm fl-text-muted">
                {__('This content is unavailable with your current access.', 'free-library')}
            </p>
            {!isLoggedIn && (
                <a
                    href={getLoginUrl(settings.login_url)}
                    className="text-sm fl-text-link hover:underline"
                >
                    {__('Log in to view', 'free-library')}
                </a>
            )}
        </div>
    );
};

export default ContentAccessNotice;
