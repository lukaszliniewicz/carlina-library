import type { EditorResourceType } from './editorTypeRegistry';
import type { EditorMetadataDraft } from './editorMetadataDraft';
import type { Author } from './AuthorRepeater';
import { useId } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Link } from 'react-router-dom';
import type { FileFormat } from './FileFormats';
import {
    isLegacyTranslatedDocumentVersion,
    supportsIndependentTranslation,
} from '../../translation/resourceTranslation';
import SmartFileUploader from './SmartFileUploader';
import ItemAutocomplete from './ItemAutocomplete';
import LanguagePicker from './LanguagePicker';
import { useSettings } from '../../contexts/SettingsContext';
import Icon from '../Icon';
import { removedVersionIds, replaceEditorMain, selectEditorMain } from '../../utils/editorMedia';
import { useDraftRows } from '../../hooks/useDraftRows';

export interface RelatedMaterial extends EditorMetadataDraft {
    id?: number;
    title: string;
    status?: string;
    description?: string;
    type_term_id?: number;
    type_slug?: string;
    type_name?: string;
    source_type: string;
    source_value: string;
    file_id?: number | undefined;
    file_url?: string;
    file_name?: string;
    original_filename?: string;
    is_encrypted?: boolean;
    language?: string;
    authors?: Author[];
    versions?: FileFormat[];
    structure?: RelatedMaterial[];
    auxiliary?: RelatedMaterial[];
    youtube_id?: string;
    delete_versions?: number[];
    /** Item-owned IDs captured on load; staged uploads are not deletion targets. */
    savedVersionIds?: number[];
}

interface RelatedMaterialsProps {
    materials: RelatedMaterial[];
    onChange: (materials: RelatedMaterial[]) => void;
    availableTypes: readonly EditorResourceType[];
    allowedTypeSlugs?: readonly string[];
    /** Nested unit materials cannot add root-only reused-item references. */
    allowLibraryReuse?: boolean;
    /** Parent item or unit language for new rows; `und` when unknown. */
    defaultLanguage?: string | undefined;
}

