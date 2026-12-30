import { isRecord } from '../../utils/records';
import { __ } from '@wordpress/i18n';
import type { RecommendationPresentation } from '../../types';
import { getEditorialRecommendation } from '../../utils/recommendations';
import { readMediaDeliveryUrl } from '../../utils/mediaDeliveryUrl';
import { itemPath, slugSegment } from '../../utils/itemPath';
import { readKeptWork, type KeptWork } from '../../utils/keptWork';

export interface ItemCredit {
    readonly id: number;
    readonly name: string;
    readonly role: string;
    readonly target: string | null;
    readonly photoUrl: string | null;
    readonly bio: string;
}

interface SiblingEdition {
    readonly id: number;
    readonly title: string;
    readonly label: string;
    /** BCP 47 language of the edition, or '' when the record names none. */
    readonly language: string;
    readonly target: string | null;
}

export interface ItemHeaderPresentation {
    readonly title: string;
    readonly credits: readonly ItemCredit[];
    readonly fallbackCredit: string;
    readonly editions: readonly SiblingEdition[];
    readonly isRecommendation: boolean;
    readonly isUnlisted: boolean;
    /** Who sees it, where people have books of their own; null where nobody says. */
    readonly kept: KeptWork | null;
    readonly editorial: Readonly<RecommendationPresentation> | null;
    readonly reason: string;
    readonly submitter: Readonly<{
        name: string;
        avatarUrl: string | null;
        profileUrl: string | null;
    }> | null;
}

const invalid = () => new Error('Invalid item header response.');
const isId = (value: unknown): value is number =>
    typeof value === 'number' && Number.isSafeInteger(value) && value > 0;
const text = (value: unknown): string => {
    if (value === undefined || value === null) return '';
    if (typeof value !== 'string') throw invalid();
    return value;
};
const flag = (value: unknown): boolean => {
    if (value === undefined) return false;
    if (typeof value !== 'boolean') throw invalid();
    return value;
};
const list = (value: unknown): unknown[] => {
    if (value === undefined) return [];
    if (!Array.isArray(value)) throw invalid();
    return value;
};
const url = (value: unknown): string | null => {
    if (value !== undefined && value !== null && value !== false && typeof value !== 'string')
        throw invalid();
    return readMediaDeliveryUrl(value);
};
const target = (permalink: unknown, slug: unknown, kind: 'item' | 'author'): string | null => {
    const value = text(permalink);
    if (value) return url(value);
    const path = text(slug);
    if (!path) return null;
    return kind === 'item' ? itemPath(path) || null : `/${kind}/${slugSegment(path)}`;
};

/** One copied projection for header credits and their existing public profiles. */
function readCredits(value: unknown): ItemCredit[] {
    return list(value).map((row) => {
        if (!isRecord(row) || typeof row.name !== 'string') throw invalid();
        const id =
            typeof row.id === 'string' && /^[1-9]\d*$/.test(row.id) ? Number(row.id) : row.id;
        if (!isId(id) || (typeof row.id === 'string' && String(id) !== row.id)) throw invalid();
        return {
            id,
            name: text(row.display_name) || row.name,
            role: text(row.role),
            target: target(row.permalink, row.slug, 'author'),
            photoUrl: url(row.photo_url),
            bio: text(row.bio),
        };
    });
}

/** Current group discovery stays distinct from directed document source edges. */
function readSiblings(value: unknown, itemId: number): SiblingEdition[] {
    const seen = new Set<number>();
    return list(value).map((row) => {
        if (
            !isRecord(row) ||
            !isId(row.id) ||
            row.id === itemId ||
            seen.has(row.id) ||
            typeof row.title !== 'string'
        )
            throw invalid();
        seen.add(row.id);
        return {
            id: row.id,
            title: row.title,
            label:
                text(row.language_label) ||
                text(row.language_code) ||
                __('Translation', 'free-library'),
            language: text(row.language_code),
            target: target(row.permalink, row.slug, 'item'),
        };
    });
}

/** Admit consumed ordinary-item fields before publishing a current ready read. */
export function readItemHeader(value: unknown): ItemHeaderPresentation {
    if (!isRecord(value) || !isId(value.id) || typeof value.title !== 'string') throw invalid();
    const isRecommendation = flag(value.is_recommendation);
    const editorial = getEditorialRecommendation(value);
    if (isRecommendation && value.recommendation_kind === 'editorial' && !editorial)
        throw invalid();
    let reason = '';
    let submitter: ItemHeaderPresentation['submitter'] = null;
    if (isRecommendation && !editorial) {
        reason = text(value.submission_reason);
        if (value.submitter !== undefined && value.submitter !== null) {
            if (!isRecord(value.submitter) || typeof value.submitter.name !== 'string')
                throw invalid();
            submitter = {
                name: value.submitter.name,
                avatarUrl: url(value.submitter.avatar_url),
                profileUrl: url(value.submitter.profile_url),
            };
        }
    }
    const credits = readCredits(value.authors_full);
    return {
        title: value.title,
        credits,
        fallbackCredit: credits.length ? '' : text(value.item_author),
        editions: readSiblings(value.sibling_translations, value.id),
        isRecommendation,
        isUnlisted: flag(value.is_unlisted),
        kept: readKeptWork(value.kept),
        editorial,
        reason,
        submitter,
    };
}
