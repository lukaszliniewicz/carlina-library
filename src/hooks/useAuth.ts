import { useSettings } from '../contexts/SettingsContext';

const useAuth = () => {
    const settings = useSettings();

    return {
        isLoggedIn: Boolean(settings.is_logged_in),
        userId: Number(settings.user_id) || 0,
    };
};

export default useAuth;
