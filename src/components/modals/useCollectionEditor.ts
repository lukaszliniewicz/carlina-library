import { useEffect, useLayoutEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { useSettings } from '../../contexts/SettingsContext';
import {
    CollectionMetadataFollowupError,
    updateCollectionMetadata,
} from '../../services/collectionMetadata';
import {
    COLLECTION_MEMBERSHIP_LIMIT,
    CollectionItem,
    CollectionMembershipFollowupError,
    EditableCollection,
    collectionMembershipIntent,
    mutateCollectionMembership,
    readCollectionItems,
    readEditableCollection,
} from '../../services/collectionMembership';
import { isWorkspaceRecord } from '../my-library/workspaceRecords';

interface EditorState {
    collection: EditableCollection | null;
    initial: EditableCollection | null;
    items: CollectionItem[];
    query: string;
    results: CollectionItem[];
    loading: boolean;
    searching: boolean;
    searchError: boolean;
    saving: boolean;
    refreshRequired: boolean;
    error: string;
    /** The server's publish rule for this collection: editor, or manager of its group. */
    canPublish: boolean;
}

const emptyState = (): EditorState => ({
    collection: null,
    initial: null,
    items: [],
    query: '',
    results: [],
    loading: true,
    searching: false,
    searchError: false,
    saving: false,
    refreshRequired: false,
    error: '',
    canPublish: false,
});

/** Own the direct-membership draft and all work started for this editor context. */
export function useCollectionEditor({
    isOpen,
    collectionId,
    onUpdate,
    onClose,
    canPublish = false,
}: {
    isOpen: boolean;
    collectionId: number;
    onUpdate: () => void;
    onClose: () => void;
    canPublish?: boolean;
}) {
    const settings = useSettings();
    const authenticated =
        Boolean(settings.is_logged_in) &&
        Number.isSafeInteger(Number(settings.user_id)) &&
        Number(settings.user_id) > 0;
    const scope = useMemo(
        () => ({
            isOpen,
            collectionId,
            user: settings.user_id,
            nonce: settings.rest_nonce,
            authenticated,
            canPublish,
        }),
        [isOpen, collectionId, settings.user_id, settings.rest_nonce, authenticated, canPublish],
    );
    const committed = useRef<typeof scope | null>(null);
    const saving = useRef<AbortController | null>(null);
    const [owned, setOwned] = useState({ scope, value: emptyState() });
    const state = owned.scope === scope ? owned.value : emptyState();

    useLayoutEffect(() => {
        committed.current = scope;
        return () => {
            committed.current = null;
            saving.current?.abort();
            saving.current = null;
        };
    }, [scope]);

    useEffect(() => {
        const controller = new AbortController();
        setOwned({ scope, value: emptyState() });
        if (!isOpen || !authenticated || !Number.isSafeInteger(collectionId) || collectionId <= 0) {
            setOwned({
                scope,
                value: {
                    ...emptyState(),
                    loading: false,
                    error: __('Collection details are unavailable.', 'free-library'),
                },
            });
            return;
        }
        void apiFetch<unknown>({
            path: `collections/${collectionId}?item_scope=direct`,
            signal: controller.signal,
        })
            .then((data) => {
                if (committed.current !== scope || controller.signal.aborted) return;
                const collection = readEditableCollection(data, collectionId);
                // update_authority() admits a Public patch from an editor or from
                // a manager of the collection's group. The same detail read says
                // which of those the current person is.
                const groupManaged =
                    isWorkspaceRecord(data) &&
                    Number(data.bp_group_id) > 0 &&
                    data.can_manage === true;
                setOwned({
                    scope,
                    value: {
                        ...emptyState(),
                        collection,
                        initial: collection,
                        items: collection.items,
                        loading: false,
                        canPublish: scope.canPublish || groupManaged,
                    },
                });
            })
            .catch(() => {
                if (committed.current !== scope || controller.signal.aborted) return;
                setOwned({
                    scope,
                    value: {
                        ...emptyState(),
                        loading: false,
                        error: __('Could not load collection details.', 'free-library'),
                    },
                });
            });
        return () => controller.abort();
    }, [scope, isOpen, collectionId, authenticated]);

    const update = (change: (previous: EditorState) => EditorState) => {
        if (committed.current !== scope || saving.current) return;
        setOwned((previous) =>
            previous.scope === scope && !previous.value.refreshRequired
                ? { scope, value: change(previous.value) }
                : previous,
        );
    };

    useEffect(() => {
        const query = state.query.trim();
        if (
            !isOpen ||
            !state.collection ||
            state.saving ||
            state.refreshRequired ||
            query.length < 3
        )
            return;
        const controller = new AbortController();
        const isCurrent = () => committed.current === scope && !controller.signal.aborted;
        setOwned((previous) =>
            previous.scope === scope
                ? { scope, value: { ...previous.value, searching: true, searchError: false } }
                : previous,
        );
        const timer = window.setTimeout(() => {
            void apiFetch<unknown>({
                path: `items?search=${encodeURIComponent(query)}&per_page=20&hierarchy=omit`,
                signal: controller.signal,
            })
                .then((data) => {
                    if (!isCurrent()) return;
                    const results = readCollectionItems(data);
                    setOwned((previous) =>
                        previous.scope === scope
                            ? {
                                  scope,
                                  value: {
                                      ...previous.value,
                                      searching: false,
                                      searchError: false,
                                      results: results.filter(
                                          (item) =>
                                              !previous.value.items.some(
                                                  (selected) => selected.id === item.id,
                                              ),
                                      ),
                                  },
                              }
                            : previous,
                    );
                })
                .catch(() => {
                    if (!isCurrent()) return;
                    setOwned((previous) =>
                        previous.scope === scope
                            ? {
                                  scope,
                                  value: {
                                      ...previous.value,
                                      searching: false,
                                      searchError: true,
                                      results: [],
                                  },
                              }
                            : previous,
                    );
                });
        }, 300);
        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [
        scope,
        isOpen,
        state.query,
        state.items,
        state.collection,
        state.saving,
        state.refreshRequired,
    ]);

    const save = async () => {
        const { collection, initial, items } = state;
        if (
            !isOpen ||
            !collection ||
            !initial ||
            state.refreshRequired ||
            saving.current ||
            committed.current !== scope
        )
            return;
        const title = collection.title.trim();
        const intent = collectionMembershipIntent(initial.items, items);
        if (
            !title ||
            intent.add_item_ids.length + intent.remove_item_ids.length > COLLECTION_MEMBERSHIP_LIMIT
        ) {
            update((previous) => ({
                ...previous,
                error: !title
                    ? __('Title is required.', 'free-library')
                    : __('Change no more than 200 items at a time.', 'free-library'),
            }));
            return;
        }
        // An unchanged Public is not resent: the server forbids a Public patch
        // from a member who cannot publish, even when nothing about it changes.
        const keepPublicVisibility =
            !state.canPublish &&
            collection.visibility === 'public' &&
            initial.visibility === 'public';
        const metadata = {
            title,
            description: collection.description,
            ...(keepPublicVisibility ? {} : { visibility: collection.visibility }),
            display_mode: collection.display_mode,
        };
        const metadataChanged = Object.entries(metadata).some(
            ([key, value]) => initial[key as keyof typeof metadata] !== value,
        );
        const membershipChanged = intent.add_item_ids.length + intent.remove_item_ids.length > 0;
        const controller = new AbortController();
        saving.current = controller;
        const isCurrent = () =>
            committed.current === scope &&
            saving.current === controller &&
            !controller.signal.aborted;
        setOwned({
            scope,
            value: { ...state, saving: true, searching: false, results: [], error: '' },
        });
        let detailsSaved = false;
        let started = false;
        let complete = false;
        let membersSaved = false;
        try {
            if (metadataChanged) {
                started = true;
                await updateCollectionMetadata(collectionId, metadata, controller.signal);
                if (!isCurrent()) return;
                detailsSaved = true;
            }
            if (membershipChanged) {
                started = true;
                await mutateCollectionMembership(collectionId, intent, controller.signal);
                if (!isCurrent()) return;
            }
            complete = true;
        } catch (error) {
            if (!isCurrent()) return;
            const detailsFollowup = error instanceof CollectionMetadataFollowupError;
            detailsSaved = detailsSaved || detailsFollowup;
            membersSaved = error instanceof CollectionMembershipFollowupError;
            setOwned((previous) => ({
                scope,
                value: {
                    ...previous.value,
                    saving: false,
                    refreshRequired: started,
                    error: detailsFollowup
                        ? membershipChanged
                            ? __(
                                  'Collection details were saved, but their refresh is incomplete. Item changes were not started. Close and reopen the collection.',
                                  'free-library',
                              )
                            : __(
                                  'Collection details were saved, but their refresh is incomplete. Close and reopen the collection.',
                                  'free-library',
                              )
                        : membersSaved
                          ? __(
                                'Collection members were saved, but the catalogue refresh is incomplete. Close and reopen the collection.',
                                'free-library',
                            )
                          : detailsSaved
                            ? __(
                                  'Collection details were saved. Item changes could not be confirmed. Close and reopen the collection before trying again.',
                                  'free-library',
                              )
                            : __(
                                  'The save could not be confirmed. Close and reopen the collection before trying again.',
                                  'free-library',
                              ),
                },
            }));
        } finally {
            if (isCurrent()) {
                saving.current = null;
                setOwned((previous) =>
                    previous.scope === scope
                        ? { scope, value: { ...previous.value, saving: false } }
                        : previous,
                );
            }
        }
        if (committed.current !== scope || controller.signal.aborted) return;
        // A view callback cannot turn an acknowledged write into a retryable save.
        if (complete || detailsSaved || membersSaved) {
            try {
                onUpdate();
                if (complete && committed.current === scope) onClose();
            } catch {
                if (committed.current !== scope) return;
                setOwned((previous) => ({
                    scope,
                    value: {
                        ...previous.value,
                        refreshRequired: true,
                        error: __(
                            'Changes were saved, but the view could not be refreshed. Close and reopen the collection.',
                            'free-library',
                        ),
                    },
                }));
            }
        }
    };

    return {
        ...state,
        canPublish: canPublish || state.canPublish,
        scope,
        save,
        setCollection: (collection: EditableCollection) =>
            update((previous) => ({ ...previous, collection })),
        setQuery: (query: string) =>
            update((previous) => ({
                ...previous,
                query,
                results: [],
                searchError: false,
                searching: query.trim().length >= 3,
            })),
        addItem: (item: CollectionItem) =>
            update((previous) => ({
                ...previous,
                items: previous.items.some((selected) => selected.id === item.id)
                    ? previous.items
                    : [...previous.items, item],
                query: '',
                results: [],
                searching: false,
            })),
        removeItem: (id: number) =>
            update((previous) => ({
                ...previous,
                items: previous.items.filter((item) => item.id !== id),
            })),
    };
}
