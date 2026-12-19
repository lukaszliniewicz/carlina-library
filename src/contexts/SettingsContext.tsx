import { createContext, useContext } from '@wordpress/element';
import { FreeLibrarySettings } from '../types';

const SettingsContext = createContext<FreeLibrarySettings | null>(null);

export const useSettings = () => {
    const context = useContext(SettingsContext);
    if (!context) {
        throw new Error('useSettings must be used within a SettingsProvider');
    }
    return context;
};

export const SettingsProvider = ({ settings, children }: { settings: FreeLibrarySettings, children: React.ReactNode }) => {
    return (
        <SettingsContext.Provider value={settings}>
            {children}
        </SettingsContext.Provider>
    );
};
