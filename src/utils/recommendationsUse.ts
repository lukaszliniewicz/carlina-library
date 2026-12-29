import type { FreeLibrarySettings } from '../types';

/** Whether this library has recommendations at all. */
export const recommendationsAreUsed = (
    settings: Pick<FreeLibrarySettings, 'recommendation_settings'>,
): boolean => settings.recommendation_settings?.used !== false;
