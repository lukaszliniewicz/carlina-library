import { createContext, useCallback, useContext, useMemo, useState } from '@wordpress/element';
import { FreeLibrarySettings } from '../types';

type ChangeSettings = (part: Partial<FreeLibrarySettings>) => void;

const SettingsContext = createContext<FreeLibrarySettings | null>(null);
const ChangeSettingsContext = createContext<ChangeSettings>(() => undefined);

export const useSettings = () => {
    const context = useContext(SettingsContext);
    if (!context) {
        throw new Error('useSettings must be used within a SettingsProvider');
    }
    return context;
};

/** Tell the rest of this page of a setting that has just been saved. */
export const useChangeSettings = () => useContext(ChangeSettingsContext);

export const SettingsProvider = ({
    settings,
    children,
}: {
    settings: FreeLibrarySettings;
    children: React.ReactNode;
}) => {
    const [saved, setSaved] = useState<Partial<FreeLibrarySettings> | null>(null);
    const change = useCallback<ChangeSettings>(
        (part) => setSaved((before) => ({ ...before, ...part })),
        [],
    );
    const value = useMemo(() => (saved ? { ...settings, ...saved } : settings), [settings, saved]);
    return (
        <ChangeSettingsContext.Provider value={change}>
            <SettingsContext.Provider value={value}>{children}</SettingsContext.Provider>
        </ChangeSettingsContext.Provider>
    );
};
