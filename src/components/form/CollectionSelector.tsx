import { useId, useState, useCallback, useLayoutEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useSettings } from '../../contexts/SettingsContext';
import { useNotifications } from '../../contexts/NotificationsContext';
import { readEditorSession } from '../../utils/editorSession';
import { useCollectionCreation } from '../../hooks/useCollectionCreation';
import { useCollectionChoices } from './useCollectionChoices';

interface CollectionSelectorProps {
    selectedCollections: number[]; // Array of collection IDs
    onChange: (selected: number[]) => void;
    lockedCollectionIds?: number[];
    hideCreate?: boolean;
}

const CollectionSelector = ({
    selectedCollections,
    onChange,
    lockedCollectionIds = [],
    hideCreate = false,
}: CollectionSelectorProps) => {
    const idPrefix = useId();
    const [newCollectionTitle, setNewCollectionTitle] = useState('');
    const settings = useSettings();
    const { notify } = useNotifications();
    const session = readEditorSession(settings);
    const normalizedSelectedCollections = Array.from(
        new Set(selectedCollections.filter((id) => Number.isSafeInteger(id) && id > 0)),
    );
    const lockedCollectionIdSet = new Set(
        lockedCollectionIds.filter((id) => Number.isSafeInteger(id) && id > 0),
    );
    const contextKey = JSON.stringify([
        session.isLoggedIn,
        session.userId,
        session.nonce,
        settings.rest_url,
        hideCreate,
        [...lockedCollectionIdSet].sort((a, b) => a - b),
    ]);
    const choices = useCollectionChoices(contextKey);
    const latestSelection = useRef({ ids: normalizedSelectedCollections, onChange });
    useLayoutEffect(() => {
        latestSelection.current = { ids: normalizedSelectedCollections, onChange };
    });
    const clearTitle = useCallback(() => setNewCollectionTitle(''), []);
    const canCreate =
        !hideCreate && session.isLoggedIn && session.userId > 0 && choices.status === 'ready';
    const creation = useCollectionCreation({
        contextKey,
        enabled: canCreate,
        input: {
            title: newCollectionTitle,
            description: '',
            parent_id: 0,
            visibility: 'private',
            display_mode: 'items',
        },
        onContextChange: clearTitle,
        onCreated: ({ id, followup }) => {
            if (!choices.current()) return;
            clearTitle();
            const selected = latestSelection.current;
            selected.onChange([...new Set([...selected.ids, id])]);
            if (followup !== 'complete')
                notify(
                    followup === 'cache'
                        ? __(
                              'The collection was created, but the catalogue refresh is incomplete.',
                              'free-library',
                          )
                        : __(
                              'The collection was created, but its details could not be refreshed.',
                              'free-library',
                          ),
                    'info',
                );
        },
        onRefused: () => {
            if (choices.current())
                notify(
                    __(
                        'The collection could not be created. Check the details and your permissions before trying again.',
                        'free-library',
                    ),
                    'error',
                );
        },
        onReviewRequired: () => {
            if (choices.current())
                notify(
                    __(
                        'Creation could not be confirmed. Review the collection list before starting another.',
                        'free-library',
                    ),
                    'error',
                );
        },
        onRefreshFailure: () => {
            if (choices.current())
                notify(__('The collection list could not be refreshed.', 'free-library'), 'error');
        },
        reload: choices.reload,
    });
    const handleCheck = (id: number, checked: boolean) => {
        if (!choices.current() || choices.status !== 'ready') return;
        if (checked) {
            onChange([...new Set([...normalizedSelectedCollections, id])]);
        } else {
            if (lockedCollectionIdSet.has(id)) return;
            onChange(normalizedSelectedCollections.filter((cid) => cid !== id));
        }
    };
    const handleCreate = () => {
        if (choices.current()) void creation.create();
    };

    return (
        <div className="space-y-4">
            {choices.status !== 'ready' && (
                <div role="status" className="text-sm fl-text-muted">
                    {choices.status === 'loading'
                        ? __('Loading collections...', 'free-library')
                        : __('Collections could not be loaded.', 'free-library')}
                    {choices.status !== 'loading' && (
                        <button
                            type="button"
                            className="ms-2 fl-text-link underline"
                            onClick={
                                choices.status === 'session'
                                    ? () => window.location.reload()
                                    : () => void choices.reload().catch(() => undefined)
                            }
                        >
                            {choices.status === 'session'
                                ? __('Reload library', 'free-library')
                                : __('Retry', 'free-library')}
                        </button>
                    )}
                </div>
            )}
            <div className="free-library-collection-selector border fl-border-control-border rounded p-4 max-h-60 overflow-y-auto fl-bg-surface">
                {choices.rows.length > 0 ? (
                    choices.rows.map((col) => (
                        <div key={col.id} className="mb-1 flex items-center justify-between">
                            <label
                                htmlFor={`${idPrefix}-collection-${col.id}`}
                                className="flex items-center"
                            >
                                <input
                                    id={`${idPrefix}-collection-${col.id}`}
                                    type="checkbox"
                                    checked={normalizedSelectedCollections.includes(col.id)}
                                    onChange={(e) => handleCheck(col.id, e.target.checked)}
                                    disabled={
                                        choices.status !== 'ready' ||
                                        lockedCollectionIdSet.has(col.id)
                                    }
                                    className="mr-2 h-4 w-4 fl-text-link fl-border-control-border rounded focus:fl-ring-focus disabled:opacity-60 disabled:cursor-not-allowed"
                                />
                                <span className="text-sm fl-text-text">{col.title}</span>
                            </label>
                            <div className="ml-2 flex items-center gap-1">
                                {lockedCollectionIdSet.has(col.id) && (
                                    <span className="text-[10px] uppercase font-bold fl-text-link fl-bg-selection px-1.5 py-0.5 rounded border fl-border-border flex-shrink-0">
                                        {__('Locked', 'free-library')}
                                    </span>
                                )}
                                {col.visibility === 'private' && (
                                    <span className="text-[10px] uppercase font-bold fl-bg-warning-surface fl-text-warning px-1.5 py-0.5 rounded border fl-border-border flex-shrink-0">
                                        {__('Private', 'free-library')}
                                    </span>
                                )}
                            </div>
                        </div>
                    ))
                ) : choices.status === 'ready' ? (
                    <p className="text-sm fl-text-muted italic">
                        {__('No collections available.', 'free-library')}
                    </p>
                ) : null}
            </div>

            {choices.rows.length === 100 && (
                <p className="text-sm fl-text-muted">
                    {__('Only the first 100 collections are shown.', 'free-library')}
                </p>
            )}

            {!hideCreate && creation.needsReview && (
                <div role="status" className="text-sm fl-text-warning">
                    <p>
                        {__(
                            'Creation could not be confirmed. Review the collection list before starting another.',
                            'free-library',
                        )}
                    </p>
                    <button
                        type="button"
                        className="fl-text-link underline"
                        disabled={choices.status !== 'ready'}
                        onClick={() => {
                            if (choices.current() && creation.reset()) clearTitle();
                        }}
                    >
                        {__('Start a new collection', 'free-library')}
                    </button>
                </div>
            )}

            {!hideCreate && (
                <div className="fl-bg-sunken p-3 rounded border fl-border-border flex gap-2 items-center">
                    <input
                        type="text"
                        value={newCollectionTitle}
                        disabled={creation.isCreating || creation.needsReview || !canCreate}
                        onChange={(e) => setNewCollectionTitle(e.target.value)}
                        aria-label={__('New private collection title', 'free-library')}
                        placeholder={__('New Private Collection Title...', 'free-library')}
                        className="flex-grow p-2 text-sm border fl-border-control-border rounded focus:fl-border-focus focus:fl-ring-focus"
                        onKeyDown={(e) => {
                            if (e.key === 'Enter') {
                                e.preventDefault();
                                handleCreate();
                            }
                        }}
                    />
                    <button
                        type="button"
                        onClick={handleCreate}
                        disabled={
                            creation.isCreating ||
                            creation.needsReview ||
                            !canCreate ||
                            !newCollectionTitle.trim()
                        }
                        className="button button-primary whitespace-nowrap text-sm"
                    >
                        {creation.isCreating
                            ? __('Creating...', 'free-library')
                            : __('Create', 'free-library')}
                    </button>
                </div>
            )}
        </div>
    );
};

export default CollectionSelector;
