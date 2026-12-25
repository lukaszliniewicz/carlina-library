import { readEditorTypeConfiguration, type EditorResourceType } from '../form/editorTypeRegistry';
import { __ } from '@wordpress/i18n';
import { useId, useLayoutEffect, useMemo, useRef } from '@wordpress/element';
import type { Dispatch, SetStateAction } from 'react';
import { useParams } from 'react-router-dom';
import ImageUploader from '../form/ImageUploader';
import FileFormats, { FileFormat } from '../form/FileFormats';
import type { FileReaderOfferContext } from '../form/useFileReaderOffer';
import StructureBuilder from '../form/StructureBuilder';
import ChildItemManager from '../form/ChildItemManager';
import RelatedMaterials, { RelatedMaterial } from '../form/RelatedMaterials';
import DualVideoUploader from '../form/DualVideoUploader';
import VersionTocEditor from '../toc/VersionTocEditor';
import { useSettings } from '../../contexts/SettingsContext';
import { isCatalogueOnlyEligible } from '../../translation/resourceTranslation';
import { useDraftRows } from '../../hooks/useDraftRows';
import { inheritDraftRow } from '../../utils/draftRowIdentity';
import {
    isYoutubeIdentity,
    selectEditorVideo,
    selectEditorTextTracks,
    replaceEditorTextTracks,
    updateVideoVersions,
    selectEditorRecommendationLink,
    updateEditorRecommendationLink,
    type EditorTextRole,
    type EditorTextTrack,
    type VideoMediaChanges,
} from '../../utils/editorMedia';

interface ContentStepDraft {
    title: string;
    description: string;
    type_term_id: string | number;
    language: string;
    visibility: string;
    is_recommendation: boolean;
    youtube_id: string;
    youtube_id_edited: boolean;
}
export interface ContentCover {
    id: number | string;
    url: string;
    path?: string;
}
interface ContentStepProps<T extends ContentStepDraft> {
    formData: T;
    setFormData: Dispatch<SetStateAction<T>>;
    thumbnail: ContentCover | undefined;
    setThumbnail: (data: ContentCover | undefined) => void;
    fileFormats: FileFormat[];
    setFileFormats: (formats: FileFormat[]) => void;
    structure: RelatedMaterial[];
    setStructure: (materials: RelatedMaterial[]) => void;
    auxiliary: RelatedMaterial[];
    setAuxiliary: (materials: RelatedMaterial[]) => void;
    types: readonly EditorResourceType[];
    relatedTypes: readonly EditorResourceType[];
    enableOccurrences: boolean;
    /** Deliberate catalogue-only intent; attaching a file clears it upstream. */
    isCatalogueOnly?: boolean;
    onCatalogueOnlyChange?: (value: boolean) => void;
    /** Saved-item context for withdrawing files from readers. */
    fileReaderOffer?: FileReaderOfferContext | undefined;
}

