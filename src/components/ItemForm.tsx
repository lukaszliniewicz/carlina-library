import { type EditorResourceType, isAuxiliaryEditorType } from './form/editorTypeRegistry';
import { useState, useEffect, useLayoutEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useNavigate, useParams, useSearchParams } from 'react-router-dom';
import useAuth from '../hooks/useAuth';
import { useSettings } from '../contexts/SettingsContext';
import { recommendationsAreUsed } from '../utils/recommendationsUse';
import { useNotifications } from '../contexts/NotificationsContext';
import BookSearchModal from './modals/BookSearchModal';
import type { BookPrefill } from './modals/bookSearchResults';
import { readEditorRootMetadata } from './form/editorRootMetadata';
import { readEditorItemEnvelope } from './form/editorItemEnvelope';
import { readEditorAuthors } from './form/editorAuthors';
import { readEditorCover, readEditorVersions } from './form/editorMediaResponse';
import { readEditorMaterials } from './form/editorTreeResponse';
import ArticleSearchModal from './modals/ArticleSearchModal';
import { articleCitationHtml, type ArticleMetadata } from './modals/articleSearchResults';
import { Author } from './form/AuthorRepeater';
import { RelatedMaterial } from './form/RelatedMaterials';
import { FileFormat } from './form/FileFormats';
import { DetailsOriginNote } from './form/OriginNotes';
import { readOrigin } from './form/origins';
import AIModeModal from './modals/AIModeModal';
import type { ConfiguredAIImport } from './modals/aiImportData';
import { readCategoryRegistry } from '../utils/categoryRegistry';

// Wizard Steps
import WizardProgress from './wizard/WizardProgress';
import TypeStep from './wizard/TypeStep';
import DetailsStep from './wizard/DetailsStep';
import ContentStep, { type ContentCover } from './wizard/ContentStep';
import type { CopiedFile } from './form/useCopyIntoLibrary';
import type { PublishedEdition, ReaderOfferCommit } from './form/useFileReaderOffer';
import TaxonomyStep from './wizard/TaxonomyStep';
import ReviewStep from './wizard/ReviewStep';
import OwnAudience from './form/OwnAudience';
import { readChoices, type Audience, type AudiencePerson } from './sharing/audience';
import Icon from './Icon';
import ItemLocalizationPanel from './form/ItemLocalizationPanel';
import TranslationBibliographyPanel from './translation/TranslationBibliographyPanel';
import {
    canonicalContributorRole,
    hasActualFileContent,
    mergeBibliographyIntoExtraData,
} from '../translation/resourceTranslation';
import { useEditorInitialRead } from './form/useEditorInitialRead';
import { readTranslationPrefill } from './form/translationPrefill';
import {
    isYoutubeIdentity,
    adoptEditorCopy,
    adoptPublishedEdition,
    markEditorReaderWithdrawal,
    updateEditorImportedLink,
    updateEditorRecommendationLink,
    versionIds,
} from '../utils/editorMedia';
import { useEpubImport } from './form/useEpubImport';
import { itemSaveRecoveryMessage, useItemSave, type ItemFormState } from './form/useItemSave';
import IssueSaved, { type SavedIssue } from './form/issue/IssueSaved';
import { NotTakenOver } from './form/issue/IssueFields';
import { useIssue } from './form/issue/useIssue';
import { isTocVersion } from './toc/types';
import { useEditorLeaveGuard } from './form/useEditorLeaveGuard';

const EDITOR_TITLE_SEPARATORS = [' – ', ' — ', ' | '];

/**
 * Read the trailing site suffix (with its separator) after the last occurring
 * separator, so only the leading label is ever replaced.
 */
const readEditorTitleSuffix = (title: string): string | null => {
    let index = -1;
    for (const separator of EDITOR_TITLE_SEPARATORS) {
        const candidate = title.lastIndexOf(separator);
        if (
            candidate > 0 &&
            candidate > index &&
            title.slice(candidate + separator.length).trim()
        ) {
            index = candidate;
        }
    }
    return index < 0 ? null : title.slice(index);
};

const editorStepLabel = (index: number): string =>
    [
        __('Type', 'free-library'),
        __('Details', 'free-library'),
        __('Content', 'free-library'),
        __('Classify', 'free-library'),
        __('Review', 'free-library'),
    ][index] ?? '';

/** An address can name the step where something is to be put right: `/edit-item/5?step=content`. */
const askedStep = (name: string | null, untyped: boolean): number => {
    if (name === 'type' && untyped) return 0;
    return name === 'content' ? 2 : 1;
};

const deepActiveElement = (root: Document | ShadowRoot): Element | null => {
    let active: Element | null = root.activeElement ?? null;
    while (active instanceof HTMLElement && active.shadowRoot?.activeElement) {
        active = active.shadowRoot.activeElement;
    }
    return active;
};

/** Whether focus currently sits inside an open modal dialog, in any shadow root. */
const focusIsInOpenDialog = (): boolean => {
    if (typeof document === 'undefined') return false;
    let node: Element | null = deepActiveElement(document);
    while (node) {
        if (node.closest('[aria-modal="true"]')) return true;
        const root = node.getRootNode();
        node = typeof ShadowRoot !== 'undefined' && root instanceof ShadowRoot ? root.host : null;
    }
    return false;
};

