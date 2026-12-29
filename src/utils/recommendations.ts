import type { FreeLibrarySettings, RecommendationPresentation } from '../types';
import { readMediaDeliveryUrl } from './mediaDeliveryUrl';

interface RecommendationDestination {
    url: string;
    host: string;
    isCourse: boolean;
    isEditorial?: true;
}
const isRecord = (value: unknown): value is Record<string, unknown> =>
    value !== null && typeof value === 'object' && !Array.isArray(value);
const isTrue = (value: unknown): boolean =>
    value === true || value === 1 || value === '1' || value === 'true';
const absoluteUrl = (value: unknown): string | null => {
    if (
        typeof value !== 'string' ||
        !/^https?:\/\//i.test(value) ||
        /[\s\\\u0000-\u001f\u007f]/.test(value)
    )
        return null;
    return readMediaDeliveryUrl(value);
};

/** Whether this library has recommendations at all. */
export const recommendationsAreUsed = (
    settings: Pick<FreeLibrarySettings, 'recommendation_settings'>,
): boolean => settings.recommendation_settings?.used !== false;

/** Finite public attribution; a provider URL is not a resource destination. */
export const getEditorialRecommendation = (item: unknown): RecommendationPresentation | null => {
    if (
        !isRecord(item) ||
        !isTrue(item.is_recommendation) ||
        item.recommendation_kind !== 'editorial' ||
        !isRecord(item.recommendation) ||
        item.recommendation.kind !== 'editorial'
    )
        return null;
    const result: RecommendationPresentation = { kind: 'editorial' };
    for (const key of [
        'label',
        'curator_name',
        'provider_name',
        'provider_url',
        'editorial_note',
    ] as const) {
        const value = item.recommendation[key];
        if (value === undefined || value === null) continue;
        if (typeof value !== 'string') return null;
        if (key === 'provider_url') {
            const url = absoluteUrl(value);
            if (url) result.provider_url = url;
        } else result[key] = value;
    }
    return result;
};

/** Active response URLs only. Callers still check the current content verdict. */
export const getRecommendationDestination = (item: unknown): RecommendationDestination | null => {
    if (!isRecord(item) || !isTrue(item.is_recommendation) || !Array.isArray(item.assets))
        return null;
    if (
        item.type_slug !== undefined &&
        item.type_slug !== null &&
        typeof item.type_slug !== 'string'
    )
        return null;
    let isCourse = item.type_slug === 'course';
    if (
        item.terms !== undefined &&
        item.terms !== null &&
        !(Array.isArray(item.terms) && item.terms.length === 0)
    ) {
        if (!isRecord(item.terms)) return null;
        if (item.terms.type !== undefined) {
            if (!Array.isArray(item.terms.type)) return null;
            for (const type of item.terms.type) {
                if (!isRecord(type) || typeof type.slug !== 'string') return null;
                isCourse ||= type.slug === 'course';
            }
        }
    }
    const main: Record<string, unknown>[] = [];
    const primary: Record<string, unknown>[] = [];
    for (const asset of item.assets) {
        if (!isRecord(asset) || (asset.version_role !== 'main' && asset.version_role !== 'dub'))
            return null;
        if (asset.version_role !== 'main') continue;
        if (asset.readiness_status !== undefined && typeof asset.readiness_status !== 'string')
            return null;
        if (asset.readiness_status !== undefined && asset.readiness_status !== 'ready') continue;
        const marker = asset.is_primary;
        if (
            marker !== undefined &&
            marker !== null &&
            marker !== true &&
            marker !== false &&
            marker !== 0 &&
            marker !== 1 &&
            marker !== '0' &&
            marker !== '1'
        )
            return null;
        main.push(asset);
        if (marker === true || marker === 1 || marker === '1') primary.push(asset);
    }
    const selected =
        primary.length === 1
            ? primary[0]
            : !isCourse && primary.length === 0 && main.length === 1
              ? main[0]
              : null;
    if (!selected || (isCourse && selected.source_type !== 'url')) return null;
    const url = absoluteUrl(selected.url);
    if (!url) return null;
    return {
        url,
        host: new URL(url).host,
        isCourse,
        ...(getEditorialRecommendation(item) ? { isEditorial: true as const } : {}),
    };
};