function ContentStep<T extends ContentStepDraft>(props: ContentStepProps<T>) {
    const fieldIdPrefix = useId();
    const linkUrlId = `${fieldIdPrefix}-link-url`;
    const youtubeId = `${fieldIdPrefix}-youtube-id`;
    const {
        formData,
        setFormData,
        thumbnail,
        setThumbnail,
        fileFormats,
        setFileFormats,
        structure,
        setStructure,
        auxiliary,
        setAuxiliary,
        types,
        relatedTypes,
        enableOccurrences,
        isCatalogueOnly = false,
        onCatalogueOnlyChange,
        fileReaderOffer,
    } = props;

    const versions = useDraftRows(fileFormats, setFileFormats);
    const subtitles = selectEditorTextTracks(fileFormats, 'subtitle');
    const transcripts = selectEditorTextTracks(fileFormats, 'transcript');
    const settings = useSettings();
    const variantPlayerEnabled = Boolean(settings?.features?.variant_player);

    const selectedTypeObj = types.find((type) => String(type.id) === String(formData.type_term_id));

    const selectedSlug = selectedTypeObj ? selectedTypeObj.slug : '';
    // Use archetype from backend, default to 'singular' if missing
    const archetype = selectedTypeObj?.logical_archetype || 'singular';
    const isContainer = archetype === 'container';

    const typeConfig = selectedTypeObj?.type_config || readEditorTypeConfiguration(null);

    const allowedAuxTypes = typeConfig?.allowed_auxiliary_types || [];

    // Legacy fallback for video detection if media_type is present, or slug check
    const selectedMediaType = selectedTypeObj ? selectedTypeObj.media_type : 'document';
    const isVideo =
        selectedMediaType === 'video' ||
        [
            'event-recording',
            'webinar',
            'event',
            'video',
            'interview',
            'documentary',
            'film',
        ].includes(selectedSlug);
    const catalogueOnlyId = `${fieldIdPrefix}-catalogue-only`;
    const catalogueOnlyEligible =
        !enableOccurrences &&
        isCatalogueOnlyEligible({
            logicalArchetype: archetype,
            mediaType: selectedMediaType,
            isVideo,
            isRecommendation: formData.is_recommendation,
        });

    // Determine Child Mode
    const childTypeSlug = typeConfig?.allowed_child_types?.[0];
    const childTypeObj = types.find((t) => t.slug === childTypeSlug);
    const isStandaloneUnit = childTypeObj?.type_config.unit_mode === 'standalone';
    const { id } = useParams();
    const scopeKey = JSON.stringify([
        id || '',
        String(formData.type_term_id),
        formData.is_recommendation,
        enableOccurrences,
    ]);
    const scope = useMemo(() => ({ key: scopeKey }), [scopeKey]);
    const committed = useRef<{ scope: typeof scope; data: T } | null>(null);
    useLayoutEffect(() => {
        const owner = { scope, data: formData };
        committed.current = owner;
        return () => {
            if (committed.current === owner) committed.current = null;
        };
    }, [scope, formData]);
    const ownsScope = () => committed.current?.scope === scope;
    const changeVersions = (apply: (rows: FileFormat[]) => FileFormat[]) =>
        ownsScope() && versions.change(apply);
    const changeCover = (cover: ContentCover | undefined) => {
        if (ownsScope()) setThumbnail(cover);
    };
    const changeAuxiliary = (rows: RelatedMaterial[]) => {
        if (ownsScope()) setAuxiliary(rows);
    };
    const changeStructure = (rows: RelatedMaterial[]) => {
        if (ownsScope()) setStructure(rows);
    };
    const changeYoutube = (value: string) => {
        if (!ownsScope()) return;
        setFormData((draft) =>
            ownsScope() &&
            String(draft.type_term_id) === String(formData.type_term_id) &&
            draft.is_recommendation === formData.is_recommendation
                ? {
                      ...draft,
                      youtube_id: value,
                      youtube_id_edited: Boolean(value.trim()) && !isYoutubeIdentity(value),
                  }
                : draft,
        );
    };
    const updateAuxiliaryVersions = (role: EditorTextRole, tracks: EditorTextTrack[]) => {
        changeVersions((rows) => replaceEditorTextTracks(rows, role, tracks));
    };
    const recommendationLink = selectEditorRecommendationLink(fileFormats);

    // --- Dual Video Handler for Main Item ---

    const streamingVersion = selectEditorVideo(fileFormats, 'youtube');
    const archiveVersion = selectEditorVideo(fileFormats, 'archive');

    const handleDualVideoComplete = (ids: VideoMediaChanges) => {
        const owner = committed.current;
        if (owner?.scope !== scope) return;
        changeVersions((rows) => updateVideoVersions(rows, ids, owner.data.language || 'und'));
        if (ids.youtube_id !== undefined) changeYoutube(ids.youtube_id);
    };

    return (
        <div key={scope.key} className="space-y-8">
            <h3 className="text-xl font-bold">{__('Media & Content', 'free-library')}</h3>

            {/* Cover Image */}
            <div>
                <div className="block font-bold mb-1">{__('Cover Image', 'free-library')}</div>
                <ImageUploader
                    imageUrl={thumbnail?.url}
                    onSelect={(attachmentId, url) => changeCover({ id: attachmentId, url })}
                    onRemove={() => changeCover(undefined)}
                />
            </div>

            {/* Main Content Area */}
            {formData.is_recommendation ? (
                <div className="fl-bg-selection p-5 rounded border fl-border-border">
                    <h4 className="font-bold fl-text-link mb-4">
                        {__('External Link', 'free-library')}
                    </h4>
                    <p className="text-sm fl-text-link mb-4">
                        {__(
                            'Since this is a recommendation, please provide the direct link to the resource.',
                            'free-library',
                        )}
                    </p>
                    <label htmlFor={linkUrlId} className="block font-bold mb-1">
                        {__('Link URL', 'free-library')} <span className="fl-text-danger">*</span>
                    </label>
                    <input
                        id={linkUrlId}
                        type="url"
                        value={recommendationLink?.source_value ?? ''}
                        onChange={(e) => {
                            const value = e.target.value;
                            const owner = committed.current;
                            if (owner?.scope !== scope) return;
                            changeVersions((rows) =>
                                updateEditorRecommendationLink(rows, value, owner.data.language),
                            );
                        }}
                        className="w-full p-2 border rounded"
                        placeholder="https://..."
                    />
                </div>
            ) : (
                <>
                    {isContainer ? (
                        <div className="space-y-8">
                            {/* 1. Global Materials (Readers, Syllabus, etc) */}
                            {allowedAuxTypes.length > 0 && (
                                <div>
                                    <h4 className="font-bold fl-text-text mb-2">
                                        {typeConfig?.label_auxiliary ||
                                            __('Shared Materials', 'free-library')}
                                    </h4>
                                    <RelatedMaterials
                                        materials={auxiliary}
                                        onChange={changeAuxiliary}
                                        availableTypes={relatedTypes}
                                        allowedTypeSlugs={allowedAuxTypes}
                                        defaultLanguage={formData.language || 'und'}
                                    />
                                </div>
                            )}

                            {/* 2. Structure (Sessions/Lessons/Issues) */}
                            <div className="border-t pt-6">
                                {isStandaloneUnit && childTypeObj ? (
                                    <ChildItemManager
                                        parentId={Number(id) || 0}
                                        childType={childTypeObj}
                                    />
                                ) : (
                                    <StructureBuilder
                                        units={structure}
                                        onChange={changeStructure}
                                        allTypes={types}
                                        config={typeConfig}
                                        mode="course"
                                        visibility={
                                            formData.visibility === 'private' ? 'private' : 'public'
                                        }
                                    />
                                )}
                            </div>
                        </div>
                    ) : (
                        <>
                            {enableOccurrences ? (
                                <div className="mt-4">
                                    <StructureBuilder
                                        units={structure}
                                        onChange={changeStructure}
                                        allTypes={types}
                                        mode="occurrence"
                                        visibility={
                                            formData.visibility === 'private' ? 'private' : 'public'
                                        }
                                    />
                                </div>
                            ) : /* Single Item Content (MediaManager Logic) */
                            isVideo ? (
                                <div className="space-y-6">
                                    <DualVideoUploader
                                        title={formData.title}
                                        description={formData.description}
                                        currentYoutubeId={streamingVersion?.source_value}
                                        currentFileId={archiveVersion?.id}
                                        currentFileName={
                                            archiveVersion?.file_name ||
                                            archiveVersion?.original_filename
                                        }
                                        currentFileOrigin={archiveVersion?.origin}
                                        onIdsChange={handleDualVideoComplete}
                                        subtitles={subtitles}
                                        onSubtitlesChange={(newSubs) =>
                                            updateAuxiliaryVersions('subtitle', newSubs)
                                        }
                                        transcripts={transcripts}
                                        onTranscriptsChange={(newTrans) =>
                                            updateAuxiliaryVersions('transcript', newTrans)
                                        }
                                        visibility={
                                            formData.visibility === 'private' ? 'private' : 'public'
                                        }
                                    />

                                    {variantPlayerEnabled && (
                                        <div className="rounded border fl-border-border fl-bg-info-surface p-4">
                                            <FileFormats
                                                videoVariantsOnly
                                                readerOffer={fileReaderOffer}
                                                formats={fileFormats.filter(
                                                    (format) => format.version_role === 'dub',
                                                )}
                                                onChange={(variants) =>
                                                    changeVersions((current) => [
                                                        ...current.filter(
                                                            (format) =>
                                                                format.version_role !== 'dub',
                                                        ),
                                                        ...variants.map((variant) =>
                                                            inheritDraftRow(variant, {
                                                                ...variant,
                                                                version_role: 'dub' as const,
                                                            }),
                                                        ),
                                                    ])
                                                }
                                            />
                                        </div>
                                    )}

                                    {/* Fallback/Manual ID Entry */}
                                    <div className="p-4 fl-bg-sunken rounded border fl-border-border">
                                        <label
                                            htmlFor={youtubeId}
                                            className="block font-bold text-sm mb-1"
                                        >
                                            {__('Manual YouTube ID (Optional)', 'free-library')}
                                        </label>
                                        <input
                                            id={youtubeId}
                                            type="text"
                                            value={
                                                formData.youtube_id_edited
                                                    ? formData.youtube_id
                                                    : streamingVersion?.source_value || ''
                                            }
                                            onChange={(e) => {
                                                const value = e.target.value;
                                                const valid =
                                                    !value.trim() || isYoutubeIdentity(value);
                                                changeYoutube(value);
                                                if (valid)
                                                    changeVersions((rows) =>
                                                        updateVideoVersions(
                                                            rows,
                                                            { youtube_id: value },
                                                            committed.current?.data.language ||
                                                                'und',
                                                        ),
                                                    );
                                            }}
                                            className="w-full p-2 border rounded"
                                            placeholder="e.g. dQw4w9WgXcQ"
                                        />
                                    </div>
                                </div>
                            ) : (
                                <div>
                                    {catalogueOnlyEligible && onCatalogueOnlyChange && (
                                        <div className="mb-4 rounded-lg border fl-border-control-border fl-bg-surface p-4">
                                            <label
                                                htmlFor={catalogueOnlyId}
                                                className="flex cursor-pointer items-center gap-2"
                                            >
                                                <input
                                                    id={catalogueOnlyId}
                                                    type="checkbox"
                                                    checked={Boolean(isCatalogueOnly)}
                                                    onChange={(event) =>
                                                        ownsScope() &&
                                                        onCatalogueOnlyChange(event.target.checked)
                                                    }
                                                />
                                                <strong className="text-sm fl-text-text">
                                                    {__(
                                                        'Catalogue record only: no file or external copy attached',
                                                        'free-library',
                                                    )}
                                                </strong>
                                            </label>
                                            <p className="mt-1 pl-6 text-xs fl-text-muted">
                                                {__(
                                                    'This record has no attached copy. Separately catalogued parts may have their own files. Attaching a file later clears this choice.',
                                                    'free-library',
                                                )}
                                            </p>
                                        </div>
                                    )}
                                    <div className="fl-bg-sunken p-5 rounded border fl-border-border">
                                        <FileFormats
                                            formats={fileFormats}
                                            onChange={(next) => {
                                                changeVersions(() => next);
                                            }}
                                            onCoverSelect={changeCover}
                                            allowTranslatedDocumentRole={false}
                                            translationSourceItemId={Number(id) || 0}
                                            readerOffer={fileReaderOffer}
                                        />
                                    </div>
                                    <VersionTocEditor versions={fileFormats} />
                                </div>
                            )}
                        </>
                    )}
                </>
            )}

            {/* Additional Materials & Translations */}
            {!isContainer &&
                typeConfig.display_style === 'parts' &&
                !formData.is_recommendation && (
                    <section
                        className="space-y-3 border-t fl-border-border pt-6"
                        aria-label={__('Book parts', 'free-library')}
                    >
                        <h4 className="font-bold fl-text-text">
                            {__('Separately catalogued parts', 'free-library')}
                        </h4>
                        <p className="text-sm fl-text-muted">
                            {__(
                                'For a combined scan, mark published parts in its table of contents after saving. Add separate records only when parts need their own descriptions or copies. A parent without its own file can be saved as catalogue-only.',
                                'free-library',
                            )}
                        </p>
                        {childTypeObj ? (
                            <ChildItemManager parentId={Number(id) || 0} childType={childTypeObj} />
                        ) : (
                            <p className="text-sm fl-text-muted">
                                {__(
                                    'To add part records, first select an allowed part type in Management → Types.',
                                    'free-library',
                                )}
                            </p>
                        )}
                    </section>
                )}

            {!isContainer &&
                allowedAuxTypes.length > 0 &&
                !formData.is_recommendation &&
                !enableOccurrences && (
                    <>
                        <div className="mt-8 border-t pt-6">
                            <h4 className="font-bold fl-text-text mb-2">
                                {typeConfig?.label_auxiliary ||
                                    __('Materials & Downloads', 'free-library')}
                            </h4>
                            <RelatedMaterials
                                materials={auxiliary}
                                onChange={changeAuxiliary}
                                availableTypes={relatedTypes}
                                allowedTypeSlugs={allowedAuxTypes}
                                defaultLanguage={formData.language || 'und'}
                            />
                        </div>
                    </>
                )}
        </div>
    );
}

export default ContentStep;