const ItemFormEditor = ({ onRetry }: { onRetry: () => void }) => {
    const settings = useSettings();
    const usesRecommendations = recommendationsAreUsed(settings);
    const { id } = useParams();
    const [searchParams] = useSearchParams();
    const navigate = useNavigate();
    const { isLoggedIn } = useAuth();
    const { notify, confirm } = useNotifications();
    const isEditMode = !!id;
    // translation_of is a creation hint, never permission to rewrite an existing item.
    const translationOf = isEditMode ? null : searchParams.get('translation_of');

    // 1. Get URL Params
    const typeSlugParam = searchParams.get('type');
    const parentIdParam = searchParams.get('parent_id');
    // Read once the item is there. Another value must not load the form again over what was typed.
    const stepParam = useRef<string | null>(null);
    useLayoutEffect(() => {
        stepParam.current = searchParams.get('step');
    }, [searchParams]);

    // Group Library Injection Params
    const targetCollectionId = searchParams.get('collection_id');
    const editorScope = JSON.stringify([
        id ?? '',
        translationOf ?? '',
        typeSlugParam ?? '',
        parentIdParam ?? '',
        targetCollectionId ?? '',
    ]);
    const currentEditorScope = useRef<string | null>(null);
    useLayoutEffect(() => {
        currentEditorScope.current = editorScope;
        return () => {
            currentEditorScope.current = null;
        };
    }, [editorScope]);
    const { markDirty, clearDirty, leaveEditor } = useEditorLeaveGuard({
        confirm,
        editorScope,
        currentEditorScope,
    });
    const {
        snapshot: initialSnapshot,
        status: initialStatus,
        current: currentInitial,
    } = useEditorInitialRead(
        isEditMode ? (id ?? null) : translationOf,
        isEditMode,
        settings.rest_url ?? window.freeLibrarySettings?.rest_url ?? '',
    );
    const [appliedSnapshot, setAppliedSnapshot] = useState<typeof initialSnapshot>(null);
    const [mappingError, setMappingError] = useState<typeof initialSnapshot>(null);
    const parsedTargetCollectionId = targetCollectionId ? parseInt(targetCollectionId, 10) : 0;
    const isForcedPrivate = parsedTargetCollectionId > 0;
    const [audience, setAudience] = useState<Audience>('me');
    const [audiencePeople, setAudiencePeople] = useState<readonly AudiencePerson[]>([]);

    // --- State ---
    const [step, setStep] = useState(typeSlugParam ? 1 : 0);
    /** An older item may have no type. Only then can one be chosen later. */
    const [untyped, setUntyped] = useState(false);
    const [formData, setFormData] = useState<ItemFormState>({
        title: '',
        description: '',
        parent_id: parentIdParam || ('' as string | number),
        type_term_id: '',
        tags: '',
        is_recommendation: false,
        recommendation_kind: 'community' as 'community' | 'editorial',
        recommendation_provider_name: '',
        recommendation_provider_url: '',
        recommendation_editorial_note: '',
        is_unlisted: isForcedPrivate,
        post_to_activity: isForcedPrivate ? false : settings.features?.activity !== false,
        access_level: 'default',
        visibility: isForcedPrivate ? 'private' : 'public',
        language: '',
        youtube_id: '',
        youtube_id_edited: false,
        youtube_privacy: 'unlisted',

        // Generic Fields
        publisher: '',
        identifier_1: '', // ISBN / ISSN
        identifier_2: '', // DOI
        container_title: '', // Journal Name
        part_detail_1: '', // Volume
        part_detail_2: '', // Issue
        extent: '', // Pages
        date_display: '', // Publication Date
        date_end: '' as string | null,

        submission_reason: '',
        extra_data: {} as unknown,
    });

    const [types, setTypes] = useState<readonly EditorResourceType[]>([]);
    const [authors, setAuthors] = useState<Author[]>([]);
    const [thumbnail, setThumbnail] = useState<ContentCover | undefined>(undefined);
    const [structure, setStructure] = useState<RelatedMaterial[]>([]);
    const [auxiliary, setAuxiliary] = useState<RelatedMaterial[]>([]);
    const [relatedTypes, setRelatedTypes] = useState<readonly EditorResourceType[]>([]);
    const [enableOccurrences, setEnableOccurrences] = useState(false);
    const [fileFormats, setFileFormats] = useState<FileFormat[]>([]);
    const importedBookLink = useRef<FileFormat | null>(null);
    const importedAILink = useRef<FileFormat | null>(null);
    useEffect(() => {
        importedBookLink.current = null;
        importedAILink.current = null;
    }, [editorScope]);
    const { importedEpubFileId, lastEpubExtraction, handleEpubUploadComplete, removeImportedEpub } =
        useEpubImport({
            currentInitial,
            currentEditorScope,
            editorScope,
            setFileFormats,
            setFormData,
            setAuthors,
            setThumbnail,
            onDirty: markDirty,
        });
    const [categories, setCategories] = useState(() => readCategoryRegistry([]));
    const [selectedCategories, setSelectedCategories] = useState<number[]>([]);
    const [selectedCollections, setSelectedCollections] = useState<number[]>(
        isForcedPrivate ? [parsedTargetCollectionId] : [],
    );
    const [isAIModalOpen, setIsAIModalOpen] = useState(false);

    // Deletion tracking
    const [deletedAuthors, setDeletedAuthors] = useState<number[]>([]);
    const savedChildren = useRef<{
        structure: RelatedMaterial[];
        auxiliary: RelatedMaterial[];
    }>({ structure: [], auxiliary: [] });
    const savedVersionIds = useRef<number[]>([]);
    const [readerOfferVersionIds, setReaderOfferVersionIds] = useState<number[]>([]);

    const [statusToSave, setStatusToSave] = useState(translationOf ? 'draft' : 'publish');
    const [translationSourceTitle, setTranslationSourceTitle] = useState('');
    // Deliberate catalogue-only intent: an ordinary document record saved
    // with no files. Attaching any actual file clears the intent; the flag
    // alone never deletes versions.
    const [isCatalogueOnly, setIsCatalogueOnly] = useState(false);
    const [loadedRevision, setLoadedRevision] = useState<number | null>(null);
    const currentRevision = useRef<number | null>(null);
    useLayoutEffect(() => {
        currentRevision.current = loadedRevision;
        return () => {
            currentRevision.current = null;
        };
    }, [loadedRevision]);
    const issueOf = types.find(({ id: type }) => String(type) === String(formData.type_term_id));
    const issue = useIssue({
        isIssue: ['periodical-issue', 'issue'].includes(issueOf?.slug ?? '') && !translationOf,
        itemId: isEditMode ? Number(id) : null,
        bound: isForcedPrivate,
        formData,
        setFormData,
        setSelectedCategories,
    });
    const issuePeriodical = isEditMode ? null : (issue?.periodical ?? null);
    const [savedIssue, setSavedIssue] = useState<SavedIssue | null>(null);
    const ownChoices = readChoices(settings.own_work_choices);
    // Where people have books of their own, one question takes the place of the settings for visibility.
    const asksAudience =
        settings.own_works === true &&
        !isForcedPrivate &&
        !formData.is_recommendation &&
        (isEditMode || ownChoices.length > 0);
    // Without somebody chosen it stays with its owner, which the question shows as well.
    const askedAudience = audience === 'people' && audiencePeople.length === 0 ? 'me' : audience;
    const isPart = Number(formData.parent_id) > 0;
    const {
        isLoading,
        saveConflict,
        setSaveConflict,
        saveRecovery,
        handleSubmit,
        reopenSavedItem,
        recoveryLabel,
    } = useItemSave({
        currentInitial,
        initialStatus,
        appliedSnapshot,
        initialSnapshot,
        mappingError,
        currentEditorScope,
        editorScope,
        isEditMode,
        id,
        translationOf,
        isForcedPrivate,
        parsedTargetCollectionId,
        formData,
        types,
        selectedCategories,
        selectedCollections,
        thumbnail,
        authors,
        structure,
        auxiliary,
        fileFormats,
        deletedAuthors,
        enableOccurrences,
        isCatalogueOnly,
        statusToSave,
        loadedRevision,
        savedChildren,
        savedVersionIds,
        notify,
        confirm,
        navigate,
        onSaveCommitted: clearDirty,
        own: asksAudience
            ? { audience: isPart ? 'me' : askedAudience, people: audiencePeople }
            : null,
        onIssueSaved: issuePeriodical
            ? (saved) =>
                  setSavedIssue({
                      ...saved,
                      title: formData.title,
                      hasPages: fileFormats.some(isTocVersion),
                      periodical: issuePeriodical,
                  })
            : undefined,
    });

    const [showBookSearch, setShowBookSearch] = useState(false);
    const [showArticleSearch, setShowArticleSearch] = useState(false);

    useEffect(() => {
        if (!isForcedPrivate) {
            return;
        }

        if (
            formData.visibility !== 'private' ||
            !formData.is_unlisted ||
            formData.post_to_activity
        ) {
            setFormData((prev) => ({
                ...prev,
                visibility: 'private',
                is_unlisted: true,
                post_to_activity: false,
            }));
        }

        if (!selectedCollections.includes(parsedTargetCollectionId)) {
            setSelectedCollections((prev) => [...prev, parsedTargetCollectionId]);
        }
    }, [
        formData.is_unlisted,
        formData.post_to_activity,
        formData.visibility,
        isForcedPrivate,
        parsedTargetCollectionId,
        selectedCollections,
    ]);

    // Resolve the type ID immediately if type param exists
    useEffect(() => {
        if (types.length > 0 && typeSlugParam && !formData.type_term_id) {
            const matchingType = types.find((t) => t.slug === typeSlugParam);
            if (matchingType) {
                setFormData((prev) => ({
                    ...prev,
                    type_term_id: String(matchingType.id),
                }));
            }
        }
    }, [formData.type_term_id, typeSlugParam, types]);

    // The read owner admits availability and identity; edit DTO admission remains separate.
    useEffect(() => {
        const snapshot = initialSnapshot;
        if (initialStatus !== 'ready' || !snapshot || !currentInitial()) return;
        try {
            savedChildren.current = { structure: [], auxiliary: [] };
            setTypes(snapshot.types);
            setRelatedTypes(snapshot.types.filter(isAuxiliaryEditorType));
            setCategories(snapshot.categories);
            const prefix = settings?.prefix || 'free_library';
            if (translationOf !== null) {
                const source = readTranslationPrefill(
                    snapshot.item,
                    Number(translationOf),
                    snapshot.types,
                    prefix,
                    snapshot.categories,
                );
                setTranslationSourceTitle(source.title);
                setFormData((previous) => ({
                    ...previous,
                    title: `${source.title} [${__('Translation', 'free-library')}]`,
                    description: source.description,
                    tags: source.tags,
                    parent_id: '',
                    type_term_id: source.typeId,
                    is_unlisted: isForcedPrivate || source.isUnlisted,
                    access_level: source.accessLevel,
                    visibility: isForcedPrivate ? 'private' : source.visibility,
                    post_to_activity: false,
                }));
                setAuthors(source.authors);
                setSelectedCategories(source.categories);
                setStep(1);
            } else if (snapshot.item) {
                const metadata = readEditorRootMetadata(snapshot.item);
                const envelope = readEditorItemEnvelope(snapshot.item, Number(id));
                const loadedAuthors = readEditorAuthors(envelope.authors);
                const loadedCover = readEditorCover(snapshot.item);
                const loadedVersions = readEditorVersions(envelope.versions);
                const loadedStructure = readEditorMaterials(envelope.structure);
                const loadedAuxiliary = readEditorMaterials(envelope.auxiliary);
                savedChildren.current = {
                    structure: loadedStructure,
                    auxiliary: loadedAuxiliary,
                };
                setLoadedRevision(envelope.revision);

                setFormData((prev) => ({
                    ...prev,
                    ...metadata,
                    parent_id: envelope.parentId,
                    type_term_id: envelope.typeId,
                    post_to_activity: false,
                    visibility: metadata.visibility || prev.visibility,
                    youtube_id_edited: false,
                }));

                setStatusToSave(envelope.status);

                setAuthors(loadedAuthors);

                {
                    setThumbnail(loadedCover);
                    setStructure(loadedStructure);
                    if (loadedStructure.some((material) => material.type_slug === 'occurrence')) {
                        setEnableOccurrences(true);
                    }
                    setAuxiliary(loadedAuxiliary);
                    setFileFormats(loadedVersions);
                    savedVersionIds.current = isEditMode ? versionIds(loadedVersions) : [];
                    setReaderOfferVersionIds(savedVersionIds.current);
                    const loadedHasContent =
                        hasActualFileContent(loadedVersions) ||
                        isYoutubeIdentity(metadata.youtube_id);
                    setIsCatalogueOnly(!loadedHasContent);
                }

                setSelectedCategories(envelope.categories);
                setSelectedCollections(envelope.collections);

                setUntyped(envelope.typeId === '');
                setStep(askedStep(stepParam.current, envelope.typeId === ''));
            }
            if (currentInitial()) setAppliedSnapshot(snapshot);
        } catch {
            if (currentInitial()) setMappingError(snapshot);
        }
    }, [
        initialSnapshot,
        initialStatus,
        currentInitial,
        id,
        settings?.prefix,
        translationOf,
        isForcedPrivate,
        isEditMode,
    ]);

    // Attaching an actual file clears catalogue-only intent. Removing files
    // never sets it: that choice stays deliberate.
    useEffect(() => {
        if (hasActualFileContent(fileFormats))
            setIsCatalogueOnly((previous) => (previous ? false : previous));
    }, [fileFormats]);

    // Navigation Logic
    const steps = [0, 1, 2, 3, 4].map(editorStepLabel);

    const editorReady =
        initialStatus === 'ready' &&
        appliedSnapshot === initialSnapshot &&
        mappingError !== initialSnapshot;
    const detailsOrigin = readOrigin(initialSnapshot?.item?.details_origin);
    const stepPanelRef = useRef<HTMLDivElement>(null);
    const previousStepRef = useRef<number | null>(null);
    const titleSuffixRef = useRef<string | null | undefined>(undefined);
    if (titleSuffixRef.current === undefined && typeof document !== 'undefined') {
        titleSuffixRef.current = readEditorTitleSuffix(document.title);
    }
    useEffect(() => {
        if (!editorReady) return;
        const panel = stepPanelRef.current;
        if (!panel) return;
        if (previousStepRef.current === null) {
            previousStepRef.current = step;
            return;
        }
        if (previousStepRef.current === step) return;
        previousStepRef.current = step;
        const label = editorStepLabel(step);
        const suffix = titleSuffixRef.current;
        const nextTitle = suffix === null ? label : `${label}${suffix}`;
        if (typeof document !== 'undefined' && document.title !== nextTitle) {
            document.title = nextTitle;
        }
        const active = deepActiveElement(panel.getRootNode() as Document | ShadowRoot);
        if (active && panel.contains(active)) return;
        if (focusIsInOpenDialog()) return;
        panel.focus({ preventScroll: true });
    }, [step, editorReady]);

    if (!isLoggedIn)
        return (
            <div className="p-8 text-center fl-text-danger">
                {__('Please log in.', 'free-library')}
            </div>
        );

    // --- Handlers ---

    if (savedIssue)
        return (
            <IssueSaved
                issue={savedIssue}
                onNext={() => {
                    navigate(
                        `/add-item?type=periodical-issue&parent_id=${savedIssue.periodical.id}`,
                    );
                    onRetry();
                }}
            />
        );

    const handleFormDataChange: typeof setFormData = (update) => {
        markDirty();
        setFormData(update);
    };

    const handleAuthorsChange = (newAuthors: Author[]) => {
        markDirty();
        const currentIds = newAuthors.map((a) => a.id).filter(Boolean) as number[];
        const removed = authors.filter((a) => a.id && !currentIds.includes(a.id)).map((a) => a.id!);
        if (removed.length > 0) setDeletedAuthors((prev) => [...prev, ...removed]);
        setAuthors(newAuthors);
    };

    const handleStructureChange = (newStructure: RelatedMaterial[]) => {
        markDirty();
        setStructure(newStructure);
    };

    const handleAuxiliaryChange = (newAuxiliary: RelatedMaterial[]) => {
        markDirty();
        setAuxiliary(newAuxiliary);
    };

    const handleVersionsChange = (newVersions: FileFormat[]) => {
        markDirty();
        setFileFormats(newVersions);
    };

    const handleThumbnailChange = (cover: ContentCover | undefined) => {
        markDirty();
        setThumbnail(cover);
    };

    const handleCatalogueOnlyChange = (value: boolean) => {
        markDirty();
        setIsCatalogueOnly(value);
    };

    const handleEnableOccurrencesChange = (value: boolean) => {
        markDirty();
        setEnableOccurrences(value);
    };

    const handleSelectedCategoriesChange = (ids: number[]) => {
        markDirty();
        setSelectedCategories(ids);
    };

    const handleSelectedCollectionsChange = (ids: number[]) => {
        markDirty();
        setSelectedCollections(ids);
    };

    // A withdraw or reinstate advances the item revision by one and changes
    // only that file's marker; adopt both so the next full save neither
    // conflicts nor shows stale status. Anything else means another writer.
    const handleReaderOfferCommitted = (commit: ReaderOfferCommit) => {
        if (!currentInitial() || currentEditorScope.current !== editorScope) return;
        if (
            currentRevision.current !== commit.previousRevision ||
            commit.expectedRevision !== commit.previousRevision + 1
        ) {
            setSaveConflict(true);
            return;
        }
        setLoadedRevision(commit.expectedRevision);
        setFileFormats((rows) =>
            markEditorReaderWithdrawal(rows, commit.versionId, commit.withdrawnAt),
        );
    };

    // Copying a file into the Library leaves the item revision as it is, so another one means another writer.
    const handleFileCopied = ({ file, previousRevision, revision }: CopiedFile) => {
        if (!currentInitial() || currentEditorScope.current !== editorScope) return;
        if (currentRevision.current !== previousRevision || revision !== previousRevision) {
            setSaveConflict(true);
            return;
        }
        setFileFormats((rows) => adoptEditorCopy(rows, file));
    };

    const handleEditionPublished = ({
        versionId,
        edition,
        previousRevision,
        revision,
    }: PublishedEdition) => {
        if (!currentInitial() || currentEditorScope.current !== editorScope) return;
        if (currentRevision.current !== previousRevision || revision !== previousRevision + 1) {
            setSaveConflict(true);
            return;
        }
        setLoadedRevision(revision);
        setFileFormats((rows) => adoptPublishedEdition(rows, versionId, edition));
    };

    const applyImportedLink = (source: string, owner: { current: FileFormat | null }) => {
        const previous = owner.current;
        const candidate: FileFormat = { format: 'other', source_type: 'url', source_value: source };
        owner.current = candidate;
        setFileFormats((rows) =>
            currentInitial() && currentEditorScope.current === editorScope
                ? updateEditorImportedLink(rows, candidate, previous)
                : rows,
        );
    };

    const handleAIData = (data: ConfiguredAIImport) => {
        if (!currentInitial() || currentEditorScope.current !== editorScope) return;
        markDirty();
        setFormData((prev) => ({
            ...prev,
            title: data.title || prev.title,
            description: data.description || prev.description,
            tags: data.tags || prev.tags,
            type_term_id: data.type_term_id || prev.type_term_id,
            parent_id: data.parent_id || prev.parent_id,
            date_display: data.date_display || prev.date_display,
            publisher: data.publisher || prev.publisher,
            identifier_1: data.identifier_1 || prev.identifier_1,
            identifier_2: data.identifier_2 || prev.identifier_2,
            container_title: data.container_title || prev.container_title,
            part_detail_1: data.part_detail_1 || prev.part_detail_1,
            part_detail_2: data.part_detail_2 || prev.part_detail_2,
            extent: data.extent || prev.extent,
            language: data.language || prev.language,
            submission_reason: data.submission_reason || prev.submission_reason,
            is_recommendation: data.is_recommendation && usesRecommendations,
            extra_data:
                Object.keys(data.extra_data).length > 0
                    ? {
                          ...(prev.extra_data && typeof prev.extra_data === 'object'
                              ? prev.extra_data
                              : {}),
                          ...data.extra_data,
                      }
                    : prev.extra_data,
        }));

        if (data.authors.length > 0) {
            setAuthors(data.authors.map((author) => ({ ...author })));
        }

        if (data.selectedCategories.length > 0) {
            setSelectedCategories(data.selectedCategories);
        }

        // Handle URL (DOI mapping handled directly via identifier_2 above)
        if (data.ai_source_url) {
            if (data.is_recommendation && usesRecommendations) {
                setFileFormats((previous) =>
                    currentInitial() && currentEditorScope.current === editorScope
                        ? updateEditorRecommendationLink(
                              previous,
                              data.ai_source_url,
                              data.language || formData.language,
                          )
                        : previous,
                );
            } else applyImportedLink(data.ai_source_url, importedAILink);
        }

        if (data.type_term_id) {
            setStep(1);
        }
    };

    /** A catalogue names the authors only. Translators, editors and others stay as they are. */
    const replaceAuthors = (found: readonly Author[]) =>
        setAuthors((before) => [
            ...found,
            ...before.filter(
                (person) =>
                    canonicalContributorRole(person.role) !== 'author' &&
                    Boolean(person.id || person.name?.trim()),
            ),
        ]);

    const populateFormWithBookData = ({
        metadata: data,
        authors: resolvedAuthors,
    }: BookPrefill) => {
        if (!currentInitial() || currentEditorScope.current !== editorScope) return;
        markDirty();
        // Catalogue/shop links are external resources, never downloadable files.
        // Only replace an untouched link from this import session.
        const sourceUrl = data.infoLink.trim();
        if (/^https?:\/\//i.test(sourceUrl)) {
            applyImportedLink(sourceUrl, importedBookLink);
        }

        // Map API data to Generic Columns for the Form
        setFormData((prev) => ({
            ...prev,
            title: data.title || prev.title,
            description: data.description || prev.description,
            language: data.language || prev.language || 'und',

            // Map ISBN to Identifier 1
            identifier_1: data.isbn || prev.identifier_1,

            // Map Publisher
            publisher: data.publisher || prev.publisher,

            // Map Date
            date_display:
                data.publication_date || (data.year !== '' ? String(data.year) : prev.date_display),

            // Map Pages to Extent
            extent: data.page_count !== '' ? String(data.page_count) : prev.extent,
        }));

        // A remote preview is not an imported cover and must not clear the current one.
        if (data.thumbnail_id > 0) {
            setThumbnail({ id: data.thumbnail_id, url: data.thumbnail_url });
        } else if (data.thumbnail_url) {
            notify(
                __(
                    'Book details added. The cover could not be imported, so your current cover is unchanged.',
                    'free-library',
                ),
                'info',
            );
        }

        if (resolvedAuthors !== null) replaceAuthors(resolvedAuthors);
    };

    const handleArticleSelect = (article: ArticleMetadata) => {
        if (!currentInitial() || currentEditorScope.current !== editorScope) return;
        markDirty();
        setFormData((prev) => ({
            ...prev,
            title: article.title || prev.title,

            // Map to Generics
            container_title: article.journal || prev.container_title,
            part_detail_1: article.volume || prev.part_detail_1,
            part_detail_2: article.issue || prev.part_detail_2,
            extent: article.pages || prev.extent,
            date_display: article.year !== '' ? String(article.year) : prev.date_display,
            identifier_2: article.doi || prev.identifier_2, // DOI -> Identifier 2
            description: articleCitationHtml(article),
        }));

        if (article.author_names.length > 0) {
            const newAuthors: Author[] = article.author_names.map((name) => ({
                name,
                role: 'Author',
                type: 'custom',
            }));
            replaceAuthors(newAuthors);
        }
        setShowArticleSearch(false);
    };

    const canAdvance = () => {
        if (step === 0) return !!formData.type_term_id;
        if (step === 1) return !!formData.title;
        return true;
    };

    const handleEditSave = () => {
        const itemStatus = statusToSave || 'publish';
        setStatusToSave(itemStatus);
        handleSubmit(undefined, itemStatus);
    };

    if (!editorReady) {
        const sessionChanged = initialStatus === 'session';
        const failed =
            initialStatus === 'error' ||
            (initialSnapshot !== null && mappingError === initialSnapshot);
        return (
            <section
                className="mx-auto max-w-5xl py-8"
                aria-label={__('Item editor', 'free-library')}
            >
                <h2 className="mb-4 text-3xl font-bold">
                    {isEditMode
                        ? __('Edit Item', 'free-library')
                        : __('Add New Item', 'free-library')}
                </h2>
                <p role={sessionChanged || failed ? 'alert' : 'status'}>
                    {sessionChanged
                        ? __(
                              'Your sign-in changed. Reopen the editor before saving.',
                              'free-library',
                          )
                        : failed
                          ? __('Could not load the item editor. Please try again.', 'free-library')
                          : __('Loading item editor…', 'free-library')}
                </p>
                {(sessionChanged || failed) && (
                    <button
                        type="button"
                        className="button mt-3"
                        onClick={() => {
                            if (!sessionChanged) onRetry();
                            else if (saveRecovery !== null) reopenSavedItem();
                            else navigate(0);
                        }}
                    >
                        {sessionChanged
                            ? saveRecovery !== null
                                ? recoveryLabel
                                : __('Reopen editor', 'free-library')
                            : __('Try again', 'free-library')}
                    </button>
                )}
            </section>
        );
    }

    return (
        <div className="max-w-5xl mx-auto px-0 py-8 sm:px-4">
            <div className="flex flex-col sm:flex-row justify-between items-center mb-6 gap-4">
                <h2 className="text-3xl font-bold fl-text-text">
                    {isEditMode
                        ? __('Edit Item', 'free-library')
                        : __('Add New Item', 'free-library')}
                </h2>

                {!isEditMode && step <= 1 && (
                    <button
                        onClick={() => setIsAIModalOpen(true)}
                        className="button bg-gradient-to-r from-indigo-600 to-purple-600 text-white border-none shadow-md hover:shadow-lg transform hover:-translate-y-0.5 transition-all flex items-center px-4 py-2 rounded-full font-medium"
                    >
                        <Icon name="superhero" className="mr-2" />
                        {__('AI Auto-Fill', 'free-library')}
                    </button>
                )}
            </div>
            {saveRecovery !== null && (
                <div
                    role="alert"
                    className="mb-6 rounded-xl border fl-border-border fl-bg-warning-surface p-4 text-sm fl-text-warning"
                >
                    <p>{itemSaveRecoveryMessage(saveRecovery.reason)}</p>
                    <button className="button mt-3" onClick={reopenSavedItem}>
                        {recoveryLabel}
                    </button>
                </div>
            )}
            {saveConflict && (
                <div
                    role="alert"
                    className="mb-6 rounded-xl border fl-border-border fl-bg-warning-surface p-4 text-sm fl-text-warning"
                >
                    <p>
                        {__(
                            'This item was changed elsewhere in the meantime. Your draft has been kept here. Open the latest version in a new tab to compare your changes before continuing.',
                            'free-library',
                        )}
                    </p>
                    <a
                        href={window.location.href}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="mt-2 inline-block font-semibold underline"
                    >
                        {__('Open latest version in a new tab', 'free-library')}
                    </a>
                </div>
            )}
            {isEditMode && id ? (
                <TranslationBibliographyPanel
                    itemId={id}
                    translationOfId={translationOf}
                    sourceTitle={translationSourceTitle}
                    mediaType={
                        types.find((t) => String(t.id) === String(formData.type_term_id))
                            ?.media_type ?? ''
                    }
                    logicalArchetype={
                        types.find((t) => String(t.id) === String(formData.type_term_id))
                            ?.logical_archetype ?? ''
                    }
                    onSaved={(saved) => {
                        if (!currentInitial() || currentEditorScope.current !== editorScope) return;
                        if (
                            currentRevision.current !== saved.previousRevision ||
                            saved.expectedRevision !== saved.previousRevision + 1
                        ) {
                            setSaveConflict(true);
                            return;
                        }
                        // A bibliography save advances the item revision by one.
                        // Adopt it and fold the stored provenance/languages into
                        // the draft extra_data so a later full-form save neither
                        // conflicts nor reverts them; all other draft text stays.
                        setLoadedRevision(saved.expectedRevision);
                        setSaveConflict(false);
                        setFormData((prev) => ({
                            ...prev,
                            extra_data: mergeBibliographyIntoExtraData(prev.extra_data, {
                                provenance: saved.provenance,
                                languageCodes: saved.languageCodes,
                            }),
                        }));
                    }}
                />
            ) : translationOf ? (
                <TranslationBibliographyPanel
                    translationOfId={translationOf}
                    sourceTitle={translationSourceTitle}
                    mediaType={
                        types.find((t) => String(t.id) === String(formData.type_term_id))
                            ?.media_type ?? ''
                    }
                    logicalArchetype={
                        types.find((t) => String(t.id) === String(formData.type_term_id))
                            ?.logical_archetype ?? ''
                    }
                />
            ) : null}

            <WizardProgress
                steps={steps}
                currentStep={step}
                onStepClick={setStep}
                canNavigate={isEditMode}
                lockedSteps={(isEditMode && !untyped) || translationOf ? [0] : []}
            />

            <div
                ref={stepPanelRef}
                tabIndex={-1}
                data-editor-step={step}
                className="fl-bg-surface border fl-border-border rounded-xl shadow-sm p-2 sm:p-6 mb-6 min-h-[400px]"
            >
                {step === 0 && (
                    <TypeStep
                        types={types}
                        selectedTypeId={formData.type_term_id}
                        onSelect={(typeId) => {
                            markDirty();
                            setFormData((previous) => ({
                                ...previous,
                                type_term_id: String(typeId),
                            }));
                            setStep(1);
                        }}
                        isRecommendation={formData.is_recommendation}
                        setIsRecommendation={
                            usesRecommendations
                                ? (val) => {
                                      markDirty();
                                      setFormData((previous) => ({
                                          ...previous,
                                          is_recommendation: val,
                                      }));
                                  }
                                : undefined
                        }
                    />
                )}

                {step === 1 && (
                    <DetailsStep
                        key={editorScope}
                        formData={formData}
                        setFormData={handleFormDataChange}
                        authors={authors}
                        setAuthors={handleAuthorsChange}
                        types={types}
                        onOpenBookSearch={() => setShowBookSearch(true)}
                        onOpenArticleSearch={() => setShowArticleSearch(true)}
                        enableOccurrences={enableOccurrences}
                        setEnableOccurrences={handleEnableOccurrencesChange}
                        epubUploadFilename={
                            fileFormats.find((format) => format.id === importedEpubFileId)
                                ?.original_filename
                        }
                        epubExtraction={lastEpubExtraction}
                        onEpubUploadComplete={handleEpubUploadComplete}
                        onRemoveEpub={removeImportedEpub}
                        issue={issue}
                    />
                )}
                {step === 1 && <DetailsOriginNote origin={detailsOrigin} />}

                {step === 2 && (
                    <ContentStep
                        key={editorScope}
                        formData={formData}
                        setFormData={handleFormDataChange}
                        thumbnail={thumbnail}
                        setThumbnail={handleThumbnailChange}
                        fileFormats={fileFormats}
                        setFileFormats={handleVersionsChange}
                        structure={structure}
                        setStructure={handleStructureChange}
                        auxiliary={auxiliary}
                        setAuxiliary={handleAuxiliaryChange}
                        types={types}
                        relatedTypes={relatedTypes}
                        enableOccurrences={enableOccurrences}
                        isCatalogueOnly={isCatalogueOnly}
                        onCatalogueOnlyChange={handleCatalogueOnlyChange}
                        fileReaderOffer={
                            isEditMode
                                ? {
                                      itemId: Number(id) || 0,
                                      revision: saveConflict ? null : loadedRevision,
                                      savedVersionIds: readerOfferVersionIds,
                                      onCommitted: handleReaderOfferCommitted,
                                      onCopied: handleFileCopied,
                                      onPublished: handleEditionPublished,
                                  }
                                : undefined
                        }
                    />
                )}

                {step === 3 && (
                    <TaxonomyStep
                        key={editorScope}
                        tags={formData.tags}
                        onTagsChange={(tags) => {
                            markDirty();
                            setFormData((previous) => ({ ...previous, tags }));
                        }}
                        categories={categories}
                        selectedCategories={selectedCategories}
                        setSelectedCategories={handleSelectedCategoriesChange}
                        selectedCollections={selectedCollections}
                        setSelectedCollections={handleSelectedCollectionsChange}
                        isForcedPrivate={isForcedPrivate}
                        lockedCollectionIds={isForcedPrivate ? [parsedTargetCollectionId] : []}
                    />
                )}

                {step === 4 && (
                    <>
                        {issue && <NotTakenOver issue={issue} />}
                        <ReviewStep
                            formData={formData}
                            setFormData={handleFormDataChange}
                            isForcedPrivate={isForcedPrivate}
                            audience={
                                asksAudience && (
                                    <OwnAudience
                                        itemId={isEditMode ? Number(id) : null}
                                        title={formData.title}
                                        isPart={isPart}
                                        choices={ownChoices}
                                        audience={audience}
                                        onAudience={setAudience}
                                        people={audiencePeople}
                                        onPeople={setAudiencePeople}
                                        onRevision={setLoadedRevision}
                                    />
                                )
                            }
                        />
                    </>
                )}
            </div>

            <div className="flex justify-between items-center">
                <button
                    className="button fl-text-muted hover:fl-text-text px-6"
                    onClick={() => {
                        // Prevent going back to Type selection if translating or editing (types locked)
                        if ((isEditMode || translationOf) && step === 1) {
                            void leaveEditor(() => navigate(-1));
                            return;
                        }

                        if (step > 0) setStep(step - 1);
                        else void leaveEditor(() => navigate(-1));
                    }}
                >
                    {step === 0 || ((isEditMode || translationOf) && step === 1)
                        ? __('Cancel', 'free-library')
                        : __('Back', 'free-library')}
                </button>

                <div className="flex gap-3">
                    {isEditMode && step < steps.length - 1 && (
                        <button
                            className="button border fl-border-border fl-bg-surface fl-text-link hover:fl-bg-selection"
                            disabled={isLoading || saveRecovery !== null || !canAdvance()}
                            onClick={handleEditSave}
                        >
                            {isLoading
                                ? __('Saving...', 'free-library')
                                : __('Save Changes', 'free-library')}
                        </button>
                    )}

                    {step < steps.length - 1 ? (
                        <button
                            className="button button-primary px-8"
                            disabled={!canAdvance()}
                            onClick={() => setStep(step + 1)}
                        >
                            {__('Next', 'free-library')}
                        </button>
                    ) : (
                        <>
                            <button
                                className="button fl-bg-sunken hover:fl-bg-sunken fl-text-text"
                                disabled={isLoading || saveRecovery !== null || issue?.pending}
                                onClick={() => {
                                    setStatusToSave('draft');
                                    handleSubmit(undefined, 'draft');
                                }}
                            >
                                {__('Save Draft', 'free-library')}
                            </button>
                            <button
                                className="button button-primary px-8"
                                disabled={isLoading || saveRecovery !== null || issue?.pending}
                                onClick={() => {
                                    const itemStatus = isEditMode
                                        ? statusToSave || 'publish'
                                        : 'publish';
                                    setStatusToSave(itemStatus);
                                    handleSubmit(undefined, itemStatus);
                                }}
                            >
                                {isLoading
                                    ? __('Saving...', 'free-library')
                                    : isEditMode
                                      ? __('Update', 'free-library')
                                      : asksAudience
                                        ? __('Save', 'free-library')
                                        : __('Publish', 'free-library')}
                            </button>
                        </>
                    )}
                </div>
            </div>

            {isEditMode && id && Boolean(settings?.features?.localization) && (
                <section
                    className="mt-8 mb-6 border-t fl-border-border pt-6"
                    aria-label={__('Advanced options', 'free-library')}
                >
                    <h2 className="mb-3 text-xs font-semibold uppercase tracking-wide fl-text-muted">
                        {__('Advanced options', 'free-library')}
                    </h2>
                    <ItemLocalizationPanel key={id} itemId={id} />
                </section>
            )}

            <BookSearchModal
                isOpen={showBookSearch}
                editorScope={editorScope}
                onClose={() => setShowBookSearch(false)}
                onSelect={populateFormWithBookData}
            />
            <ArticleSearchModal
                isOpen={showArticleSearch}
                editorScope={editorScope}
                onClose={() => setShowArticleSearch(false)}
                onSelect={handleArticleSelect}
            />

            <AIModeModal
                isOpen={isAIModalOpen}
                onClose={() => setIsAIModalOpen(false)}
                onDataParsed={handleAIData}
                types={types}
                categories={categories.rows}
            />
        </div>
    );
};

/** Route changes create a new draft instead of merging the previous editor's local state. */
const ItemForm = () => {
    const [attempt, setAttempt] = useState(0);
    const { id } = useParams();
    const [params] = useSearchParams();
    const settings = useSettings();
    const scope = JSON.stringify([
        id ?? null,
        id ? null : params.get('translation_of'),
        params.get('type'),
        params.get('parent_id'),
        params.get('collection_id'),
        attempt,
        settings.prefix,
        settings.rest_url ?? window.freeLibrarySettings?.rest_url,
    ]);
    return <ItemFormEditor key={scope} onRetry={() => setAttempt((previous) => previous + 1)} />;
};

export default ItemForm;
