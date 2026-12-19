import type { EditorResourceType } from './editorTypeRegistry';
import { useLayoutEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import EditAuthorModal from '../modals/EditAuthorModal';
import AuthorPickerModal from '../modals/AuthorPickerModal';
import type { AuthorSelection } from '../../utils/authorRecords';
import type { AuthorProfileResult } from '../modals/authorProfileDraft';
import EditItemAuthorNameModal from '../modals/EditItemAuthorNameModal';
import Icon from '../Icon';
import { useNotifications } from '../../contexts/NotificationsContext';
import {
    canonicalContributorRole,
    withTranslationRoles,
} from '../../translation/resourceTranslation';

export interface Author {
    id?: number; // DB ID
    name: string;
    display_name?: string | null;
    role: string;
    type?: string;
    photo_url?: string;
    network_user_name?: string;
    slug?: string;
}

interface AuthorRepeaterProps {
    authors: Author[];
    onChange: (authors: Author[]) => void;
    selectedTypeId?: string | number;
    allTypes?: readonly EditorResourceType[];
}

interface DisplayNameTarget {
    author: Author;
    key: number;
}

const AuthorRepeater = ({
    authors,
    onChange,
    selectedTypeId,
    allTypes = [],
}: AuthorRepeaterProps) => {
    const [editingAuthorSlug, setEditingAuthorSlug] = useState<string | null>(null);
    const [isPickerOpen, setIsPickerOpen] = useState(false);
    const [pseudonymTarget, setPseudonymTarget] = useState<DisplayNameTarget | null>(null);
    const mounted = useRef(false);
    const dialogKey = useRef(0);
    const current = useRef({ authors, onChange, target: pseudonymTarget });
    const { notify } = useNotifications();

    useLayoutEffect(() => {
        mounted.current = true;
        return () => {
            mounted.current = false;
        };
    }, []);
    useLayoutEffect(() => {
        current.current = { authors, onChange, target: pseudonymTarget };
        if (pseudonymTarget && !authors.includes(pseudonymTarget.author)) setPseudonymTarget(null);
    }, [authors, onChange, pseudonymTarget]);

    const openDisplayName = (author: Author) => {
        if (!mounted.current || !current.current.authors.includes(author)) return;
        dialogKey.current += 1;
        setPseudonymTarget({ author, key: dialogKey.current });
    };
    const closeDisplayName = (target: DisplayNameTarget) => {
        if (mounted.current) setPseudonymTarget((active) => (active === target ? null : active));
    };

    // Calculate allowed roles, always keeping Translator and Translation editor
    // alongside backend-configured and legacy roles.
    const selectedType = allTypes.find((t) => String(t.id) === String(selectedTypeId));
    const rolesStr = selectedType?.allowed_roles || 'Author,Editor,Translator,Illustrator';
    const roles: string[] = withTranslationRoles(
        rolesStr.split(',').map((role: string) => role.trim()),
    );
    const roleOptions = roles.map((role: string) => ({
        value: canonicalContributorRole(role) || role,
        label: role,
    }));

    const handleAddAuthor = (authorData: AuthorSelection) => {
        const defaultRole = canonicalContributorRole(roles[0] || 'Author') || 'author';

        if (authorData.id > 0 && authors.some((a) => a.id === authorData.id)) {
            notify(__('This author is already added to the item.', 'free-library'), 'error');
            return;
        }

        const newAuthor: Author = {
            id: authorData.id,
            name: authorData.name,
            display_name: authorData.name,
            role: defaultRole,
        };
        if (authorData.author_type !== undefined) newAuthor.type = authorData.author_type;
        if ('photo_url' in authorData) newAuthor.photo_url = authorData.photo_url;
        if ('slug' in authorData) newAuthor.slug = authorData.slug;
        if ('network_user_name' in authorData)
            newAuthor.network_user_name = authorData.network_user_name;

        onChange([...authors, newAuthor]);
    };

    const removeAuthor = (index: number) => {
        if (!authors[index]) return;
        const newAuthors = [...authors];
        newAuthors.splice(index, 1);
        onChange(newAuthors);
    };

    const updateAuthorRole = (index: number, newRole: string) => {
        const author = authors[index];
        if (!author) return;
        const newAuthors = [...authors];
        newAuthors[index] = { ...author, role: canonicalContributorRole(newRole) };
        onChange(newAuthors);
    };

    const updateAuthorDisplayName = (target: DisplayNameTarget, newName: string) => {
        const context = current.current;
        if (
            !mounted.current ||
            context.target !== target ||
            !context.authors.includes(target.author)
        )
            return;
        context.onChange(
            context.authors.map((author) =>
                author === target.author ? { ...author, display_name: newName } : author,
            ),
        );
    };

    const handleGlobalUpdate = (updatedData: AuthorProfileResult) => {
        if (!Number.isSafeInteger(updatedData.id) || updatedData.id < 1) return;
        const context = current.current;
        if (!context.authors.some((author) => author.id === updatedData.id)) return;
        context.onChange(
            context.authors.map((author) =>
                author.id === updatedData.id
                    ? {
                          ...author,
                          name: updatedData.name,
                          slug: updatedData.slug,
                          ...(author.display_name === author.name
                              ? { display_name: updatedData.name }
                              : {}),
                          photo_url: updatedData.photo_url,
                          ...(updatedData.author_type === undefined
                              ? {}
                              : { type: updatedData.author_type }),
                      }
                    : author,
            ),
        );
    };

    return (
        <div className="space-y-4">
            <div className="flex items-center justify-between">
                <h3 className="text-lg font-bold fl-text-text">
                    {__('Authors & Contributors', 'free-library')}
                </h3>
                <button
                    type="button"
                    className="text-sm fl-text-link hover:fl-text-link-hover font-medium"
                    onClick={() => setIsPickerOpen(true)}
                >
                    + {__('Add New', 'free-library')}
                </button>
            </div>

            {authors.length === 0 && (
                <button
                    type="button"
                    className="w-full fl-bg-sunken border-2 border-dashed fl-border-control-border fl-text-muted px-4 py-6 rounded text-center cursor-pointer hover:fl-bg-sunken hover:border-gray-400 transition-colors"
                    onClick={() => setIsPickerOpen(true)}
                >
                    <Icon name="plus-alt2" className="text-2xl mb-2" />
                    <p className="text-sm font-medium">
                        {__('No authors added yet. Click to add.', 'free-library')}
                    </p>
                </button>
            )}

            <div className="space-y-3">
                {authors.map((author, index) => {
                    // Stored roles are canonical snake_case (e.g. translation_editor);
                    // legacy stored labels still map back to their display option.
                    const storedRole = canonicalContributorRole(author.role);
                    const displayRole =
                        roleOptions.find((option) => option.value === storedRole)?.value ||
                        storedRole ||
                        author.role;
                    const displayName = author.display_name || author.name;
                    const isPseudonym = displayName !== author.name;

                    return (
                        <div
                            key={
                                author.id && author.id > 0
                                    ? `author-${author.id}`
                                    : `draft-${index}`
                            }
                            className="flex flex-col items-stretch gap-3 sm:flex-row sm:items-center sm:justify-between p-3 fl-bg-surface border fl-border-border rounded-lg shadow-sm hover:fl-border-control-border transition-colors group"
                        >
                            <div className="flex min-w-0 items-center gap-3 flex-grow">
                                <div className="w-10 h-10 rounded-full fl-bg-sunken border fl-border-border overflow-hidden flex-shrink-0 flex items-center justify-center">
                                    {author.photo_url ? (
                                        <img
                                            src={author.photo_url}
                                            alt={author.name}
                                            loading="lazy"
                                            decoding="async"
                                            className="w-full h-full object-cover"
                                        />
                                    ) : (
                                        <Icon name="businessman" className="fl-text-muted" />
                                    )}
                                </div>
                                <div className="min-w-0">
                                    <div className="flex items-center gap-2">
                                        <span className="min-w-0 break-words font-bold fl-text-text text-sm">
                                            {displayName}
                                        </span>
                                        <button
                                            type="button"
                                            className={`fl-text-muted hover:fl-text-link focus:outline-none transition-colors ${isPseudonym ? 'text-amber-500' : ''}`}
                                            onClick={() => openDisplayName(author)}
                                            title={__(
                                                'Change Display Name / Pseudonym',
                                                'free-library',
                                            )}
                                        >
                                            <Icon name="edit" style={{ fontSize: '14px' }} />
                                        </button>
                                    </div>
                                    <div className="text-xs fl-text-muted flex flex-wrap gap-2 items-center">
                                        {isPseudonym ? (
                                            <span
                                                className="fl-text-warning fl-bg-warning-surface px-1.5 rounded border fl-border-border"
                                                title={
                                                    __('Actual Profile:', 'free-library') +
                                                    ' ' +
                                                    author.name
                                                }
                                            >
                                                {__('Pseudonym for:', 'free-library')} {author.name}
                                            </span>
                                        ) : (
                                            <span>{__('Default Name', 'free-library')}</span>
                                        )}
                                        {author.type === 'network' && (
                                            <span
                                                className="fl-text-link flex items-center"
                                                title={author.network_user_name}
                                            >
                                                <Icon
                                                    name="admin-users"
                                                    className="mr-1"
                                                    style={{ fontSize: '10px' }}
                                                />{' '}
                                                {__('Network', 'free-library')}
                                            </span>
                                        )}
                                    </div>
                                </div>
                            </div>

                            <div className="flex flex-wrap items-center gap-3 sm:shrink-0">
                                <select
                                    value={displayRole}
                                    onChange={(e) => updateAuthorRole(index, e.target.value)}
                                    className="p-1.5 border fl-border-control-border rounded text-xs fl-bg-sunken w-32 focus:fl-ring-focus focus:fl-border-focus"
                                    aria-label={__('Select Role', 'free-library')}
                                >
                                    {roleOptions.map((option) => (
                                        <option key={option.value} value={option.value}>
                                            {option.label}
                                        </option>
                                    ))}
                                </select>

                                {author.slug && (
                                    <button
                                        type="button"
                                        className="p-1.5 fl-text-muted hover:fl-text-link hover:fl-bg-selection rounded transition-colors"
                                        onClick={() => setEditingAuthorSlug(author.slug!)}
                                        title={__('Edit Global Profile', 'free-library')}
                                    >
                                        <Icon name="edit" />
                                    </button>
                                )}

                                <button
                                    type="button"
                                    className="p-1.5 fl-text-muted hover:text-red-500 hover:fl-bg-danger-surface rounded transition-colors"
                                    onClick={() => removeAuthor(index)}
                                    title={__('Remove', 'free-library')}
                                >
                                    <Icon name="no-alt" />
                                </button>
                            </div>
                        </div>
                    );
                })}
            </div>

            <AuthorPickerModal
                selectionScope="item-contributors"
                isOpen={isPickerOpen}
                onClose={() => setIsPickerOpen(false)}
                onSelect={handleAddAuthor}
            />

            {editingAuthorSlug && (
                <EditAuthorModal
                    isOpen={!!editingAuthorSlug}
                    onClose={() => setEditingAuthorSlug(null)}
                    authorSlug={editingAuthorSlug}
                    onSuccess={handleGlobalUpdate}
                />
            )}

            {pseudonymTarget && authors.includes(pseudonymTarget.author) && (
                <EditItemAuthorNameModal
                    key={pseudonymTarget.key}
                    isOpen
                    onClose={() => closeDisplayName(pseudonymTarget)}
                    currentName={pseudonymTarget.author.display_name || pseudonymTarget.author.name}
                    canonicalName={pseudonymTarget.author.name}
                    authorId={pseudonymTarget.author.id}
                    authorSlug={pseudonymTarget.author.slug}
                    onSave={(newName) => updateAuthorDisplayName(pseudonymTarget, newName)}
                />
            )}
        </div>
    );
};

export default AuthorRepeater;
