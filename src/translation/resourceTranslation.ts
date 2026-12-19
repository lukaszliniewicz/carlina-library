/**
 * Directed bibliographic relation from this item to its source or peer.
 * Verbatim from the Library bibliography JSON contract.
 */
export type BibliographicRelationKind =
    'translation_of' | 'edition_of' | 'revision_of' | 'excerpt_of' | 'adaptation_of';

import { contributorRoleLabel } from '../utils/contributorRoles';

export { contributorRoleLabel };

/** How much of the source this item renders. String enum, never nested. */
export type TranslationSourceScope = 'full' | 'partial' | 'unknown';

/**
 * Independent translations are supported for document media types, using the
 * type's own media capability. This covers books, articles, handouts, slides,
 * transcripts, readers, and other document types without a per-slug list.
 * Unknown media types fall back to document behavior, matching the read
 * service default.
 */
export const supportsIndependentTranslation = (mediaType: unknown): boolean => {
    const normalized = String(mediaType || 'document')
        .trim()
        .toLowerCase();
    return normalized !== 'video' && normalized !== 'audio' && normalized !== 'event-recording';
};

/**
 * Whether the translation bibliography UI applies to a record. Document
 * media types qualify, but container graph types (courses, periodicals:
 * `logical_archetype === 'container'`) never do — curriculum is not cloned.
 * The enclosing editor requires canonical server edit admission; this media
 * predicate supplies no ownership decision.
 */
interface TranslationApplicability {
    mediaType?: unknown;
    logicalArchetype?: unknown;
}

export const isTranslationBibliographyApplicable = (info: TranslationApplicability): boolean => {
    if (
        String(info.logicalArchetype || '')
            .trim()
            .toLowerCase() === 'container'
    )
        return false;
    return supportsIndependentTranslation(info.mediaType);
};

/** Contributor roles carried over when prefilling a new translation. */
const PREFILL_KEPT_ROLES = new Set(['author', 'compiler', 'corporate_author']);

/** True for a source contributor credit preserved on a new translation. */
export const isPrefillKeptContributorRole = (role: unknown): boolean =>
    PREFILL_KEPT_ROLES.has(canonicalContributorRole(role));

/**
 * Ordinary document records (books, articles, handouts, transcripts…)
 * may be saved deliberately without files as catalogue-only metadata.
 * Containers, units, videos, and recommendations may not.
 */
interface CatalogueOnlyEligibility {
    logicalArchetype?: unknown;
    mediaType?: unknown;
    isVideo?: boolean;
    isRecommendation?: boolean;
}

export const isCatalogueOnlyEligible = (info: CatalogueOnlyEligibility): boolean => {
    if (info.isRecommendation) return false;
    const archetype = String(info.logicalArchetype || 'singular')
        .trim()
        .toLowerCase();
    if (archetype === 'container' || archetype === 'unit') return false;
    if (info.isVideo) return false;
    return (
        String(info.mediaType || 'document')
            .trim()
            .toLowerCase() === 'document'
    );
};

/** True when the version list carries an actual hosted file or link. */
export const hasActualFileContent = (
    versions: Array<{ source_value?: unknown; id?: unknown } | null | undefined>,
): boolean =>
    versions.some((version) => {
        if (!version || typeof version !== 'object') return false;
        if (String(version.source_value || '').trim() !== '') return true;
        const id = Number(version.id);
        return Number.isSafeInteger(id) && id > 0;
    });

/**
 * Legacy translated-document file rows kept under their original record:
 * a translated_document role on an already stored version. New translations
 * always use separate related items with main format versions; the role menu
 * must not offer this for new document rows.
 */
export const isLegacyTranslatedDocumentVersion = (version: unknown): boolean => {
    if (!version || typeof version !== 'object') return false;
    const role = String((version as { version_role?: unknown }).version_role || '');
    if (role !== 'translated_document') return false;
    const id = Number((version as { id?: unknown }).id);
    return Number.isSafeInteger(id) && id > 0;
};

/**
 * Canonical contributor role as stored (WordPress sanitize_key form:
 * lowercase snake_case). Human labels are resolved separately via
 * contributorRoleLabel so stored values never double as display text.
 */
export const canonicalContributorRole = (role: unknown): string =>
    String(role || '')
        .trim()
        .toLowerCase()
        .replace(/[\s-]+/g, '_');

/**
 * Merge the translation roles into an existing allowed-roles list without
 * dropping backend-configured or legacy entries. Comparison uses canonical
 * form so `Translation editor` and `translation_editor` are not duplicated;
 * original spelling of existing entries is preserved.
 */
export const withTranslationRoles = (roles: Array<string | null | undefined>): string[] => {
    const merged: string[] = [];
    const seen = new Set<string>();
    for (const role of roles) {
        const name = String(role || '').trim();
        if (!name) continue;
        const canonical = canonicalContributorRole(name);
        if (seen.has(canonical)) continue;
        seen.add(canonical);
        merged.push(name);
    }
    for (const required of ['translator', 'translation_editor']) {
        if (!seen.has(required)) {
            seen.add(required);
            merged.push(contributorRoleLabel(required));
        }
    }
    return merged;
};