const RelatedMaterials = ({
    materials,
    onChange,
    availableTypes,
    allowedTypeSlugs,
    allowLibraryReuse = true,
    defaultLanguage = 'und',
}: RelatedMaterialsProps) => {
    const idPrefix = useId();
    const draft = useDraftRows(materials, onChange);
    const settings = useSettings();
    const globalEncryptionEnabled = !!settings?.encryption_enabled_globally;

    const effectiveTypes =
        allowedTypeSlugs && allowedTypeSlugs.length > 0
            ? availableTypes.filter((t) => allowedTypeSlugs.includes(t.slug))
            : availableTypes;

    const isFileSource = (sourceType: string | undefined) =>
        sourceType === 'file' || sourceType === 'local_file';

    const updateMaterial = (row: RelatedMaterial, patch: Partial<RelatedMaterial>) => {
        draft.update(row, (current) => {
            const updates = { ...patch };

            if (updates.source_type === 'google_drive' && current.is_encrypted === undefined) {
                updates.is_encrypted = globalEncryptionEnabled;
            }

            if (
                updates.source_type ||
                updates.source_value !== undefined ||
                updates.is_encrypted !== undefined ||
                updates.file_id !== undefined
            ) {
                const merged = { ...current, ...updates };
                if (merged.source_type !== 'library_item') {
                    const currentVersion = selectEditorMain(current.versions || []);
                    const sourceChanged =
                        updates.source_type !== undefined &&
                        updates.source_type !== current.source_type &&
                        !(isFileSource(updates.source_type) && isFileSource(current.source_type));
                    const fileId =
                        updates.file_id !== undefined
                            ? updates.file_id
                            : sourceChanged || merged.source_type === 'url'
                              ? undefined
                              : merged.file_id;
                    const hasSource = Boolean(fileId || merged.source_value);
                    const replacement = hasSource
                        ? {
                              format: 'file',
                              file_type: 'Main',
                              id: fileId,
                              source_type: merged.source_type,
                              source_value: merged.source_value,
                              original_filename: merged.file_name,
                              is_encrypted: merged.is_encrypted ? 1 : 0,
                              is_primary: 1,
                              version_role: 'main' as const,
                              language_code: merged.language || 'und',
                          }
                        : undefined;
                    // A URL source change is a new identity, never an edit to the old ID.
                    if (
                        replacement &&
                        !sourceChanged &&
                        updates.source_value === undefined &&
                        !updates.file_id
                    )
                        replacement.id = currentVersion?.id;
                    updates.versions = replaceEditorMain(current.versions || [], replacement);
                    updates.delete_versions = removedVersionIds(
                        current.savedVersionIds || [],
                        updates.versions,
                    );
                    if (sourceChanged) updates.file_id = undefined;
                }
            }

            return updates;
        });
    };

    const addMaterial = () => {
        const defaultSource = 'file';
        const defaultType = effectiveTypes.length > 0 ? effectiveTypes[0] : null;

        const newMat: RelatedMaterial = {
            title: '',
            source_type: defaultSource,
            source_value: '',
            ...(defaultType ? { type_term_id: defaultType.id, type_slug: defaultType.slug } : {}),
            language: defaultLanguage.trim() || 'und',
            is_encrypted: globalEncryptionEnabled,
            versions: [],
        };

        draft.append(newMat);
    };

    const removeMaterial = (row: RelatedMaterial) => draft.remove(row);

    const inputClass =
        'w-full h-10 px-3 border fl-border-control-border rounded text-sm fl-bg-surface focus:fl-ring-focus focus:fl-border-focus box-border';
    const labelClass = 'block text-xs font-medium fl-text-muted uppercase mb-1';

    return (
        <div className="space-y-4">
            {materials.map((material, index) => {
                const isReuse = material.source_type === 'library_item';
                const type = availableTypes.find(
                    (candidate) => candidate.id === Number(material.type_term_id),
                );
                const independentTranslation = supportsIndependentTranslation(type?.media_type);
                const legacyFiles = (material.versions || []).filter(
                    isLegacyTranslatedDocumentVersion,
                );

                return (
                    <div
                        key={draft.key(material)}
                        className="p-4 border fl-border-border rounded-lg fl-bg-sunken relative hover:fl-border-control-border transition-colors"
                    >
                        {/* Header Row */}
                        <div className="flex justify-between items-center mb-3 pb-2 border-b fl-border-border">
                            <h4 className="font-bold text-sm fl-text-text flex items-center gap-2">
                                <Icon
                                    name={isReuse ? 'admin-links' : 'media-document'}
                                    className="fl-text-muted"
                                />
                                {isReuse
                                    ? __('Linked Item', 'free-library')
                                    : `${__('Material', 'free-library')} ${index + 1}`}
                            </h4>
                            <div className="flex gap-2">
                                {!isReuse && independentTranslation && Number(material.id) > 0 && (
                                    <Link
                                        to={`/add-item?translation_of=${material.id}`}
                                        className="text-xs fl-text-link hover:fl-text-link-hover flex items-center px-2 py-1 rounded hover:fl-bg-selection transition-colors"
                                    >
                                        <Icon name="translation" className="mr-1" />{' '}
                                        {__('Create translated edition', 'free-library')}
                                    </Link>
                                )}
                                <button
                                    type="button"
                                    className="fl-text-danger hover:fl-text-danger px-2"
                                    onClick={() => removeMaterial(material)}
                                    title={__('Remove', 'free-library')}
                                >
                                    <Icon name="trash" />
                                </button>
                            </div>
                        </div>

                        {/* Top Row: Type, Language, Source Selector */}
                        <div className="grid grid-cols-1 md:grid-cols-12 gap-3 mb-3 items-end">
                            {/* Type */}
                            <div className="md:col-span-4">
                                <label htmlFor={`${idPrefix}-type-${index}`} className={labelClass}>
                                    {__('Type', 'free-library')}
                                </label>
                                <select
                                    id={`${idPrefix}-type-${index}`}
                                    value={material.type_term_id || ''}
                                    disabled={isReuse}
                                    onChange={(e) => {
                                        const termId = e.target.value;
                                        const typeObj = availableTypes.find(
                                            (t) => String(t.id) === termId,
                                        );
                                        if (typeObj)
                                            updateMaterial(material, {
                                                type_term_id: typeObj.id,
                                                type_slug: typeObj.slug,
                                            });
                                    }}
                                    className={inputClass}
                                >
                                    <option value="">{__('Select Type...', 'free-library')}</option>
                                    {effectiveTypes.map((t) => (
                                        <option key={t.id} value={t.id}>
                                            {t.name}
                                        </option>
                                    ))}
                                </select>
                            </div>

                            {/* Language */}
                            <div className="md:col-span-3">
                                <span className={labelClass}>{__('Language', 'free-library')}</span>
                                <LanguagePicker
                                    value={material.language || 'en'}
                                    onChange={(val) => updateMaterial(material, { language: val })}
                                    className=""
                                />
                            </div>

                            {/* Source Method */}
                            {material.source_type !== 'source_object' && (
                                <div className="md:col-span-5">
                                    <label
                                        htmlFor={`${idPrefix}-source-${index}`}
                                        className={labelClass}
                                    >
                                        {__('Source', 'free-library')}
                                    </label>
                                    <select
                                        id={`${idPrefix}-source-${index}`}
                                        value={
                                            material.source_type === 'url'
                                                ? 'url'
                                                : material.source_type === 'library_item'
                                                  ? 'library_item'
                                                  : 'file'
                                        }
                                        onChange={(e) =>
                                            updateMaterial(material, {
                                                source_type: e.target.value,
                                                source_value: '',
                                            })
                                        }
                                        className={inputClass}
                                    >
                                        <option value="file">
                                            {__('File Upload', 'free-library')}
                                        </option>
                                        <option value="url">
                                            {__('External Link', 'free-library')}
                                        </option>
                                        {allowLibraryReuse && (
                                            <option value="library_item">
                                                {__('Reuse Existing Item', 'free-library')}
                                            </option>
                                        )}
                                    </select>
                                </div>
                            )}
                        </div>

                        {/* File / Source Input */}
                        <div className="mb-4 fl-bg-surface p-3 border fl-border-border rounded-md">
                            {isReuse ? (
                                <div>
                                    <span className={labelClass}>
                                        {__('Search Existing Item', 'free-library')}
                                    </span>
                                    {material.source_value ? (
                                        <div className="flex items-center justify-between fl-bg-selection border fl-border-border p-2 rounded text-sm fl-text-link">
                                            <span className="flex items-center truncate">
                                                <Icon name="paperclip" className="mr-2" />
                                                <span className="font-medium">
                                                    {material.title}
                                                </span>
                                                <span className="text-xs fl-text-link ml-2 opacity-75">
                                                    (ID: {material.source_value})
                                                </span>
                                            </span>
                                            <button
                                                type="button"
                                                aria-label={sprintf(
                                                    /* translators: %s: linked item title or ID. */
                                                    __('Clear linked item %s', 'free-library'),
                                                    material.title || material.source_value,
                                                )}
                                                onClick={() =>
                                                    updateMaterial(material, {
                                                        source_value: '',
                                                        title: '',
                                                    })
                                                }
                                                className="fl-text-danger hover:fl-text-danger ml-3"
                                            >
                                                <Icon name="no-alt" />
                                            </button>
                                        </div>
                                    ) : (
                                        <ItemAutocomplete
                                            targetKey={draft.key(material)}
                                            placeholder={__(
                                                'Type title to search auxiliary items...',
                                                'free-library',
                                            )}
                                            onSelect={(item) => {
                                                const current = draft.current(material);
                                                if (
                                                    !current ||
                                                    current.source_type !== 'library_item' ||
                                                    current.source_value
                                                )
                                                    return;
                                                updateMaterial(current, {
                                                    source_value: String(item.id),
                                                    title: item.title,
                                                });
                                            }}
                                        />
                                    )}
                                </div>
                            ) : (
                                <div>
                                    <div className="flex justify-between mb-1">
                                        {material.source_type === 'url' ? (
                                            <label
                                                htmlFor={`${idPrefix}-source-value-${index}`}
                                                className={labelClass}
                                            >
                                                {__('File / URL', 'free-library')}
                                            </label>
                                        ) : (
                                            <span className={labelClass}>
                                                {__('File / URL', 'free-library')}
                                            </span>
                                        )}
                                        {/* Encryption Checkbox for Google Drive */}
                                        {material.source_type === 'google_drive' && (
                                            <label
                                                htmlFor={`${idPrefix}-encrypt-${index}`}
                                                className="flex items-center text-xs fl-text-muted cursor-pointer"
                                            >
                                                <input
                                                    id={`${idPrefix}-encrypt-${index}`}
                                                    type="checkbox"
                                                    checked={!!material.is_encrypted}
                                                    onChange={(e) =>
                                                        updateMaterial(material, {
                                                            is_encrypted: e.target.checked,
                                                        })
                                                    }
                                                    className="mr-1.5 rounded fl-border-control-border fl-text-link focus:fl-ring-focus"
                                                />
                                                {__('Encrypt Link', 'free-library')}
                                            </label>
                                        )}
                                    </div>

                                    {material.source_type === 'file' ||
                                    material.source_type === 'local_file' ||
                                    material.source_type === 'media_library_id' ||
                                    material.source_type === 'google_drive' ? (
                                        <SmartFileUploader
                                            key={JSON.stringify([
                                                material.file_id,
                                                material.source_type,
                                                material.source_value,
                                            ])}
                                            currentFilename={
                                                material.file_name || material.original_filename
                                            }
                                            onUploadComplete={(res) =>
                                                updateMaterial(material, {
                                                    file_id: res.file_id,
                                                    source_type: 'file',
                                                    source_value: '',
                                                    file_name: res.original_filename,
                                                })
                                            }
                                            onRemove={() =>
                                                updateMaterial(material, {
                                                    file_id: undefined,
                                                    source_value: '',
                                                    file_name: '',
                                                    versions: [],
                                                })
                                            }
                                        />
                                    ) : material.source_type === 'source_object' ? (
                                        <p className="text-sm fl-text-muted">
                                            {selectEditorMain(material.versions || [])?.file_gone
                                                ? __(
                                                      'The file is gone. Remove this material, or add it again with another file.',
                                                      'free-library',
                                                  )
                                                : __(
                                                      'The Library reads this file from a source.',
                                                      'free-library',
                                                  )}
                                        </p>
                                    ) : material.source_type === 'url' ? (
                                        <input
                                            id={`${idPrefix}-source-value-${index}`}
                                            type="url"
                                            value={material.source_value}
                                            onChange={(e) =>
                                                updateMaterial(material, {
                                                    source_value: e.target.value,
                                                })
                                            }
                                            placeholder="https://"
                                            className={inputClass}
                                        />
                                    ) : null}
                                </div>
                            )}
                        </div>

                        {/* Title & Desc (Hidden for Reuse) */}
                        {!isReuse && (
                            <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                                <div>
                                    <label
                                        htmlFor={`${idPrefix}-display-title-${index}`}
                                        className={labelClass}
                                    >
                                        {__('Display Title', 'free-library')}
                                    </label>
                                    <input
                                        id={`${idPrefix}-display-title-${index}`}
                                        type="text"
                                        value={material.title}
                                        onChange={(e) =>
                                            updateMaterial(material, { title: e.target.value })
                                        }
                                        className={inputClass}
                                        placeholder={__('e.g. Workshop Handout', 'free-library')}
                                    />
                                </div>
                                <div>
                                    <label
                                        htmlFor={`${idPrefix}-description-${index}`}
                                        className={labelClass}
                                    >
                                        {__('Description', 'free-library')}
                                    </label>
                                    <input
                                        id={`${idPrefix}-description-${index}`}
                                        type="text"
                                        value={material.description || ''}
                                        onChange={(e) =>
                                            updateMaterial(material, {
                                                description: e.target.value,
                                            })
                                        }
                                        className={inputClass}
                                        placeholder={__('Optional summary', 'free-library')}
                                    />
                                </div>
                            </div>
                        )}

                        {/* Translations Nested List */}
                        {!isReuse && independentTranslation && !(Number(material.id) > 0) && (
                            <p className="mt-3 text-xs fl-text-muted">
                                {__(
                                    'Save this material before creating a translated edition.',
                                    'free-library',
                                )}
                            </p>
                        )}
                        {legacyFiles.length > 0 && (
                            <div className="mt-4 pt-3 border-t fl-border-border">
                                <h6 className="text-xs font-bold fl-text-muted mb-2">
                                    {__('Translated files kept for review', 'free-library')}
                                </h6>
                                <ul className="space-y-1 text-xs fl-text-muted">
                                    {legacyFiles.map((version) => (
                                        <li key={version.id}>
                                            {version.original_filename ||
                                                version.file_name ||
                                                __('Translated file', 'free-library')}
                                            {' — '}
                                            {version.language_code || 'und'}
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                    </div>
                );
            })}

            <button
                type="button"
                className="button button-secondary w-full h-10 flex items-center justify-center gap-2 border-dashed fl-text-muted hover:fl-text-link hover:fl-border-control-border"
                onClick={addMaterial}
            >
                <Icon name="plus-alt2" /> {__('Add Auxiliary Material', 'free-library')}
            </button>
        </div>
    );
};

export default RelatedMaterials;
