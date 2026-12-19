import { useState, useEffect, useLayoutEffect, useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import Modal from '../Modal';
import Icon from '../Icon';
import SearchField from '../ui/SearchField';
import SelectField from '../ui/SelectField';
import { primaryButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import { withShareTokenFragment } from '../../hooks/useShareToken';
import { useCollectionEditor } from './useCollectionEditor';

interface Props {
    isOpen: boolean;
    onClose: () => void;
    collectionId: number;
    onUpdate: () => void;
    /** Only members who may publish may choose Public; the server enforces the same rule. */
    canPublish?: boolean;
}

const EditCollectionModal = ({
    isOpen,
    onClose,
    collectionId,
    onUpdate,
    canPublish = false,
}: Props) => {
    const editor = useCollectionEditor({ isOpen, onClose, collectionId, onUpdate, canPublish });
    const {
        collection,
        items,
        results: searchResults,
        query: searchQuery,
        loading: isLoading,
        searching: isSearching,
        searchError: hasSearchError,
        saving: isSaving,
        refreshRequired,
        error,
        scope,
        canPublish: canPublishCollection,
        setCollection,
        setQuery: setSearchQuery,
        addItem,
        removeItem,
        save: handleSave,
    } = editor;
    const disabled = isSaving || refreshRequired;
    const [copyState, setCopyState] = useState({ scope, copied: false });
    const copyScope = useRef<typeof scope | null>(null);
    const copyTimer = useRef<number | undefined>();
    const copiedLink = copyState.scope === scope && copyState.copied;
    useLayoutEffect(() => {
        copyScope.current = scope;
        return () => {
            copyScope.current = null;
        };
    }, [scope]);
    useEffect(() => () => window.clearTimeout(copyTimer.current), [scope]);

    const getCollectionUrl = () => {
        if (!collection) return '';
        // A relative collection route is not a shareable canonical URL. The
        // backend deliberately leaves permalinks empty while a fresh install
        // has no adopted catalogue page.
        const baseUrl = String(collection.permalink || '').trim();
        if (!baseUrl) return '';
        if (collection.visibility === 'private' && collection.sharing_token) {
            return withShareTokenFragment(baseUrl, collection.sharing_token);
        }
        return baseUrl;
    };

    const handleCopyCollectionUrl = () => {
        const collectionUrl = getCollectionUrl();
        if (!collectionUrl || typeof navigator === 'undefined' || !navigator.clipboard) return;

        navigator.clipboard
            .writeText(collectionUrl)
            .then(() => {
                if (copyScope.current !== scope) return;
                window.clearTimeout(copyTimer.current);
                setCopyState({ scope, copied: true });
                copyTimer.current = window.setTimeout(() => {
                    if (copyScope.current === scope) setCopyState({ scope, copied: false });
                }, 2000);
            })
            .catch((err) => console.error('Failed to copy collection link:', err));
    };

    return (
        <Modal
            title={__('Manage Collection', 'free-library')}
            isOpen={isOpen}
            onClose={isSaving ? () => {} : onClose}
            className="free-library-modal-large"
            trapFocus
        >
            {isLoading ? (
                <div className="p-8 text-center fl-text-muted">
                    {__('Loading collection...', 'free-library')}
                </div>
            ) : !collection ? (
                <div className="p-8 text-center fl-text-danger">
                    {error || __('Collection details are unavailable.', 'free-library')}
                </div>
            ) : (
                <div className="space-y-5">
                    {error && (
                        <div className="rounded border fl-border-danger fl-bg-danger-surface p-3 text-sm font-medium fl-text-danger">
                            {error}
                        </div>
                    )}

                    <section className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_18rem]">
                        <div className="space-y-3">
                            <label htmlFor="edit-collection-title" className="block">
                                <span className="mb-1 block text-xs font-bold uppercase tracking-wide fl-text-muted">
                                    {__('Title', 'free-library')}
                                </span>
                                <input
                                    id="edit-collection-title"
                                    disabled={disabled}
                                    type="text"
                                    className="h-10 w-full rounded border fl-border-control-border fl-bg-surface px-3 text-sm fl-text-text shadow-sm focus:fl-border-focus focus:outline-none focus:ring-1 focus:fl-ring-focus"
                                    value={collection.title || ''}
                                    onChange={(e) =>
                                        setCollection({ ...collection, title: e.target.value })
                                    }
                                />
                            </label>
                            <label htmlFor="edit-collection-description" className="block">
                                <span className="mb-1 block text-xs font-bold uppercase tracking-wide fl-text-muted">
                                    {__('Description', 'free-library')}
                                </span>
                                <textarea
                                    id="edit-collection-description"
                                    disabled={disabled}
                                    className="min-h-28 w-full resize-y rounded border fl-border-control-border fl-bg-surface px-3 py-2 text-sm fl-text-text shadow-sm focus:fl-border-focus focus:outline-none focus:ring-1 focus:fl-ring-focus"
                                    value={collection.description || ''}
                                    onChange={(e) =>
                                        setCollection({
                                            ...collection,
                                            description: e.target.value,
                                        })
                                    }
                                    placeholder={__(
                                        'Describe the purpose or scope of this collection.',
                                        'free-library',
                                    )}
                                />
                            </label>
                        </div>
                        <div className="space-y-3 rounded border fl-border-border fl-bg-sunken p-3">
                            <label htmlFor="edit-collection-visibility" className="block">
                                <span className="mb-1 block text-xs font-bold uppercase tracking-wide fl-text-muted">
                                    {__('Visibility', 'free-library')}
                                </span>
                                <SelectField
                                    id="edit-collection-visibility"
                                    disabled={disabled}
                                    value={collection.visibility || 'private'}
                                    onChange={(e) =>
                                        setCollection({
                                            ...collection,
                                            visibility:
                                                e.target.value === 'public' ? 'public' : 'private',
                                        })
                                    }
                                    className="h-10 w-full rounded border fl-border-control-border fl-bg-surface px-3 text-sm fl-text-text shadow-sm focus:fl-border-focus focus:outline-none focus:ring-1 focus:fl-ring-focus"
                                >
                                    <option value="private">{__('Private', 'free-library')}</option>
                                    {(canPublishCollection ||
                                        collection.visibility === 'public') && (
                                        <option value="public">
                                            {__('Public', 'free-library')}
                                        </option>
                                    )}
                                </SelectField>
                            </label>
                            <label htmlFor="edit-collection-display" className="block">
                                <span className="mb-1 block text-xs font-bold uppercase tracking-wide fl-text-muted">
                                    {__('Display', 'free-library')}
                                </span>
                                <SelectField
                                    id="edit-collection-display"
                                    disabled={disabled}
                                    value={collection.display_mode || 'items'}
                                    onChange={(e) =>
                                        setCollection({
                                            ...collection,
                                            display_mode:
                                                e.target.value === 'subcollections'
                                                    ? 'subcollections'
                                                    : 'items',
                                        })
                                    }
                                    className="h-10 w-full rounded border fl-border-control-border fl-bg-surface px-3 text-sm fl-text-text shadow-sm focus:fl-border-focus focus:outline-none focus:ring-1 focus:fl-ring-focus"
                                >
                                    <option value="items">{__('Items', 'free-library')}</option>
                                    <option value="subcollections">
                                        {__('Subcollections', 'free-library')}
                                    </option>
                                </SelectField>
                            </label>
                            <div className="rounded border fl-border-border fl-bg-surface p-2">
                                <div className="flex items-center justify-between gap-2 text-xs font-semibold fl-text-muted">
                                    <span>{__('Items', 'free-library')}</span>
                                    <span>{items.length}</span>
                                </div>
                                {getCollectionUrl() && (
                                    <div className="mt-2 flex flex-wrap gap-2">
                                        <a
                                            href={getCollectionUrl()}
                                            target="_blank"
                                            rel="noreferrer"
                                            className={secondaryButtonClass}
                                        >
                                            <Icon name="external" className="mr-1 align-middle" />
                                            {__('View', 'free-library')}
                                        </a>
                                        <button
                                            type="button"
                                            onClick={handleCopyCollectionUrl}
                                            className={secondaryButtonClass}
                                        >
                                            <Icon name="clipboard" className="mr-1 align-middle" />
                                            {copiedLink
                                                ? __('Copied', 'free-library')
                                                : __('Copy link', 'free-library')}
                                        </button>
                                    </div>
                                )}
                            </div>
                        </div>
                    </section>

                    <section className="border-t fl-border-border pt-4">
                        <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
                            <h5 className="text-sm font-bold uppercase tracking-wider fl-text-muted">
                                {__('Manage Items', 'free-library')}
                            </h5>
                            <span className="text-xs font-medium fl-text-muted">
                                {items.length}
                            </span>
                        </div>

                        <div className="relative mb-4">
                            <SearchField
                                type="search"
                                aria-label={__('Search resources to add', 'free-library')}
                                disabled={disabled}
                                inputClassName="h-10 rounded border fl-border-control-border fl-bg-surface pr-3 text-sm fl-text-text shadow-sm focus:fl-border-focus focus:outline-none focus:ring-1 focus:fl-ring-focus"
                                placeholder={__('Search resources to add...', 'free-library')}
                                value={searchQuery}
                                onChange={(e) => setSearchQuery(e.target.value)}
                            />
                            {searchQuery.trim().length > 0 && searchQuery.trim().length < 3 && (
                                <p className="mt-1 text-xs fl-text-muted">
                                    {__('Type at least 3 characters to search.', 'free-library')}
                                </p>
                            )}
                            {(searchResults.length > 0 ||
                                isSearching ||
                                searchQuery.trim().length >= 3) && (
                                <ul className="absolute z-10 mt-1 max-h-56 w-full overflow-y-auto rounded border fl-border-border fl-bg-surface shadow-lg">
                                    {isSearching && (
                                        <li className="p-3 text-sm fl-text-muted">
                                            {__('Searching...', 'free-library')}
                                        </li>
                                    )}
                                    {!isSearching &&
                                        searchResults.map((res) => (
                                            <li key={res.id}>
                                                <button
                                                    type="button"
                                                    className="flex w-full cursor-pointer items-center justify-between gap-3 p-3 text-sm hover:fl-bg-sunken text-left"
                                                    onClick={() => addItem(res)}
                                                    disabled={disabled}
                                                >
                                                    <span className="min-w-0 flex-1 truncate font-medium fl-text-text">
                                                        {res.title}
                                                    </span>
                                                    <Icon
                                                        name="plus-alt2"
                                                        className="flex-shrink-0 fl-text-link"
                                                    />
                                                </button>
                                            </li>
                                        ))}
                                    {!isSearching && searchResults.length === 0 && (
                                        <li className="p-3 text-sm fl-text-muted">
                                            {hasSearchError
                                                ? __(
                                                      'Search failed. Please try again.',
                                                      'free-library',
                                                  )
                                                : __(
                                                      'No matching resources found.',
                                                      'free-library',
                                                  )}
                                        </li>
                                    )}
                                </ul>
                            )}
                        </div>

                        <ul className="max-h-72 overflow-y-auto rounded border fl-border-border fl-bg-sunken divide-y divide-fl-border-border">
                            {items.map((item) => (
                                <li
                                    key={item.id}
                                    className="flex items-center justify-between gap-3 fl-bg-surface p-3"
                                >
                                    <span className="min-w-0 flex-1 truncate text-sm font-medium fl-text-text">
                                        {item.title || __('Untitled resource', 'free-library')}
                                    </span>
                                    <button
                                        type="button"
                                        className="inline-flex h-8 w-8 flex-shrink-0 items-center justify-center rounded border fl-border-danger fl-bg-surface fl-text-danger hover:fl-bg-danger-surface"
                                        onClick={() => removeItem(item.id)}
                                        disabled={disabled}
                                        aria-label={sprintf(
                                            /* translators: %s: item title. */
                                            __('Remove %s from the collection', 'free-library'),
                                            item.title || __('Untitled resource', 'free-library'),
                                        )}
                                        title={__('Remove item', 'free-library')}
                                    >
                                        <Icon name="no-alt" className="text-base" />
                                    </button>
                                </li>
                            ))}
                            {items.length === 0 && (
                                <li className="p-4 text-center fl-text-muted">
                                    {__('No items in this collection.', 'free-library')}
                                </li>
                            )}
                        </ul>
                    </section>

                    <div className="flex flex-wrap justify-end gap-2 border-t fl-border-border pt-4">
                        <button
                            className={secondaryButtonClass}
                            onClick={onClose}
                            disabled={isSaving}
                        >
                            {__('Cancel', 'free-library')}
                        </button>
                        <button
                            className={primaryButtonClass}
                            onClick={handleSave}
                            disabled={disabled || !collection.title.trim()}
                        >
                            {isSaving
                                ? __('Saving...', 'free-library')
                                : __('Save Changes', 'free-library')}
                        </button>
                    </div>
                </div>
            )}
        </Modal>
    );
};
export default EditCollectionModal;