/** Field length ceilings from the bibliography contract. */
export const MAX_SOURCE_CITATION_LENGTH = 500;
export const MAX_SCOPE_NOTE_LENGTH = 1000;
export const MAX_TOC_CITATION_LENGTH = 500;
export const MAX_RELATIONS = 50;
export const MAX_LANGUAGE_CODES = 20;
export const MAX_PROVENANCE_FIELD_LENGTH = 500;
export const MAX_REVIEW_SCOPE_LENGTH = 1000;

/** Item extra_data keys owned by the bibliography feature. */
export const BIBLIOGRAPHY_PROVENANCE_KEY = 'bibliography_provenance';
export const BIBLIOGRAPHY_LANGUAGE_CODES_KEY = 'bibliography_language_codes';

/**
 * One directed bibliography relation. Field names match the contract
 * verbatim. `source_item_id` is 0 when the source is unknown or external;
 * then `source_citation` is required and `source_version_id` must stay 0.
 * `source_version_id` pins a known in-house source file version and must
 * belong to `source_item_id`; it is never a provider hash. Translator
 * credits always use the existing canonical contributor relations, never
 * this shape.
 */
export interface BibliographyRelation {
    relation_type: BibliographicRelationKind;
    source_item_id: number;
    source_version_id: number;
    source_citation: string;
    source_scope: TranslationSourceScope;
    scope_note: string;
    toc_citation: string;
}

/** Resource provenance. `authorisation` is a nested object. */
export interface TranslationAuthorisation {
    basis: string;
    issuer: string;
    evidence: string;
}

export interface TranslationProvenance {
    prepared_by: string;
    supplied_by: string;
    authorisation: TranslationAuthorisation;
    review_scope: string;
}

const emptyAuthorisation = (): TranslationAuthorisation => ({
    basis: '',
    issuer: '',
    evidence: '',
});

export const emptyProvenance = (): TranslationProvenance => ({
    prepared_by: '',
    supplied_by: '',
    authorisation: emptyAuthorisation(),
    review_scope: '',
});

export const emptyRelation = (): BibliographyRelation => ({
    relation_type: 'translation_of',
    source_item_id: 0,
    source_version_id: 0,
    source_citation: '',
    source_scope: 'full',
    scope_note: '',
    toc_citation: '',
});

/** An unknown or external source (id 0) must carry an explicit citation. */
export const missingSourceCitation = (relation: BibliographyRelation): boolean =>
    Number(relation.source_item_id) === 0 && String(relation.source_citation || '').trim() === '';

/** Client-side duplicate check for the contract's unique-tuple rule. */
export const relationTupleKey = (relation: BibliographyRelation): string =>
    [
        relation.relation_type,
        Number(relation.source_item_id),
        Number(relation.source_version_id),
        String(relation.source_citation || '').trim(),
    ].join('\u0000');

/**
 * Normalize a user-entered language tag for the actual-content list.
 * Returns null when the entry is not a plausible BCP 47 tag; the backend
 * remains authoritative for final normalization.
 */
export const normalizeLanguageCodeInput = (value: unknown): string | null => {
    const raw = String(value || '')
        .trim()
        .replace(/_/g, '-');
    if (!/^[A-Za-z0-9-]{2,35}$/.test(raw)) return null;
    return raw;
};

/** Deduplicated language list, capped at the contract maximum. */
export const normalizeLanguageCodeList = (values: Array<string | null | undefined>): string[] => {
    const merged: string[] = [];
    const seen = new Set<string>();
    for (const value of values) {
        const code = normalizeLanguageCodeInput(value);
        if (!code) continue;
        const key = code.toLowerCase();
        if (seen.has(key)) continue;
        seen.add(key);
        merged.push(code);
        if (merged.length >= MAX_LANGUAGE_CODES) break;
    }
    return merged;
};

interface BibliographyExtraMerge {
    provenance: TranslationProvenance;
    languageCodes: string[];
}

export interface BibliographySavedMerge extends BibliographyExtraMerge {
    previousRevision: number;
    expectedRevision: number;
}

/**
 * Fold freshly saved bibliography state into an item-form extra_data draft
 * so a later full-form save preserves the stored provenance and actual
 * languages instead of reverting them to the older loaded copy.
 */
export const mergeBibliographyIntoExtraData = (
    extraData: unknown,
    saved: BibliographyExtraMerge,
): Record<string, unknown> => ({
    ...(extraData && typeof extraData === 'object' ? extraData : {}),
    [BIBLIOGRAPHY_PROVENANCE_KEY]: {
        prepared_by: saved.provenance.prepared_by,
        supplied_by: saved.provenance.supplied_by,
        authorisation: { ...saved.provenance.authorisation },
        review_scope: saved.provenance.review_scope,
    },
    [BIBLIOGRAPHY_LANGUAGE_CODES_KEY]: [...saved.languageCodes],
});

export const languageLabel = (code: unknown, fallback = ''): string => {
    const normalized = String(code || '')
        .trim()
        .replace(/_/g, '-');
    if (!normalized || normalized.toLowerCase() === 'und') return fallback;
    try {
        const label = new Intl.DisplayNames([document.documentElement.lang || 'en'], {
            type: 'language',
        }).of(normalized);
        return label || normalized;
    } catch {
        return normalized;
    }
};

/**
 * Search and browse results stay individual records. Translations link to
 * each other through the Translations and editions panel; hits are never
 * merged into a grouped result.
 */
export const keepIndividualRecords = <T>(records: T[]): T[] => records.slice();
