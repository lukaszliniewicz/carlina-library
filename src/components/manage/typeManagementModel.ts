/** Mutable configuration keeps its copied JSON source, unlike presentation DTOs. */
export type TypeJson = null | boolean | number | string | readonly TypeJson[] | TypeJsonObject;
export interface TypeJsonObject {
    readonly [key: string]: TypeJson;
}
export type TypeMetadataField = TypeJsonObject & {
    readonly label?: string | null;
    readonly type?: string | null;
    readonly marc?: string | null;
    readonly is_public?: boolean | null;
    readonly show_in_parent?: string | null;
    readonly parent_label?: string | null;
};
export type TypeCustomField = TypeMetadataField & { readonly key: string };
export interface ManagedTypeConfiguration {
    readonly source: TypeJsonObject;
    readonly fields: Readonly<Record<string, TypeMetadataField>>;
    readonly customFields: readonly TypeCustomField[];
}
export interface ManagedResourceType {
    readonly id: number;
    readonly name: string;
    readonly slug: string;
    readonly description: string | null;
    readonly parent: number;
    readonly media_type: string;
    readonly allowed_formats: string | null;
    readonly allowed_roles: string | null;
    readonly is_subsidiary: number;
    readonly show_in_catalogue: number;
    readonly logical_archetype: string | null;
    readonly item_count: number;
    readonly configuration: ManagedTypeConfiguration;
}
export interface ManagedTypeRegistry {
    readonly types: readonly ManagedResourceType[];
}
export interface TypeEditPayload {
    readonly name: string;
    readonly description: string;
    readonly media_type: string;
    readonly logical_archetype: string;
    readonly allowed_formats: string;
    readonly allowed_roles: string;
    readonly is_subsidiary: number;
    readonly show_in_catalogue: number;
    readonly type_config?: TypeJsonObject;
}

const invalid = (): never => {
    throw new Error('Invalid managed type configuration.');
};
const object = (value: unknown): value is Record<string, unknown> =>
    value !== null &&
    typeof value === 'object' &&
    !Array.isArray(value) &&
    (Object.getPrototypeOf(value) === Object.prototype || Object.getPrototypeOf(value) === null);
const integer = (value: unknown): number | null => {
    if (typeof value !== 'number' && typeof value !== 'string') return null;
    const result = Number(value);
    return Number.isSafeInteger(result) && String(result) === String(value) ? result : null;
};
const nullableText = (value: unknown): value is string | null =>
    value === null || typeof value === 'string';

/** Copy every JSON property without invoking the __proto__ assignment setter. */
const copyJson = (value: unknown, active = new Set<object>()): TypeJson => {
    if (value === null || typeof value === 'string' || typeof value === 'boolean') return value;
    if (typeof value === 'number') return Number.isFinite(value) ? value : invalid();
    if ((!Array.isArray(value) && !object(value)) || active.has(value)) return invalid();
    active.add(value);
    try {
        if (Array.isArray(value)) {
            const values: TypeJson[] = [];
            for (let index = 0; index < value.length; index++) {
                if (!Object.prototype.hasOwnProperty.call(value, index)) return invalid();
                values.push(copyJson(value[index], active));
            }
            return Object.freeze(values);
        }
        return Object.freeze(
            Object.fromEntries(
                Object.entries(value).map(([key, entry]) => [key, copyJson(entry, active)]),
            ),
        );
    } finally {
        active.delete(value);
    }
};

