import type { DisplayPreference } from './displayStore';

export function resolveDisplayPolicy(preference: DisplayPreference, reducedMotion: boolean) {
    return {
        profile: preference,
        instantNavigation: preference === 'eink' || reducedMotion,
        autoHideReaderControls: preference !== 'eink',
        staticLoading: preference === 'eink' || reducedMotion,
    } as const;
}
