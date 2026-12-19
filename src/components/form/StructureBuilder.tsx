import {
    isAuxiliaryEditorType,
    readEditorTypeConfiguration,
    type EditorResourceType,
    type EditorTypeConfiguration,
} from './editorTypeRegistry';
import { useId, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import RelatedMaterials, { RelatedMaterial } from './RelatedMaterials';
import DualVideoUploader from './DualVideoUploader';
import { useDraftRows, type DraftRowUpdate } from '../../hooks/useDraftRows';

// DnD Imports
import {
    DndContext,
    closestCenter,
    KeyboardSensor,
    PointerSensor,
    useSensor,
    useSensors,
    type DragEndEvent,
} from '@dnd-kit/core';
import {
    SortableContext,
    sortableKeyboardCoordinates,
    verticalListSortingStrategy,
    useSortable,
} from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import SmartFileUploader from './SmartFileUploader';
import { CustomMetadataFields, MappedMetadataFields } from './MetadataFields';
import Icon from '../Icon';
import {
    isYoutubeIdentity,
    removedVersionIds,
    replaceEditorMain,
    replaceEditorTextTracks,
    selectEditorMain,
    selectEditorTextTracks,
    selectEditorVideo,
    updateVideoVersions,
    type VideoMediaChanges,
    type EditorTextRole,
    type EditorTextTrack,
} from '../../utils/editorMedia';

const videoMediaUpdates = (material: RelatedMaterial, changes: VideoMediaChanges) => {
    if (changes.youtube_id?.trim() && !isYoutubeIdentity(changes.youtube_id)) {
        throw new Error(
            __('Enter a valid 11-character YouTube ID or clear the field.', 'free-library'),
        );
    }
    const versions = updateVideoVersions(
        material.versions || [],
        changes,
        material.language || 'und',
    );
    return {
        versions,
        delete_versions: removedVersionIds(material.savedVersionIds || [], versions),
    };
};

interface StructureBuilderProps {
    units: RelatedMaterial[];
    onChange: (units: RelatedMaterial[]) => void;
    allTypes: readonly EditorResourceType[];
    config?: EditorTypeConfiguration;
    mode?: 'course' | 'occurrence';
    visibility?: 'public' | 'private';
}

const textMediaUpdates = (
    material: RelatedMaterial,
    role: EditorTextRole,
    tracks: EditorTextTrack[],
) => {
    const versions = replaceEditorTextTracks(material.versions || [], role, tracks);
    return {
        versions,
        delete_versions: removedVersionIds(material.savedVersionIds || [], versions),
    };
};

interface OccurrenceProps {
    occurrence: RelatedMaterial;
    index: number;
    onUpdate: (occurrence: RelatedMaterial, changes: DraftRowUpdate<RelatedMaterial>) => void;
    onRemove: (occurrence: RelatedMaterial) => void;
    visibility: 'public' | 'private';
}

// --- Nested Occurrence Item ---
const OccurrenceItem = ({ occurrence, index, onUpdate, onRemove, visibility }: OccurrenceProps) => {
    const streaming = selectEditorVideo(occurrence.versions || [], 'youtube');
    const archive = selectEditorVideo(occurrence.versions || [], 'archive');
    const subtitles = selectEditorTextTracks(occurrence.versions || [], 'subtitle');
    const transcripts = selectEditorTextTracks(occurrence.versions || [], 'transcript');
    const occurrenceLabel =
        occurrence.title ||
        sprintf(
            /* translators: %d: occurrence number. */
            __('Occurrence %d', 'free-library'),
            index + 1,
        );

    return (
        <div className="p-3 fl-bg-selection border fl-border-border rounded mb-2">
            <div className="flex justify-between items-start mb-2">
                <h6 className="font-bold text-xs fl-text-link uppercase">
                    {__('Occurrence', 'free-library')} {index + 1}
                </h6>
                <button
                    type="button"
                    aria-label={sprintf(
                        /* translators: %s: occurrence title or number. */
                        __('Remove %s', 'free-library'),
                        occurrenceLabel,
                    )}
                    onClick={() => onRemove(occurrence)}
                    className="fl-text-danger hover:fl-text-danger"
                >
                    <Icon name="no-alt" />
                </button>
            </div>
            <div className="space-y-3">
                <input
                    type="text"
                    aria-label={sprintf(
                        /* translators: %s: occurrence title or number. */
                        __('Title for %s', 'free-library'),
                        occurrenceLabel,
                    )}
                    value={occurrence.title}
                    onChange={(e) => onUpdate(occurrence, { title: e.target.value })}
                    placeholder={__('Title (e.g. Morning Session / Sept 2024)', 'free-library')}
                    className="w-full p-2 text-sm border fl-border-control-border rounded"
                />
                <MappedMetadataFields
                    fields={{
                        date_display: {
                            label: __('Occurrence date', 'free-library'),
                            type: 'text',
                            marc: '',
                        },
                    }}
                    data={occurrence}
                    onChange={(change) => onUpdate(occurrence, change)}
                />
                <div className="fl-bg-surface p-2 rounded border fl-border-border">
                    <DualVideoUploader
                        title={occurrence.title}
                        currentYoutubeId={streaming?.source_value}
                        currentFileId={archive?.id}
                        currentFileName={archive?.original_filename || archive?.file_name}
                        onIdsChange={(ids) =>
                            onUpdate(occurrence, (current: RelatedMaterial) =>
                                videoMediaUpdates(current, ids),
                            )
                        }
                        subtitles={subtitles}
                        onSubtitlesChange={(tracks) =>
                            onUpdate(occurrence, (current: RelatedMaterial) =>
                                textMediaUpdates(current, 'subtitle', tracks),
                            )
                        }
                        transcripts={transcripts}
                        onTranscriptsChange={(tracks) =>
                            onUpdate(occurrence, (current: RelatedMaterial) =>
                                textMediaUpdates(current, 'transcript', tracks),
                            )
                        }
                        visibility={visibility}
                    />
                </div>
            </div>
        </div>
    );
};

interface SortableUnitProps {
    unit: RelatedMaterial;
    index: number;
    rowKey: string;
    onUpdate: (unit: RelatedMaterial, changes: DraftRowUpdate<RelatedMaterial>) => void;
    onRemove: (unit: RelatedMaterial) => void;
    config: EditorTypeConfiguration;
    resourceTypes: readonly EditorResourceType[];
    label: string;
    subUnitLabel: string;
    allTypes: readonly EditorResourceType[];
    visibility: 'public' | 'private';
}

// --- Sortable Unit Component ---
const SortableUnit = ({
    unit,
    index,
    rowKey,
    onUpdate,
    onRemove,
    config,
    resourceTypes,
    label: unitLabel,
    subUnitLabel,
    allTypes,
    visibility,
}: SortableUnitProps) => {
    const idPrefix = useId();
    const [isExpanded, setIsExpanded] = useState(true);

    // Read directly from the separated architecture arrays
    const resources = unit.auxiliary || [];
    const occurrences = unit.structure || [];
    const occurrenceRows = useDraftRows<RelatedMaterial>(occurrences, (next) =>
        onUpdate(unit, { structure: next }),
    );

    const hasOccurrences = occurrences.length > 0;

    const subtitles = selectEditorTextTracks(unit.versions || [], 'subtitle');
    const transcripts = selectEditorTextTracks(unit.versions || [], 'transcript');

    // DnD Hooks
    const { attributes, listeners, setNodeRef, transform, transition, isDragging } = useSortable({
        id: rowKey,
    });
    const style = {
        transform: CSS.Transform.toString(transform),
        transition,
        zIndex: isDragging ? 10 : 1,
    };

    // Handlers
    const updateOccurrence = (
        occurrence: RelatedMaterial,
        updates: DraftRowUpdate<RelatedMaterial>,
    ) => {
        occurrenceRows.update(occurrence, updates);
    };

    const addOccurrence = () => {
        occurrenceRows.append({
            title: '',
            type_slug: 'occurrence',
            source_type: 'media_library_id',
            source_value: '',
            structure: [],
            auxiliary: [],
            versions: [],
        });
    };

    const removeOccurrence = (occurrence: RelatedMaterial) => {
        occurrenceRows.remove(occurrence);
    };

    const updateResources = (newResources: RelatedMaterial[]) => {
        onUpdate(unit, { auxiliary: newResources });
    };

    const handleIdsChange = (ids: VideoMediaChanges) => {
        onUpdate(unit, (current: RelatedMaterial) => videoMediaUpdates(current, ids));
    };

    const streamingVersion = selectEditorVideo(unit.versions || [], 'youtube');
    const videoVersion = selectEditorVideo(unit.versions || [], 'archive');
    const unitTypeObj = allTypes.find((type) => type.slug === unit.type_slug);
    const unitConfig = unitTypeObj?.type_config || readEditorTypeConfiguration(null);
    const isVideoCapable =
        unitTypeObj?.media_type === 'video' ||
        unitConfig.media_type === 'video' ||
        config.media_type === 'video' ||
        ['occurrence', 'session', 'lesson'].includes(unit.type_slug || '');

    const mainVersion = isVideoCapable ? videoVersion : selectEditorMain(unit.versions || []);
    const currentFileId = mainVersion?.id;
    const currentFileName = mainVersion?.original_filename || mainVersion?.file_name;
    const updateDocument = (replacement?: {
        id?: number;
        source_type: 'file' | 'url';
        source_value: string;
        original_filename?: string;
    }) => {
        onUpdate(unit, (current: RelatedMaterial) => {
            const versions = replaceEditorMain(
                current.versions || [],
                replacement
                    ? {
                          ...replacement,
                          format: 'file',
                          version_role: 'main',
                          language_code: current.language || 'und',
                          is_primary: 1,
                      }
                    : undefined,
            );
            return {
                versions,
                delete_versions: removedVersionIds(current.savedVersionIds || [], versions),
            };
        });
    };

    const customFields = unitConfig.custom_fields;
    const unitFields = unitConfig.fields;

    // Determine the label for sub-units (Grandchildren)
    // Priority: 1. Name of allowed grandchild type (e.g. "Occurrences"), 2. Configured Label, 3. Default
    let resolvedSubUnitLabel = subUnitLabel || __('Occurrences', 'free-library');

    if (config.allowed_grandchild_types && config.allowed_grandchild_types.length > 0 && allTypes) {
        const gcSlug = config.allowed_grandchild_types[0];
        const gcType = allTypes.find((t) => t.slug === gcSlug);
        if (gcType) {
            // Simple pluralization for the UI heading
            resolvedSubUnitLabel = gcType.name.endsWith('s') ? gcType.name : `${gcType.name}s`;
        }
    }

    return (
        <div
            ref={setNodeRef}
            style={style}
            className={`mb-4 border rounded-lg fl-bg-surface shadow-sm transition-shadow ${isDragging ? 'shadow-lg opacity-90' : 'fl-border-border'}`}
        >
            <div className="flex items-center justify-between p-3 fl-bg-sunken border-b fl-border-border rounded-t-lg select-none">
                <div className="flex items-center gap-3 flex-grow">
                    <button
                        type="button"
                        {...attributes}
                        {...listeners}
                        aria-label={sprintf(
                            /* translators: %s: unit title. */ __('Move %s', 'free-library'),
                            unit.title || `${unitLabel} ${index + 1}`,
                        )}
                        className="touch-none cursor-move bg-transparent fl-text-muted hover:fl-text-text p-1"
                    >
                        <Icon name="menu" />
                    </button>
                    <button
                        type="button"
                        onClick={() => setIsExpanded(!isExpanded)}
                        className="flex items-center gap-2 text-left font-medium fl-text-text"
                    >
                        <Icon
                            name={isExpanded ? 'arrow-down-alt2' : 'arrow-right-alt2'}
                            className="fl-text-muted"
                        />
                        <span>
                            {unitLabel} {index + 1}:{' '}
                            {unit.title || (
                                <span className="fl-text-muted italic">
                                    {__('Untitled', 'free-library')}
                                </span>
                            )}
                        </span>
                    </button>
                </div>
                <button
                    type="button"
                    aria-label={sprintf(
                        /* translators: %s: unit title. */ __('Remove %s', 'free-library'),
                        unit.title || `${unitLabel} ${index + 1}`,
                    )}
                    className="fl-text-danger hover:fl-bg-danger-surface px-2 py-1 rounded"
                    onClick={() => onRemove(unit)}
                >
                    <Icon name="trash" />
                </button>
            </div>

            {isExpanded && (
                <div className="p-5 animate-fade-in">
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                        <div className="md:col-span-2">
                            <label
                                htmlFor={`${idPrefix}-title`}
                                className="text-xs font-bold fl-text-muted uppercase"
                            >
                                {__('Title', 'free-library')}
                            </label>
                            <input
                                id={`${idPrefix}-title`}
                                type="text"
                                value={unit.title}
                                onChange={(e) => onUpdate(unit, { title: e.target.value })}
                                className="w-full p-2 border rounded"
                            />
                        </div>
                        <MappedMetadataFields
                            compact
                            fields={unitFields}
                            data={unit}
                            onChange={(change) => onUpdate(unit, change)}
                        />
                    </div>

                    <div className="mb-4">
                        <label
                            htmlFor={`${idPrefix}-description`}
                            className="text-xs font-bold fl-text-muted uppercase"
                        >
                            {__('Description', 'free-library')}
                        </label>
                        <textarea
                            id={`${idPrefix}-description`}
                            value={unit.description || ''}
                            onChange={(e) => onUpdate(unit, { description: e.target.value })}
                            className="w-full p-2 border rounded"
                            rows={2}
                        />
                    </div>

                    {customFields.length > 0 && (
                        <div className="mb-4 p-4 fl-bg-info-surface border fl-border-border rounded">
                            <h6 className="text-xs font-bold fl-text-info uppercase mb-3">
                                {__('Additional Details', 'free-library')}
                            </h6>
                            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <CustomMetadataFields
                                    compact
                                    fields={customFields}
                                    data={unit}
                                    onChange={(change) => onUpdate(unit, change)}
                                />
                            </div>
                        </div>
                    )}

                    {/* 
                       Logic: Show Unit Uploader ONLY if there are NO occurrences. 
                       If occurrences exist, video MUST be attached to the specific occurrence.
                    */}
                    {isVideoCapable && !hasOccurrences && (
                        <div className="fl-bg-selection p-3 rounded border fl-border-border mb-4">
                            <DualVideoUploader
                                title={
                                    unit.title ||
                                    sprintf(
                                        /* translators: %d: unit number. */
                                        __('Unit %d', 'free-library'),
                                        index + 1,
                                    )
                                }
                                currentYoutubeId={streamingVersion?.source_value}
                                currentFileId={currentFileId}
                                currentFileName={currentFileName}
                                onIdsChange={handleIdsChange}
                                subtitles={subtitles}
                                onSubtitlesChange={(tracks) =>
                                    onUpdate(unit, (current: RelatedMaterial) =>
                                        textMediaUpdates(current, 'subtitle', tracks),
                                    )
                                }
                                transcripts={transcripts}
                                onTranscriptsChange={(tracks) =>
                                    onUpdate(unit, (current: RelatedMaterial) =>
                                        textMediaUpdates(current, 'transcript', tracks),
                                    )
                                }
                                visibility={visibility}
                            />
                        </div>
                    )}

                    {/* Universal File Uploader for Document Units (e.g. Issues) */}
                    {!isVideoCapable && !hasOccurrences && (
                        <div className="fl-bg-sunken p-4 rounded border fl-border-border mb-4">
                            <h6 className="font-bold text-xs fl-text-muted uppercase mb-3">
                                {__('Main File', 'free-library')}
                            </h6>
                            <SmartFileUploader
                                key={JSON.stringify([
                                    mainVersion?.id,
                                    mainVersion?.source_type,
                                    mainVersion?.source_value,
                                ])}
                                currentFilename={currentFileName}
                                onUploadComplete={(res) =>
                                    updateDocument({
                                        id: res.file_id,
                                        source_type: 'file',
                                        source_value: '',
                                        original_filename: res.original_filename,
                                    })
                                }
                                onRemove={() => updateDocument()}
                            />
                            <div className="mt-3">
                                <label
                                    htmlFor={`${idPrefix}-external-link`}
                                    className="block text-xs font-bold fl-text-muted uppercase mb-1"
                                >
                                    {__('Or External Link', 'free-library')}
                                </label>
                                <input
                                    id={`${idPrefix}-external-link`}
                                    type="url"
                                    value={
                                        mainVersion?.source_type === 'url'
                                            ? mainVersion.source_value
                                            : ''
                                    }
                                    onChange={(e) =>
                                        updateDocument(
                                            e.target.value
                                                ? {
                                                      source_type: 'url',
                                                      source_value: e.target.value,
                                                  }
                                                : undefined,
                                        )
                                    }
                                    className="w-full p-2 border fl-border-control-border rounded text-sm fl-bg-surface"
                                    placeholder="https://"
                                />
                            </div>
                        </div>
                    )}

                    {unitConfig.allowed_auxiliary_types &&
                        unitConfig.allowed_auxiliary_types.length > 0 && (
                            <div className="mt-4 mb-4 pt-4 border-t fl-border-border">
                                <div className="mb-2">
                                    <h5 className="font-bold text-xs fl-text-muted uppercase">
                                        {unitConfig.label_auxiliary ||
                                            __('Materials', 'free-library')}
                                    </h5>
                                </div>
                                <RelatedMaterials
                                    materials={resources}
                                    onChange={updateResources}
                                    availableTypes={resourceTypes.filter((t) =>
                                        unitConfig.allowed_auxiliary_types.includes(t.slug),
                                    )}
                                    allowLibraryReuse={false}
                                    defaultLanguage={unit.language || 'und'}
                                />
                            </div>
                        )}

                    {config.supports_sub_units && (
                        <div className="mt-4 mb-4 p-4 fl-bg-sunken rounded border fl-border-border">
                            <h5 className="font-bold text-sm fl-text-text uppercase mb-3 flex justify-between items-center">
                                {/* Use resolved label derived from type name */}
                                <span>{resolvedSubUnitLabel}</span>
                                <button
                                    type="button"
                                    onClick={addOccurrence}
                                    className="fl-text-link hover:underline text-xs fl-bg-surface border fl-border-border px-2 py-1 rounded"
                                >
                                    + {__('Add Occurrence', 'free-library')}
                                </button>
                            </h5>

                            {hasOccurrences ? (
                                <div className="space-y-3">
                                    {occurrences.map((occ, idx) => (
                                        <OccurrenceItem
                                            key={occurrenceRows.key(occ)}
                                            index={idx}
                                            occurrence={occ}
                                            onUpdate={updateOccurrence}
                                            onRemove={removeOccurrence}
                                            visibility={visibility}
                                        />
                                    ))}
                                </div>
                            ) : (
                                <div className="text-sm fl-text-muted italic text-center py-2">
                                    {__(
                                        'No occurrences added. Video is attached to this main session unit.',
                                        'free-library',
                                    )}
                                </div>
                            )}
                        </div>
                    )}
                </div>
            )}
        </div>
    );
};

const StructureBuilder = ({
    units,
    onChange,
    allTypes,
    config = readEditorTypeConfiguration(null),
    mode = 'course',
    visibility = 'public',
}: StructureBuilderProps) => {
    const draft = useDraftRows(units, onChange);
    // 1. Determine Allowed Types based on Configuration
    const allowedSlugs = config.allowed_child_types || [];

    const effectiveUnitTypes = allTypes.filter((t) => {
        if (allowedSlugs.length > 0) {
            return allowedSlugs.includes(t.slug);
        }
        // Fallback logic
        if (mode === 'course') return ['session', 'lesson'].includes(t.slug);
        if (mode === 'occurrence') return t.slug === 'occurrence';
        return false;
    });

    // Filter types for resources (excluding structural types)
    const resourceTypes = allTypes.filter(isAuxiliaryEditorType);

    const sensors = useSensors(
        useSensor(PointerSensor),
        useSensor(KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates }),
    );

    const handleDragEnd = ({ active, over }: DragEndEvent) => {
        if (over) draft.move(active.id, over.id);
    };

    const addUnit = (slug: string) => {
        const type = allTypes.find((t) => t.slug === slug);
        if (!type) return;

        draft.append({
            title: '',
            type_term_id: type.id,
            type_slug: slug,
            type_name: type.name,
            source_type: 'media_library_id',
            source_value: '',
            structure: [],
            auxiliary: [],
            versions: [],
        });
    };

    const removeUnit = (unit: RelatedMaterial) => {
        draft.remove(unit);
    };
    const updateUnit = (unit: RelatedMaterial, updates: DraftRowUpdate<RelatedMaterial>) => {
        draft.update(unit, updates);
    };

    return (
        <div className="space-y-6">
            <div className="flex justify-between items-center">
                <h3 className="text-xl font-bold fl-text-text">
                    {__('Structure', 'free-library')}
                </h3>
                <span className="text-xs fl-text-muted uppercase font-bold">
                    {sprintf(
                        /* translators: %s: structure display style. */
                        __('%s View', 'free-library'),
                        config.display_style || __('Default', 'free-library'),
                    )}
                </span>
            </div>

            <DndContext
                sensors={sensors}
                collisionDetection={closestCenter}
                onDragEnd={handleDragEnd}
            >
                <SortableContext
                    items={units.map((unit) => draft.key(unit))}
                    strategy={verticalListSortingStrategy}
                >
                    {units.map((unit, index) => {
                        const unitTypeObj = allTypes.find((t) => t.slug === unit.type_slug);
                        const displayLabel = unitTypeObj
                            ? unitTypeObj.name
                            : config.child_label || __('Unit', 'free-library');

                        return (
                            <SortableUnit
                                key={draft.key(unit)}
                                rowKey={draft.key(unit)}
                                index={index}
                                unit={unit}
                                onUpdate={updateUnit}
                                onRemove={removeUnit}
                                config={config}
                                resourceTypes={resourceTypes}
                                label={displayLabel}
                                subUnitLabel={config.sub_unit_label}
                                allTypes={allTypes}
                                visibility={visibility}
                            />
                        );
                    })}
                </SortableContext>
            </DndContext>

            {/* Add Buttons */}
            <div className="flex gap-3 pt-4 border-t border-dashed fl-border-control-border">
                {effectiveUnitTypes.length > 0 ? (
                    effectiveUnitTypes.map((t) => (
                        <button
                            key={t.slug}
                            type="button"
                            className="button button-secondary flex items-center gap-2"
                            onClick={() => addUnit(t.slug)}
                        >
                            <Icon name="plus" /> {__('Add', 'free-library')} {t.name}
                        </button>
                    ))
                ) : (
                    <div className="text-sm fl-text-warning fl-bg-warning-surface px-3 py-2 rounded">
                        {__(
                            'No child types configured for this container. Please edit this Type in "Manage > Item Types" to allow specific Units.',
                            'free-library',
                        )}
                    </div>
                )}
            </div>
        </div>
    );
};

export default StructureBuilder;