const configurationTextKeys = [
    'display_style',
    'title_template',
    'unit_mode',
    'marc_leader',
    'label_structure',
    'label_auxiliary',
    'child_sort_field',
    'child_sort_order',
    'child_sort_year_field',
    'child_sort_issue_field',
    'child_sort_volume_field',
] as const;
type ConfigurationTextKey = (typeof configurationTextKeys)[number];
const configurationListKeys = [
    'allowed_child_types',
    'allowed_grandchild_types',
    'allowed_auxiliary_types',
    'enabled_fields',
] as const;
type ConfigurationListKey = (typeof configurationListKeys)[number];
const fieldTextKeys = ['label', 'type', 'marc', 'show_in_parent', 'parent_label'] as const;
const reservedKeys = new Set(['__proto__', 'constructor', 'prototype']);
export const validTypeCustomFields = (fields: readonly TypeCustomField[]): boolean => {
    const keys = new Set<string>();
    return fields.every(({ key }) => {
        if (!key.trim() || reservedKeys.has(key) || keys.has(key)) return false;
        keys.add(key);
        return true;
    });
};
const metadataField = (value: unknown): TypeMetadataField => {
    if (!object(value)) return invalid();
    for (const key of fieldTextKeys)
        if (value[key] !== undefined && !nullableText(value[key])) return invalid();
    if (
        value.is_public !== undefined &&
        value.is_public !== null &&
        typeof value.is_public !== 'boolean'
    )
        return invalid();
    return value as TypeMetadataField;
};
const legacyFields: Readonly<Record<string, readonly [string, string]>> = {
    publisher: ['publisher', 'Publisher'],
    identifier_1: ['identifier_1', 'ISBN/Identifier'],
    identifier_2: ['identifier_2', 'ISSN/DOI'],
    container_title: ['container_title', 'Journal/Container'],
    date: ['date_display', 'Date'],
    extent: ['extent', 'Extent'],
    part_detail_1: ['part_detail_1', 'Volume'],
    part_detail_2: ['part_detail_2', 'Issue'],
};

export function configurationText(
    configuration: ManagedTypeConfiguration,
    key: ConfigurationTextKey,
    fallback = '',
): string {
    const value = configuration.source[key];
    return typeof value === 'string' && value ? value : fallback;
}
export function configurationList(
    configuration: ManagedTypeConfiguration,
    key: ConfigurationListKey,
): readonly string[] {
    const value = configuration.source[key];
    return Array.isArray(value) ? (value as readonly string[]) : [];
}

export function readManagedTypeConfiguration(value: unknown): ManagedTypeConfiguration {
    if (typeof value === 'string' && value !== '') {
        try {
            value = JSON.parse(value) as unknown;
        } catch {
            return invalid();
        }
    }
    // Empty arrays also represent historic empty objects after WP REST parsing.
    if (value === null || value === '' || (Array.isArray(value) && value.length === 0)) value = {};
    if (!object(value)) return invalid();
    const copied = copyJson(value);
    if (!object(copied)) return invalid();
    const source = copied as TypeJsonObject;
    for (const key of configurationTextKeys)
        if (source[key] !== undefined && !nullableText(source[key])) return invalid();
    for (const key of configurationListKeys) {
        const list = source[key];
        if (
            list !== undefined &&
            list !== null &&
            (!Array.isArray(list) || list.some((entry) => typeof entry !== 'string'))
        )
            return invalid();
    }
    if (
        source.supports_sub_units !== undefined &&
        source.supports_sub_units !== null &&
        typeof source.supports_sub_units !== 'boolean'
    )
        return invalid();

    let fields: Record<string, TypeMetadataField>;
    if (source.fields === undefined || source.fields === null) {
        fields = Object.fromEntries(
            configurationList({ source, fields: {}, customFields: [] }, 'enabled_fields').flatMap(
                (key) => {
                    const legacy = Object.prototype.hasOwnProperty.call(legacyFields, key)
                        ? legacyFields[key]
                        : undefined;
                    return legacy
                        ? [[legacy[0], Object.freeze({ label: legacy[1], type: 'text' })]]
                        : [];
                },
            ),
        );
    } else {
        const rawFields = source.fields;
        if (!object(rawFields) && !(Array.isArray(rawFields) && rawFields.length === 0))
            return invalid();
        fields = Object.fromEntries(
            Object.entries(rawFields).map(([key, candidate]) => {
                if (reservedKeys.has(key)) return invalid();
                return [key, metadataField(candidate)];
            }),
        );
    }
    const rawCustom = source.custom_fields;
    if (rawCustom !== undefined && rawCustom !== null && !Array.isArray(rawCustom))
        return invalid();
    const keys = new Set<string>();
    const customFields = (Array.isArray(rawCustom) ? rawCustom : []).map(
        (candidate): TypeCustomField => {
            const field = metadataField(candidate);
            if (
                typeof field.key !== 'string' ||
                !field.key ||
                keys.has(field.key) ||
                reservedKeys.has(field.key)
            )
                return invalid();
            keys.add(field.key);
            return field as TypeCustomField;
        },
    );
    return Object.freeze({
        source,
        fields: Object.freeze(fields),
        customFields: Object.freeze(customFields),
    });
}

