import { __, _n, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import Modal from '../Modal';
import SelectField from '../ui/SelectField';
import { primaryButtonClass, secondaryButtonClass } from '../ui/buttonStyles';

export interface CollectionSeedBook {
    readonly id: number;
    readonly title: string;
}

interface CreateCollectionDialogProps {
    isOpen: boolean;
    onClose: () => void;
    title: string;
    onTitleChange: (value: string) => void;
    description: string;
    onDescriptionChange: (value: string) => void;
    visibility: 'private' | 'public';
    onVisibilityChange: (value: 'private' | 'public') => void;
    displayMode: 'items' | 'subcollections';
    onDisplayModeChange: (value: 'items' | 'subcollections') => void;
    /** Only editors may make a collection public; the server enforces the same rule. */
    canPublish: boolean;
    /** Books chosen in My Books, added once the collection exists. */
    seedBooks: readonly CollectionSeedBook[];
    isCreating: boolean;
    needsReview: boolean;
    onCreate: () => void;
}

const SEED_PREVIEW = 5;
const field =
    'mt-1.5 block w-full rounded-md border fl-border-control-border fl-bg-surface px-3 text-base fl-text-text shadow-sm focus:fl-border-focus focus:outline-none focus:ring-1 focus:fl-ring-focus';

/** Name a collection, optionally from a selection of books that it then holds. */
export default function CreateCollectionDialog({
    isOpen,
    onClose,
    title,
    onTitleChange,
    description,
    onDescriptionChange,
    visibility,
    onVisibilityChange,
    displayMode,
    onDisplayModeChange,
    canPublish,
    seedBooks,
    isCreating,
    needsReview,
    onCreate,
}: CreateCollectionDialogProps) {
    const [showOptions, setShowOptions] = useState(false);
    const fromSelection = seedBooks.length > 0;
    // The dialog stays mounted between openings: one close path collapses the
    // extra options whether it is the Modal's or the Cancel button's.
    const close = () => {
        setShowOptions(false);
        onClose();
    };
    return (
        <Modal
            title={__('New collection', 'free-library')}
            isOpen={isOpen}
            onClose={close}
            trapFocus
        >
            <div className="space-y-4" aria-busy={isCreating}>
                {needsReview && (
                    <p role="alert">
                        {__('Review the collection list before starting another.', 'free-library')}
                    </p>
                )}
                <label htmlFor="create-collection-title" className="block text-sm font-bold">
                    {__('Name', 'free-library')}
                    <input
                        id="create-collection-title"
                        disabled={isCreating}
                        type="text"
                        value={title}
                        onChange={(event) => onTitleChange(event.target.value)}
                        className={`${field} h-11`}
                    />
                </label>
                <label htmlFor="create-collection-description" className="block text-sm font-bold">
                    {__('Description', 'free-library')}{' '}
                    <span className="font-normal fl-text-muted">
                        {__('(optional)', 'free-library')}
                    </span>
                    <textarea
                        id="create-collection-description"
                        disabled={isCreating}
                        rows={2}
                        value={description}
                        onChange={(event) => onDescriptionChange(event.target.value)}
                        className={`${field} resize-y py-2`}
                    />
                </label>
                {canPublish && (
                    <fieldset className="m-0 border-0 p-0">
                        <legend className="p-0 text-sm font-bold">
                            {__('Who can see it', 'free-library')}
                        </legend>
                        {(
                            [
                                ['private', __('Private', 'free-library')],
                                ['public', __('Anyone with access to the Library', 'free-library')],
                            ] as const
                        ).map(([value, label]) => (
                            <label
                                key={value}
                                htmlFor={`create-collection-visibility-${value}`}
                                className="mt-1 flex min-h-[44px] items-center gap-3 text-sm"
                            >
                                <input
                                    id={`create-collection-visibility-${value}`}
                                    type="radio"
                                    name="create-collection-visibility"
                                    value={value}
                                    disabled={isCreating}
                                    checked={visibility === value}
                                    onChange={() => onVisibilityChange(value)}
                                    className="h-[18px] w-[18px]"
                                />
                                {label}
                            </label>
                        ))}
                    </fieldset>
                )}
                {fromSelection && (
                    <div className="rounded-lg border fl-border-border fl-bg-sunken p-3">
                        <p className="m-0 text-sm font-bold">
                            {seedBooks.length === 1
                                ? __('This book will be added', 'free-library')
                                : sprintf(
                                      /* translators: %d: number of books chosen in My Books. */
                                      _n(
                                          'These %d books will be added',
                                          'These %d books will be added',
                                          seedBooks.length,
                                          'free-library',
                                      ),
                                      seedBooks.length,
                                  )}
                        </p>
                        <ul className="m-0 mt-1.5 list-none space-y-1 p-0 text-sm">
                            {seedBooks.slice(0, SEED_PREVIEW).map((book) => (
                                <li key={book.id} className="truncate">
                                    {book.title}
                                </li>
                            ))}
                            {seedBooks.length > SEED_PREVIEW && (
                                <li className="fl-text-muted">
                                    {sprintf(
                                        /* translators: %d: number of further books not listed. */
                                        _n(
                                            'and %d more',
                                            'and %d more',
                                            seedBooks.length - SEED_PREVIEW,
                                            'free-library',
                                        ),
                                        seedBooks.length - SEED_PREVIEW,
                                    )}
                                </li>
                            )}
                        </ul>
                    </div>
                )}
                {!fromSelection && (
                    <div>
                        <button
                            type="button"
                            aria-expanded={showOptions}
                            onClick={() => setShowOptions((open) => !open)}
                            className="min-h-[44px] text-sm font-bold fl-text-link hover:underline"
                        >
                            {__('More options', 'free-library')}
                        </button>
                        {showOptions && (
                            <label
                                htmlFor="create-collection-display"
                                className="block text-sm font-bold"
                            >
                                {__('Holds', 'free-library')}
                                <SelectField
                                    id="create-collection-display"
                                    disabled={isCreating}
                                    value={displayMode}
                                    onChange={(event) =>
                                        onDisplayModeChange(
                                            event.target.value as 'items' | 'subcollections',
                                        )
                                    }
                                    className={`${field} h-11`}
                                >
                                    <option value="items">
                                        {__('Books and other items', 'free-library')}
                                    </option>
                                    <option value="subcollections">
                                        {__('Other collections', 'free-library')}
                                    </option>
                                </SelectField>
                            </label>
                        )}
                    </div>
                )}
                <div className="flex flex-wrap justify-end gap-2.5 border-t fl-border-border pt-4">
                    <button type="button" onClick={close} className={secondaryButtonClass}>
                        {__('Cancel', 'free-library')}
                    </button>
                    <button
                        type="button"
                        onClick={onCreate}
                        disabled={!title.trim() || isCreating || needsReview}
                        className={primaryButtonClass}
                    >
                        {isCreating
                            ? __('Creating...', 'free-library')
                            : __('Create collection', 'free-library')}
                    </button>
                </div>
            </div>
        </Modal>
    );
}
