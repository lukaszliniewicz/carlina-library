import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import type { FormEvent } from 'react';
import type { useNavigate } from 'react-router-dom';
import type { EditorResourceType } from './editorTypeRegistry';
import type { Author } from './AuthorRepeater';
import type { RelatedMaterial } from './RelatedMaterials';
import type { FileFormat } from './FileFormats';
import type { ContentCover } from '../wizard/ContentStep';
import type { useEditorInitialRead } from './useEditorInitialRead';
import {
    audienceFailure,
    changeWorkAudience,
    type Audience,
    type AudiencePerson,
} from '../sharing/audience';
import type { useNotifications } from '../../contexts/NotificationsContext';
import { editorAuthorPayload } from './editorAuthors';
import {
    editorChildrenPayload,
    editorItemPayload,
    editorVersionPayload,
    readEditorSaveResponse,
} from './editorSavePayload';
import { readEditorReferenceAdditions } from '../../utils/editorReferences';
import {
    readCollectionSaveDestination,
    type CollectionSaveDestination,
} from './itemSaveDestination';
import { isCurrentEditorSession, readEditorSession } from '../../utils/editorSession';
import {
    hasActualFileContent,
    isCatalogueOnlyEligible,
} from '../../translation/resourceTranslation';
import {
    isRecommendationUrl,
    isYoutubeIdentity,
    removedVersionIds,
    selectEditorRecommendationLink,
} from '../../utils/editorMedia';

export type ItemSaveRecovery = {
    itemId: number | null;
    reason: 'response' | 'authors' | 'save' | 'session';
};

export const itemSaveRecoveryMessage = (reason: ItemSaveRecovery['reason']) => {
    if (reason === 'session') {
        return __('Your sign-in changed. Reopen the editor before saving.', 'free-library');
    }
    if (reason === 'response') {
        return __(
            'The item was saved, but its response could not be loaded. Reopen the saved item before making another save.',
            'free-library',
        );
    }
    if (reason === 'authors') {
        return __(
            'Some changes may have been saved, but the author information could not be completed. Reopen the item to review it before saving again.',
            'free-library',
        );
    }
    return __(
        'Some changes may have been saved, but the save could not be completed. Review the item before saving again.',
        'free-library',
    );
};

const itemSaveFailureMessage = (error: unknown): string | null => {
    if (error === null || typeof error !== 'object') return null;
    if (!('code' in error) || typeof error.code !== 'string' || !error.code.trim()) return null;
    if (!('message' in error) || typeof error.message !== 'string') return null;
    const message = error.message.trim();
    if (!message || message.length > 500) return null;
    if (/[\r\n]/.test(message) || /^\s*at\s/m.test(message)) return null;
    return message;
};

export interface ItemFormState {
    title: string;
    description: string;
    parent_id: string | number;
    type_term_id: string;
    tags: string;
    is_recommendation: boolean;
    recommendation_kind: 'community' | 'editorial';
    recommendation_provider_name: string;
    recommendation_provider_url: string;
    recommendation_editorial_note: string;
    is_unlisted: boolean;
    post_to_activity: boolean;
    access_level: string;
    visibility: string;
    language: string;
    youtube_id: string;
    youtube_id_edited: boolean;
    youtube_privacy: string;
    publisher: string;
    identifier_1: string;
    identifier_2: string;
    container_title: string;
    part_detail_1: string;
    part_detail_2: string;
    extent: string;
    date_display: string;
    date_end: string | null;
    submission_reason: string;
    extra_data: unknown;
}

