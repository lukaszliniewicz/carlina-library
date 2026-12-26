import type { BibliographyRelation, TranslationProvenance } from './resourceTranslation';
import { readRights, type RightsDraft, noRights, rightsPayload } from '../editions/rights';

export interface BibliographyRead {
    item_id: number;
    expected_revision: number;
    language_codes: string[];
    relations: BibliographyRelation[];
    provenance: TranslationProvenance;
    rights: RightsDraft;
}
export interface SourceVersionChoice {
    readonly id: number;
    readonly label: string;
    readonly file_type: string;
    readonly language_codes: readonly string[];
}
export interface SourceVersions {
    readonly itemId: number;
    readonly metadataOnly: boolean;
    readonly versions: readonly SourceVersionChoice[];
}
export interface BibliographyLanguage {
    readonly code: string;
    readonly label: string;
}
const invalid = (): never => {
    throw new Error('Invalid bibliography response.');
};
const record = (value: unknown): Record<string, unknown> =>
    value !== null && typeof value === 'object' && !Array.isArray(value)
        ? (value as Record<string, unknown>)
        : invalid();
const text = (value: unknown): string => (typeof value === 'string' ? value : invalid());
const list = (value: unknown): unknown[] => (Array.isArray(value) ? value : invalid());
const number = (value: unknown, minimum: number): number =>
    typeof value === 'number' && Number.isSafeInteger(value) && value >= minimum
        ? value
        : invalid();
const strings = (value: unknown): string[] => Array.from(list(value), text);

/** Exact consumed GET/PATCH postimage; malformed rows never become empty or partial state. */
export function readBibliography(value: unknown, itemId: number): BibliographyRead {
    const row = record(value);
    if (number(row.item_id, 1) !== itemId) return invalid();
    const provenance = record(row.provenance);
    const auth = record(provenance.authorisation);
    return {
        item_id: itemId,
        expected_revision: number(row.expected_revision, 1),
        language_codes: strings(row.language_codes),
        relations: Array.from(list(row.relations), (entry): BibliographyRelation => {
            const relation = record(entry);
            const kind = relation.relation_type;
            const scope = relation.source_scope;
            if (
                (kind !== 'translation_of' &&
                    kind !== 'edition_of' &&
                    kind !== 'revision_of' &&
                    kind !== 'excerpt_of' &&
                    kind !== 'adaptation_of') ||
                (scope !== 'full' && scope !== 'partial' && scope !== 'unknown')
            )
                return invalid();
            return {
                relation_type: kind,
                source_item_id: number(relation.source_item_id, 0),
                source_version_id: number(relation.source_version_id, 0),
                source_citation: text(relation.source_citation),
                source_scope: scope,
                scope_note: text(relation.scope_note),
                toc_citation: text(relation.toc_citation),
            };
        }),
        provenance: {
            prepared_by: text(provenance.prepared_by),
            supplied_by: text(provenance.supplied_by),
            authorisation: {
                basis: text(auth.basis),
                issuer: text(auth.issuer),
                evidence: text(auth.evidence),
            },
            review_scope: text(provenance.review_scope),
        },
        rights: readRights(row.rights) ?? noRights(),
    };
}

/** Discovery only; URLs, locators, role/readiness and the owner's file authority stay outside. */
export function readSourceVersions(value: unknown, itemId: number): SourceVersions {
    const row = record(value);
    if (number(row.item_id, 1) !== itemId || typeof row.metadata_only !== 'boolean')
        return invalid();
    const seen = new Set<number>();
    const versions = Array.from(list(row.versions), (entry): SourceVersionChoice => {
        const version = record(entry);
        const id = number(version.id, 1);
        if (seen.has(id)) return invalid();
        seen.add(id);
        return {
            id,
            label: text(version.label),
            file_type: text(version.file_type),
            language_codes: strings(version.language_codes),
        };
    });
    // A metadata-only source may still list link-only versions; none carries a
    // file the reader can pin, so they are dropped rather than refused.
    return { itemId, metadataOnly: row.metadata_only, versions: row.metadata_only ? [] : versions };
}

// The PHP registry retains nullable scalar names; convert only those declared primitives.
const name = (value: unknown): string =>
    value === null
        ? ''
        : typeof value === 'string'
          ? value
          : typeof value === 'boolean' || (typeof value === 'number' && Number.isFinite(value))
            ? String(value)
            : invalid();
export function readBibliographyLanguages(value: unknown): BibliographyLanguage[] {
    const rows = list(record(value).languages);
    const seen = new Set<string>();
    return Array.from(rows, (entry) => {
        const row = record(entry);
        const code = text(row.language_code);
        if (!/^[A-Za-z0-9-]{2,35}$/.test(code) || seen.has(code.toLowerCase())) return invalid();
        seen.add(code.toLowerCase());
        return { code, label: name(row.native_name) || name(row.english_name) || code };
    });
}

/**
 * Supported fields only; client row identity and foreign fields cannot reach PATCH.
 * The rights go along only when they were changed: the server notes who stated them.
 */
export function bibliographyPayload(
    input: Omit<BibliographyRead, 'item_id' | 'rights'> & { rights: RightsDraft | null },
) {
    return {
        expected_revision: input.expected_revision,
        language_codes: [...input.language_codes],
        relations: input.relations.map((relation) => ({
            relation_type: relation.relation_type,
            source_item_id: relation.source_item_id,
            source_version_id: relation.source_version_id,
            source_citation: relation.source_citation,
            source_scope: relation.source_scope,
            scope_note: relation.scope_note,
            toc_citation: relation.toc_citation,
        })),
        provenance: {
            prepared_by: input.provenance.prepared_by,
            supplied_by: input.provenance.supplied_by,
            authorisation: {
                basis: input.provenance.authorisation.basis,
                issuer: input.provenance.authorisation.issuer,
                evidence: input.provenance.authorisation.evidence,
            },
            review_scope: input.provenance.review_scope,
        },
        ...(input.rights ? { rights: rightsPayload(input.rights) } : {}),
    };
}
