import { __ } from '@wordpress/i18n';

const knownRoles: Record<string, () => string> = {
    author: () => __('Author', 'free-library'),
    editor: () => __('Editor', 'free-library'),
    translator: () => __('Translator', 'free-library'),
    translation_editor: () => __('Translation editor', 'free-library'),
    compiler: () => __('Compiler', 'free-library'),
    contributor: () => __('Contributor', 'free-library'),
    corporate_author: () => __('Corporate author', 'free-library'),
    illustrator: () => __('Illustrator', 'free-library'),
    narrator: () => __('Narrator', 'free-library'),
};

/**
 * Reader-facing contributor role. Roles are a fixed set of stored slugs; an
 * unrecognised one is humanised rather than being lost or shown as a slug.
 */
export const contributorRoleLabel = (role: string): string => {
    const stored = role.trim().toLowerCase();
    const label = Object.hasOwn(knownRoles, stored) ? knownRoles[stored] : undefined;
    if (label) return label();
    const words = role.replace(/_/g, ' ').trim();
    return words.charAt(0).toUpperCase() + words.slice(1);
};