/** One item save request, its recovery classification and navigation. */
export function useItemSave({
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
    onSaveCommitted,
    onIssueSaved,
    own = null,
}: {
    currentInitial: () => boolean;
    initialStatus: ReturnType<typeof useEditorInitialRead>['status'];
    appliedSnapshot: ReturnType<typeof useEditorInitialRead>['snapshot'];
    initialSnapshot: ReturnType<typeof useEditorInitialRead>['snapshot'];
    mappingError: ReturnType<typeof useEditorInitialRead>['snapshot'];
    currentEditorScope: { current: string | null };
    editorScope: string;
    isEditMode: boolean;
    id: string | undefined;
    translationOf: string | null;
    isForcedPrivate: boolean;
    parsedTargetCollectionId: number;
    formData: ItemFormState;
    types: readonly EditorResourceType[];
    selectedCategories: readonly number[];
    selectedCollections: readonly number[];
    thumbnail: ContentCover | undefined;
    authors: readonly Author[];
    structure: readonly RelatedMaterial[];
    auxiliary: readonly RelatedMaterial[];
    fileFormats: FileFormat[];
    deletedAuthors: readonly number[];
    enableOccurrences: boolean;
    isCatalogueOnly: boolean;
    statusToSave: string;
    loadedRevision: number | null;
    savedChildren: { current: { structure: RelatedMaterial[]; auxiliary: RelatedMaterial[] } };
    savedVersionIds: { current: number[] };
    notify: ReturnType<typeof useNotifications>['notify'];
    confirm: ReturnType<typeof useNotifications>['confirm'];
    navigate: ReturnType<typeof useNavigate>;
    onSaveCommitted?: () => void;
    /** Set for a new issue of a periodical, which leads on to what comes next. */
    onIssueSaved?: ((saved: { id: number; status: string }) => void) | undefined;
    /** Who is to see a book of one's own. Set where people have such books. */
    own?: { audience: Audience; people: readonly AudiencePerson[] } | null;
}) {
    const saveOperation = useRef<AbortController | null>(null);
    useEffect(
        () => () => {
            saveOperation.current?.abort();
            saveOperation.current = null;
        },
        [editorScope],
    );
    const [isLoading, setIsLoading] = useState(false);
    const [saveConflict, setSaveConflict] = useState(false);
    const [saveRecovery, setSaveRecovery] = useState<ItemSaveRecovery | null>(null);
    useEffect(() => {
        setSaveRecovery(null);
    }, [id, translationOf]);

    const handleSubmit = async (e?: FormEvent, itemStatus = statusToSave) => {
        if (
            !currentInitial() ||
            initialStatus !== 'ready' ||
            appliedSnapshot !== initialSnapshot ||
            mappingError === initialSnapshot
        )
            return;
        if (e) e.preventDefault();
        if (saveRecovery !== null || saveOperation.current !== null) return;
        if (isEditMode && (loadedRevision === null || saveConflict)) {
            notify(
                saveConflict
                    ? __(
                          'This item changed elsewhere. Open the latest version and compare it with your draft before saving.',
                          'free-library',
                      )
                    : __(
                          'The item revision could not be loaded. Open the editor again before saving.',
                          'free-library',
                      ),
                'error',
            );
            return;
        }
        setIsLoading(true);

        const selectedTypeObj = types.find(
            (type) => String(type.id) === String(formData.type_term_id),
        );

        // Use Archetype for behavior logic
        const archetype = selectedTypeObj?.logical_archetype || 'singular';
        const isContainer = archetype === 'container';
        const config = selectedTypeObj?.type_config;
        const bookParts = !isContainer && config?.display_style === 'parts';
        const hasEndDateField = Boolean(config?.fields.date_end);

        // Specific slugs for metadata schemas
        const isEvent = ['event-recording', 'webinar', 'event'].includes(
            selectedTypeObj?.slug || '',
        );
        const selectedMediaType = selectedTypeObj?.media_type || 'document';
        const isVideoSelected =
            selectedMediaType === 'video' ||
            [
                'event-recording',
                'webinar',
                'event',
                'video',
                'interview',
                'documentary',
                'film',
            ].includes(selectedTypeObj?.slug || '');

        if (formData.youtube_id_edited && !isYoutubeIdentity(formData.youtube_id)) {
            notify(
                __('Enter a valid 11-character YouTube ID or clear the field.', 'free-library'),
                'error',
            );
            setIsLoading(false);
            return;
        }

        const referenceAdditions = readEditorReferenceAdditions(auxiliary);
        if (!referenceAdditions.ok) {
            notify(
                referenceAdditions.reason === 'limit'
                    ? __(
                          'A save can add up to 500 reused items. Remove some entries and try again.',
                          'free-library',
                      )
                    : __(
                          'Choose an existing item for every reused entry, or remove the unfinished entry.',
                          'free-library',
                      ),
                'error',
            );
            setIsLoading(false);
            return;
        }
        const children = editorChildrenPayload(
            {
                structure: bookParts ? [] : savedChildren.current.structure,
                auxiliary: savedChildren.current.auxiliary,
            },
            {
                structure: bookParts ? [] : structure,
                auxiliary,
            },
        );
        const structureItems = children.structure;
        const auxiliaryItems = children.auxiliary;
        const removedChildrenCount = children.removedCount;

        const recommendationLink = formData.is_recommendation
            ? selectEditorRecommendationLink(fileFormats)
            : undefined;
        if (
            formData.is_recommendation &&
            (!recommendationLink || !isRecommendationUrl(recommendationLink.source_value))
        ) {
            notify(__('Enter a valid HTTP or HTTPS recommendation link.', 'free-library'), 'error');
            setIsLoading(false);
            return;
        }
        // The recommendation field owns one URL upsert, never the retained media/history.
        const versionsToSave =
            formData.is_recommendation && recommendationLink
                ? [{ ...recommendationLink, is_primary: 1 }]
                : fileFormats;
        // 1. Prepare Main Versions
        // fileFormats contains Main Assets + Subtitles + Transcripts
        const finalVersions = versionsToSave.map((f) => ({
            ...editorVersionPayload(f),
            file_type: f.format || 'file',
            version_role: f.version_role || 'main', // Default to main if not set
            language_code:
                f.language_code === null ? null : f.language_code || formData.language || 'und',
            is_encrypted: f.is_encrypted ? 1 : 0,
            original_filename: f.original_filename || f.file_name,
        }));

        // Occurrence presentation never authorizes removal of parent media.
        // Only an explicit media control changes versions/deletion intent.

        // A deliberate catalogue-only record needs no file. The choice is
        // only honored for eligible ordinary documents with genuinely no
        // files attached; it never deletes versions and never applies to
        // videos, containers, or recommendations.
        const catalogueOnlyEligible = isCatalogueOnlyEligible({
            logicalArchetype: archetype,
            mediaType: selectedMediaType,
            isVideo: isVideoSelected || isEvent,
            isRecommendation: formData.is_recommendation,
        });
        const catalogueOnlyEffective =
            catalogueOnlyEligible && isCatalogueOnly && !hasActualFileContent(fileFormats);
        if (isCatalogueOnly && catalogueOnlyEligible && hasActualFileContent(fileFormats)) {
            notify(
                __(
                    'Catalogue-only records cannot carry files. Remove attached files or uncheck catalogue-only.',
                    'free-library',
                ),
                'error',
            );
            setIsLoading(false);
            return;
        }

        // VALIDATION FIX: Exempt Containers and Units from requiring a main file/video at the root level
        if (
            !isContainer &&
            archetype !== 'unit' &&
            !formData.is_recommendation &&
            !enableOccurrences &&
            !finalVersions.some(
                (version) =>
                    version.version_role === 'main' && (version.source_value || version.id),
            ) &&
            !catalogueOnlyEffective
        ) {
            notify(__('At least one file, video, or link is required.', 'free-library'), 'error');
            setIsLoading(false);
            return;
        }

        const preparedAuthors = authors.map(editorAuthorPayload);

        const session = readEditorSession(window.freeLibrarySettings);
        if (!isCurrentEditorSession(session)) {
            setIsLoading(false);
            notify(
                __('Your sign-in changed. Reopen the editor before saving.', 'free-library'),
                'info',
            );
            return;
        }
        if (removedChildrenCount > 0) {
            if (typeof confirm !== 'function') {
                setIsLoading(false);
                return;
            }
            let confirmed = false;
            try {
                confirmed =
                    (await confirm({
                        title: __('Remove parts from the Library?', 'free-library'),
                        message: sprintf(
                            /* translators: %d: number of removed parts. */
                            __(
                                'Saving deletes %d removed part(s) and their files. Linked course materials are only detached.',
                                'free-library',
                            ),
                            removedChildrenCount,
                        ),
                        confirmLabel: __('Delete and save', 'free-library'),
                        cancelLabel: __('Cancel', 'free-library'),
                        destructive: true,
                    })) === true;
            } catch {
                confirmed = false;
            }
            if (
                !confirmed ||
                currentEditorScope.current !== editorScope ||
                !isCurrentEditorSession(session)
            ) {
                setIsLoading(false);
                return;
            }
        }

        const operation = new AbortController();
        saveOperation.current = operation;
        const current = () =>
            saveOperation.current === operation &&
            !operation.signal.aborted &&
            currentEditorScope.current === editorScope &&
            isCurrentEditorSession(session);
        try {
            if (!current()) return;
            const path = isEditMode ? `items/${id}` : 'items';
            const payload = editorItemPayload({
                isEditMode,
                loadedRevision,
                isContainer,
                hasEndDateField,
                bookParts,
                translationOf,
                itemStatus,
                formData,
                selectedCategories,
                selectedCollections,
                thumbnail,
                authors: preparedAuthors,
                versions: finalVersions,
                referenceIds: referenceAdditions.ids,
                structureItems,
                auxiliaryItems,
                deletedAuthors,
                deleteVersions: formData.is_recommendation
                    ? []
                    : removedVersionIds(savedVersionIds.current, [...fileFormats]),
                own: own !== null,
            });

            const response = await apiFetch<unknown>({
                path,
                method: 'POST',
                data: payload,
                headers: { 'X-WP-Nonce': session.nonce },
                signal: operation.signal,
            });
            if (!current()) return;
            const savedItem = readEditorSaveResponse(response, isEditMode ? Number(id) : undefined);
            if (savedItem === null) {
                setSaveRecovery({ itemId: isEditMode ? Number(id) : null, reason: 'save' });
                notify(itemSaveRecoveryMessage('save'), 'info');
                return;
            }
            onSaveCommitted?.();

            // It is saved, and private, before anybody else gets to see it.
            if (own && !isEditMode && own.audience !== 'me') {
                if (savedItem.status !== 'publish') {
                    notify(
                        __(
                            'Saved as a draft, which only you see. Choose who else sees it once it is published.',
                            'free-library',
                        ),
                        'info',
                    );
                } else {
                    try {
                        await changeWorkAudience(
                            savedItem.id,
                            own.audience,
                            own.people,
                            session.nonce,
                            operation.signal,
                        );
                    } catch (failure) {
                        if (!current()) return;
                        notify(
                            sprintf(
                                /* translators: %s: what went wrong. */
                                __('Saved, but nobody else sees it yet. %s', 'free-library'),
                                audienceFailure(failure),
                            ),
                            'error',
                        );
                    }
                    if (!current()) return;
                }
            }

            if (isForcedPrivate) {
                let destination: CollectionSaveDestination | null = null;
                try {
                    const collection = await apiFetch<unknown>({
                        path: `collections/${parsedTargetCollectionId}?navigation_only=true`,
                        headers: { 'X-WP-Nonce': session.nonce },
                        signal: operation.signal,
                    });
                    destination = readCollectionSaveDestination(
                        collection,
                        parsedTargetCollectionId,
                        window.location.origin,
                    );
                } catch {
                    // An unavailable return destination cannot undo a committed save.
                }
                if (!current()) return;
                const collectionReturn =
                    !translationOf && itemStatus !== 'draft' && savedItem?.status !== 'pending';
                if (destination && (destination.kind === 'group' || collectionReturn)) {
                    window.location.href = destination.href;
                    return;
                }
            }
            if (translationOf && savedItem?.id) {
                // A new translation continues in its own editor so source
                // scope and provenance can be recorded on the saved draft.
                navigate(`/edit-item/${savedItem.id}`);
            } else if (onIssueSaved) {
                onIssueSaved(savedItem);
            } else if (itemStatus === 'draft' || savedItem?.status === 'pending') {
                navigate('/my-library?view=drafts');
            } else {
                navigate('/');
            }
        } catch (error) {
            if (!current()) return;
            const failedResponse = error as {
                code?: string;
                data?: {
                    item_id?: unknown;
                    recovery_item_id?: unknown;
                    save_committed?: unknown;
                    save_state?: unknown;
                    failed_step?: unknown;
                    name?: unknown;
                };
            } | null;
            const responseUnavailable =
                failedResponse?.code === 'item_save_response_failed' &&
                failedResponse.data?.save_committed === true;
            const partialSave =
                failedResponse?.data?.save_state === 'partial_or_unverified' &&
                (failedResponse.data.failed_step === 'authors' ||
                    failedResponse.data.failed_step === 'save');
            if (responseUnavailable || partialSave) {
                const recoveryItemId = partialSave
                    ? failedResponse?.data?.recovery_item_id
                    : failedResponse?.data?.item_id;
                const validRecoveryId =
                    typeof recoveryItemId === 'number' &&
                    Number.isSafeInteger(recoveryItemId) &&
                    recoveryItemId > 0 &&
                    (!isEditMode || recoveryItemId === Number(id));
                const reason = partialSave
                    ? failedResponse?.data?.failed_step === 'authors'
                        ? 'authors'
                        : 'save'
                    : 'response';
                setSaveRecovery({ itemId: validRecoveryId ? recoveryItemId : null, reason });
                notify(itemSaveRecoveryMessage(reason), 'info');
            } else if (
                typeof error === 'object' &&
                error !== null &&
                'code' in error &&
                error.code === 'item_revision_conflict'
            ) {
                setSaveConflict(true);
                notify(
                    __('This item changed elsewhere. Your draft is still here.', 'free-library'),
                    'error',
                );
            } else if (
                typeof error === 'object' &&
                error !== null &&
                'code' in error &&
                error.code === 'author_name_ambiguous'
            ) {
                const name = failedResponse?.data?.name;
                notify(
                    sprintf(
                        /* translators: %s: Name of several people. */
                        __(
                            'Nothing was saved. Several people here are called “%s”. Choose the one who is meant, then save again.',
                            'free-library',
                        ),
                        typeof name === 'string' ? name : '',
                    ),
                    'error',
                );
            } else if (
                typeof error === 'object' &&
                error !== null &&
                'code' in error &&
                error.code === 'library_youtube_conversion_required'
            ) {
                notify(
                    __(
                        'This item needs an explicit legacy YouTube conversion before its media can be changed.',
                        'free-library',
                    ),
                    'error',
                );
            } else {
                const message = itemSaveFailureMessage(error);
                console.error(error);
                notify(
                    message ?? __('Error saving item. Please try again.', 'free-library'),
                    'error',
                );
            }
        } finally {
            if (
                saveOperation.current === operation &&
                !operation.signal.aborted &&
                currentEditorScope.current === editorScope
            ) {
                setIsLoading(false);
                if (!isCurrentEditorSession(session)) {
                    setSaveRecovery({ itemId: null, reason: 'session' });
                }
            }
            if (saveOperation.current === operation) {
                saveOperation.current = null;
            }
        }
    };

    const reopenSavedItem = () => {
        if (saveRecovery === null) return;
        if (saveRecovery.itemId === null) navigate('/my-library');
        else if (isEditMode && Number(id) === saveRecovery.itemId) navigate(0);
        else navigate(`/edit-item/${saveRecovery.itemId}`, { replace: true });
    };
    const recoveryLabel =
        saveRecovery?.itemId === null
            ? __('Find item', 'free-library')
            : __('Reopen item', 'free-library');

    return {
        isLoading,
        saveConflict,
        setSaveConflict,
        saveRecovery,
        handleSubmit,
        reopenSavedItem,
        recoveryLabel,
    };
}