/** All fields actually owned by the current type editor, including inactive ones. */
const ownedConfigurationKeys = new Set<string>([
    ...configurationTextKeys,
    'supports_sub_units',
    'allowed_child_types',
    'allowed_grandchild_types',
    'allowed_auxiliary_types',
    'fields',
    'custom_fields',
]);
export function mergeTypeConfiguration(
    configuration: ManagedTypeConfiguration,
    patch: TypeJsonObject,
): TypeJsonObject {
    const result = copyJson({
        ...Object.fromEntries(
            Object.entries(configuration.source).filter(
                ([key]) => !ownedConfigurationKeys.has(key),
            ),
        ),
        ...patch,
    });
    if (!object(result)) return invalid();
    return result as TypeJsonObject;
}

/** Exact current native registry fields, copied once for management and edits. */
export function readManagedTypeRegistry(value: unknown): ManagedTypeRegistry {
    if (!Array.isArray(value)) return invalid();
    const ids = new Set<number>();
    const slugs = new Set<string>();
    const types = value.map((candidate: unknown): ManagedResourceType => {
        if (!object(candidate)) return invalid();
        const id = integer(candidate.id);
        const parent = integer(candidate.parent);
        const subsidiary = integer(candidate.is_subsidiary);
        const catalogue = integer(candidate.show_in_catalogue);
        const count = integer(candidate.item_count);
        if (
            id === null ||
            id < 1 ||
            ids.has(id) ||
            parent === null ||
            parent < 0 ||
            subsidiary === null ||
            catalogue === null ||
            count === null ||
            count < 0 ||
            typeof candidate.name !== 'string' ||
            typeof candidate.slug !== 'string' ||
            slugs.has(candidate.slug) ||
            typeof candidate.media_type !== 'string' ||
            !nullableText(candidate.description) ||
            !nullableText(candidate.allowed_formats) ||
            !nullableText(candidate.allowed_roles) ||
            !nullableText(candidate.logical_archetype) ||
            !Object.prototype.hasOwnProperty.call(candidate, 'type_config')
        )
            return invalid();
        ids.add(id);
        slugs.add(candidate.slug);
        return Object.freeze({
            id,
            parent,
            name: candidate.name,
            slug: candidate.slug,
            description: candidate.description,
            media_type: candidate.media_type,
            allowed_formats: candidate.allowed_formats,
            allowed_roles: candidate.allowed_roles,
            logical_archetype: candidate.logical_archetype,
            is_subsidiary: subsidiary,
            show_in_catalogue: catalogue,
            item_count: count,
            configuration: readManagedTypeConfiguration(candidate.type_config),
        });
    });
    return Object.freeze({ types: Object.freeze(types) });
}

export function readTypeCommandAcknowledgment(
    kind: 'create' | 'update' | 'delete',
    expectedId: number,
    status: number,
    value: unknown,
): { id: number; message: string } {
    if (
        !object(value) ||
        status !== (kind === 'create' ? 201 : 200) ||
        typeof value.message !== 'string' ||
        !value.message.trim()
    )
        return invalid();
    const id = integer(value.id);
    if (id === null || id < 1 || (kind !== 'create' && id !== expectedId)) return invalid();
    return { id, message: value.message };
}
