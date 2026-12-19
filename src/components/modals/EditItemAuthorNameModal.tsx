import { useLayoutEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import Modal from '../Modal';
import { useSettings } from '../../contexts/SettingsContext';
import {
    isCurrentEditorSession,
    readEditorSession,
    type EditorSession,
} from '../../utils/editorSession';
import { useItemAuthorNameEditor } from './useItemAuthorNameEditor';
import { primaryButtonClass, secondaryButtonClass } from '../ui/buttonStyles';

interface EditItemAuthorNameModalProps {
    isOpen: boolean;
    onClose: () => void;
    currentName: string;
    canonicalName: string;
    /** Missing identity fields keep an unsaved contributor local to this item. */
    authorId?: number | undefined;
    authorSlug?: string | undefined;
    onSave: (newName: string) => void;
}

const ItemAuthorNameEditor = ({
    isOpen,
    onClose,
    currentName,
    canonicalName,
    authorId,
    authorSlug,
    onSave,
    session,
    restUrl,
}: EditItemAuthorNameModalProps & { session: EditorSession; restUrl: string | undefined }) => {
    const editor = useItemAuthorNameEditor({
        currentName,
        canonicalName,
        authorId,
        authorSlug,
        session,
        restUrl,
    });
    const {
        aliases,
        selection,
        selectedAlias,
        newAliasText,
        saveToProfile,
        isLoading,
        isSaving,
        setSelection,
        setSelectedAlias,
        setNewAliasText,
        setSaveToProfile,
    } = editor;
    const callbacks = useRef({ onSave, onClose });
    useLayoutEffect(() => {
        callbacks.current = { onSave, onClose };
    }, [onSave, onClose]);
    const handleSave = () =>
        void editor.save((name) => {
            callbacks.current.onSave(name);
            callbacks.current.onClose();
        });
    const messages = {
        session: __('The session changed. Reload before editing this name.', 'free-library'),
        validation: __('Enter a valid display name.', 'free-library'),
        unavailable: __(
            'The profile is temporarily unavailable. Try saving again when it is ready.',
            'free-library',
        ),
        target: __(
            'This author has changed. Check the profile before saving to it again.',
            'free-library',
        ),
        unconfirmed: __(
            'The profile update could not be confirmed. Check the profile, or turn off saving to it to use this name only on this item.',
            'free-library',
        ),
        completion: __(
            'The name could not be applied to this item. Close this dialog and check the item before retrying.',
            'free-library',
        ),
    };

    return (
        <Modal
            title={__('Author Display Name', 'free-library')}
            isOpen={isOpen}
            onClose={isSaving ? () => undefined : onClose}
            className="free-library-modal-small"
        >
            <div className="space-y-5">
                {isLoading && (
                    <p role="status" className="text-sm fl-text-muted">
                        {__('Loading saved names...', 'free-library')}
                    </p>
                )}
                {editor.loadFailed && (
                    <div role="alert" className="text-sm fl-text-warning">
                        <p>{__('Saved names could not be loaded.', 'free-library')}</p>
                        <button
                            type="button"
                            className={secondaryButtonClass}
                            disabled={!editor.canReload}
                            onClick={() => void editor.load()}
                        >
                            {__('Try again', 'free-library')}
                        </button>
                    </div>
                )}
                {editor.error && (
                    <p role="alert" className="text-sm fl-text-warning">
                        {messages[editor.error]}
                    </p>
                )}
                <p className="text-sm fl-text-muted">
                    {__(
                        "Choose how the author's name appears on this specific item.",
                        'free-library',
                    )}
                </p>

                {/* Option 1: Canonical */}
                <label
                    htmlFor="author-display-canonical"
                    aria-label={__('Use global profile name', 'free-library')}
                    className={`flex items-center p-3 border rounded cursor-pointer transition-colors ${selection === 'canonical' ? 'fl-bg-selection fl-border-control-border' : 'hover:fl-bg-sunken fl-border-border'}`}
                >
                    <input
                        id="author-display-canonical"
                        type="radio"
                        name="display_mode"
                        checked={selection === 'canonical'}
                        disabled={isSaving || editor.sessionBlocked}
                        onChange={() => setSelection('canonical')}
                        className="mr-3 fl-text-link focus:fl-ring-focus"
                    />
                    <div>
                        <span className="block font-bold text-sm fl-text-text">
                            {__('Global Profile Name', 'free-library')}
                        </span>
                        <span className="text-xs fl-text-muted">{canonicalName}</span>
                    </div>
                </label>

                {/* Option 2: Existing Aliases */}
                {aliases.length > 0 && (
                    <label
                        htmlFor="author-display-existing"
                        aria-label={__('Use existing pseudonym', 'free-library')}
                        className={`block p-3 border rounded cursor-pointer transition-colors ${selection === 'existing' ? 'fl-bg-selection fl-border-control-border' : 'hover:fl-bg-sunken fl-border-border'}`}
                    >
                        <div className="flex items-center mb-2">
                            <input
                                id="author-display-existing"
                                type="radio"
                                name="display_mode"
                                checked={selection === 'existing'}
                                disabled={isSaving || editor.sessionBlocked}
                                onChange={() => {
                                    setSelection('existing');
                                    const [first] = aliases;
                                    if (!selectedAlias && first) setSelectedAlias(first.name);
                                }}
                                className="mr-3 fl-text-link focus:fl-ring-focus"
                            />
                            <span className="font-bold text-sm fl-text-text">
                                {__('Use Existing Pseudonym', 'free-library')}
                            </span>
                        </div>
                        <div className="ml-7">
                            <select
                                aria-label={__('Select an existing pseudonym', 'free-library')}
                                value={selectedAlias}
                                onChange={(e) => {
                                    setSelectedAlias(e.target.value);
                                    setSelection('existing');
                                }}
                                disabled={
                                    isSaving || editor.sessionBlocked || selection !== 'existing'
                                }
                                className="w-full p-2 text-sm border fl-border-control-border rounded fl-bg-surface"
                            >
                                <option value="" disabled>
                                    {__('Select a saved name', 'free-library')}
                                </option>
                                {aliases.map((alias, i) => (
                                    <option key={i} value={alias.name}>
                                        {alias.name}
                                    </option>
                                ))}
                            </select>
                        </div>
                    </label>
                )}

                {/* Option 3: New / Custom */}
                <label
                    htmlFor="author-display-new"
                    className={`block p-3 border rounded cursor-pointer transition-colors ${selection === 'new' ? 'fl-bg-selection fl-border-control-border' : 'hover:fl-bg-sunken fl-border-border'}`}
                >
                    <div className="flex items-center mb-2">
                        <input
                            id="author-display-new"
                            type="radio"
                            name="display_mode"
                            checked={selection === 'new'}
                            disabled={isSaving || editor.sessionBlocked}
                            onChange={() => setSelection('new')}
                            className="mr-3 fl-text-link focus:fl-ring-focus"
                        />
                        <span className="font-bold text-sm fl-text-text">
                            {__('Custom / New Pseudonym', 'free-library')}
                        </span>
                    </div>
                    <div className="ml-7 space-y-2">
                        <input
                            aria-label={__('Custom display name', 'free-library')}
                            type="text"
                            value={newAliasText}
                            disabled={isSaving || editor.sessionBlocked}
                            onChange={(e) => {
                                setNewAliasText(e.target.value);
                                setSelection('new');
                            }}
                            placeholder={__('Enter name as it appears on book...', 'free-library')}
                            className="w-full p-2 text-sm border fl-border-control-border rounded"
                        />
                        {editor.hasProfile && (
                            <label
                                htmlFor="author-display-save-profile"
                                className="flex items-center text-xs fl-text-muted"
                            >
                                <input
                                    id="author-display-save-profile"
                                    type="checkbox"
                                    checked={saveToProfile}
                                    onChange={(e) => setSaveToProfile(e.target.checked)}
                                    disabled={
                                        isSaving ||
                                        editor.sessionBlocked ||
                                        selection !== 'new' ||
                                        !newAliasText
                                    }
                                    className="mr-2 rounded fl-text-link focus:fl-ring-focus"
                                />
                                {__('Save to author profile for future use', 'free-library')}
                            </label>
                        )}
                    </div>
                </label>

                <div className="flex justify-end gap-2 pt-2 border-t fl-border-border">
                    <button
                        type="button"
                        className={secondaryButtonClass}
                        onClick={onClose}
                        disabled={isSaving}
                    >
                        {__('Cancel', 'free-library')}
                    </button>
                    <button
                        type="button"
                        className={primaryButtonClass}
                        onClick={handleSave}
                        disabled={!editor.canSave}
                    >
                        {isSaving
                            ? __('Saving...', 'free-library')
                            : __('Update Display Name', 'free-library')}
                    </button>
                </div>
            </div>
        </Modal>
    );
};

const EditItemAuthorNameModal = (props: EditItemAuthorNameModalProps) => {
    const settings = useSettings();
    const session = readEditorSession(settings);
    const restUrl = settings?.rest_url;
    if (!props.isOpen) return null;
    if (!isCurrentEditorSession(session) || window.freeLibrarySettings?.rest_url !== restUrl)
        return (
            <Modal title={__('Author Display Name', 'free-library')} isOpen onClose={props.onClose}>
                <p role="alert">
                    {__(
                        'Your session is unavailable. Reload before editing this name.',
                        'free-library',
                    )}
                </p>
            </Modal>
        );
    const scope = JSON.stringify([
        props.authorId ?? 0,
        props.authorSlug ?? '',
        props.currentName,
        props.canonicalName,
        session.isLoggedIn,
        session.userId,
        session.nonce,
        restUrl,
    ]);
    return <ItemAuthorNameEditor key={scope} {...props} session={session} restUrl={restUrl} />;
};

export default EditItemAuthorNameModal;
