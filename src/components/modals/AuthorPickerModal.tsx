import { useId } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import Modal from '../Modal';
import EditAuthorModal from './EditAuthorModal';
import Icon from '../Icon';
import SearchField from '../ui/SearchField';
import { primaryButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import { useAuthorPicker } from './useAuthorPicker';
import type { AuthorSearchResult, AuthorSelection } from '../../utils/authorRecords';

interface Props {
    isOpen: boolean;
    selectionScope: string;
    onClose: () => void;
    onSelect: (author: AuthorSelection) => void;
    initialSearchTerm?: string;
}

const tellsApart = ({ years, other_names: others, note }: AuthorSearchResult) =>
    [
        years,
        others &&
            sprintf(
                /* translators: %s: Names. */
                __('Also known as: %s', 'free-library'),
                others.join(', '),
            ),
        note,
    ]
        .filter(Boolean)
        .join(' · ');

const AuthorPickerModal = ({
    isOpen,
    selectionScope,
    onClose,
    onSelect,
    initialSearchTerm = '',
}: Props) => {
    const searchId = useId();
    const picker = useAuthorPicker(isOpen, selectionScope, initialSearchTerm);
    const { result, creating } = picker;
    const close = () => {
        picker.dismiss();
        onClose();
    };
    const select = (author: AuthorSelection) => {
        onSelect(author);
        onClose();
    };
    return (
        <>
            <Modal
                title={__('Select Author', 'free-library')}
                isOpen={isOpen && !creating}
                onClose={close}
                className="free-library-modal-large"
                trapFocus
            >
                <div className="min-h-[300px] space-y-4">
                    <label htmlFor={searchId} className="block font-bold">
                        {__('Author name', 'free-library')}
                    </label>
                    <SearchField
                        id={searchId}
                        inputClassName="p-2 border fl-border-control-border rounded"
                        placeholder={__('Search by name...', 'free-library')}
                        value={picker.query}
                        onChange={(event) => picker.setQuery(event.target.value)}
                    />

                    <div className="space-y-2 max-h-[400px] overflow-y-auto" aria-live="polite">
                        {result.status === 'idle' && (
                            <p className="p-4 text-center fl-text-muted">
                                {__('Enter at least two characters to search.', 'free-library')}
                            </p>
                        )}
                        {result.status === 'idle' && picker.query.trim().length === 1 && (
                            <div className="flex justify-center gap-3">
                                <button
                                    type="button"
                                    className={secondaryButtonClass}
                                    onClick={() => picker.quickAdd(select)}
                                >
                                    {__('Quick Add', 'free-library')} ({picker.query.trim()})
                                </button>
                                <button
                                    type="button"
                                    className={primaryButtonClass}
                                    onClick={picker.startCreation}
                                >
                                    {__('Add with Details', 'free-library')}
                                </button>
                            </div>
                        )}
                        {result.status === 'searching' && (
                            <p className="p-4 text-center fl-text-muted">
                                {__('Searching...', 'free-library')}
                            </p>
                        )}
                        {(result.status === 'error' || result.status === 'verification-error') && (
                            <div className="p-4 text-center">
                                <p role="alert">
                                    {result.status === 'verification-error'
                                        ? __(
                                              'Author details could not be verified. Search again before selecting.',
                                              'free-library',
                                          )
                                        : __(
                                              'Authors could not be loaded. Please try again.',
                                              'free-library',
                                          )}
                                </p>
                                <button
                                    type="button"
                                    className={`${secondaryButtonClass} mt-3`}
                                    onClick={picker.retry}
                                >
                                    {__('Retry search', 'free-library')}
                                </button>
                            </div>
                        )}
                        {result.status === 'ready' && (
                            <>
                                {result.authors.map((author) => (
                                    <button
                                        type="button"
                                        key={author.id}
                                        className="w-full flex items-center justify-between p-3 border fl-border-border rounded hover:fl-bg-selection hover:fl-border-control-border cursor-pointer transition-colors text-left"
                                        onClick={() => picker.select(author, select)}
                                    >
                                        <div className="flex items-center gap-3">
                                            {author.photo_url ? (
                                                <img
                                                    src={author.photo_url}
                                                    alt=""
                                                    loading="lazy"
                                                    decoding="async"
                                                    width={40}
                                                    height={40}
                                                    className="w-10 h-10 rounded-full object-cover"
                                                />
                                            ) : (
                                                <div className="w-10 h-10 rounded-full fl-bg-sunken flex items-center justify-center fl-text-muted">
                                                    <Icon name="businessman" />
                                                </div>
                                            )}
                                            <div>
                                                <div className="font-bold fl-text-text">
                                                    {author.name}
                                                </div>
                                                <div className="text-xs fl-text-muted">
                                                    {author.author_type === 'network'
                                                        ? __('WordPress user', 'free-library')
                                                        : author.author_type === 'custom'
                                                          ? __('Custom Profile', 'free-library')
                                                          : __('Author profile', 'free-library')}
                                                    {author.author_type === 'network' &&
                                                        author.network_user_name &&
                                                        ` (${author.network_user_name})`}
                                                </div>
                                                {tellsApart(author) && (
                                                    <div className="text-xs fl-text-muted">
                                                        {tellsApart(author)}
                                                    </div>
                                                )}
                                            </div>
                                        </div>
                                        <span className="inline-flex min-h-[28px] flex-none items-center rounded-md border fl-border-control-border fl-bg-surface px-3 text-sm font-bold fl-text-text">
                                            {__('Select', 'free-library')}
                                        </span>
                                    </button>
                                ))}
                                {result.authors.length === 0 ? (
                                    <div className="text-center py-8">
                                        <p className="fl-text-muted mb-4">
                                            {__('No authors found.', 'free-library')}
                                        </p>
                                        <div className="flex justify-center gap-3">
                                            <button
                                                type="button"
                                                className={secondaryButtonClass}
                                                onClick={() => picker.quickAdd(select)}
                                            >
                                                {__('Quick Add', 'free-library')}{' '}
                                                <span className="fl-text-muted text-xs ml-1">
                                                    ({picker.query.trim()})
                                                </span>
                                            </button>
                                            <button
                                                type="button"
                                                className={primaryButtonClass}
                                                onClick={picker.startCreation}
                                            >
                                                {__('Add with Details', 'free-library')}
                                            </button>
                                        </div>
                                    </div>
                                ) : (
                                    <div className="pt-4 border-t fl-border-border text-center">
                                        <button
                                            type="button"
                                            className="fl-text-link hover:underline text-sm font-medium"
                                            onClick={picker.startCreation}
                                        >
                                            {__('Create new author profile', 'free-library')} &rarr;
                                        </button>
                                    </div>
                                )}
                            </>
                        )}
                    </div>
                </div>
            </Modal>
            {isOpen && creating && (
                <EditAuthorModal
                    key={creating.query}
                    isOpen={true}
                    initialName={creating.query}
                    onClose={() => picker.closeCreation(creating)}
                    onSuccess={(value: unknown) => picker.acceptCreation(creating, value, select)}
                />
            )}
        </>
    );
};

export default AuthorPickerModal;
