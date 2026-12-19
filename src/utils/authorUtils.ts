export interface AuthorAlias {
    name: string;
    // Stored alias types are opaque strings; new aliases use known UI choices.
    type: string;
}

export interface StructuredAuthorData {
    honorific_prefix: string;
    first_name: string;
    middle_name: string;
    last_name_prefix: string;
    last_name: string;
    honorific_suffix: string;
    date_of_birth: string;
    date_of_death: string;
}

export const formatDisplayName = (
    data: StructuredAuthorData,
    entityType: 'person' | 'corporate',
    simpleName: string,
): string => {
    if (entityType === 'corporate') return simpleName;

    const parts = [
        data.honorific_prefix,
        data.first_name,
        data.middle_name,
        data.last_name_prefix,
        data.last_name,
    ].filter(Boolean);

    let name = parts.join(' ');
    if (data.honorific_suffix) {
        name += (name ? ', ' : '') + data.honorific_suffix;
    }

    return name || simpleName;
};
