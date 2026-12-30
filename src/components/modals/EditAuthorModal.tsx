import { useLayoutEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import Modal from '../Modal';
import ImageUploader from '../form/ImageUploader';
import UserAutocomplete from '../form/UserAutocomplete';
import { BioCreditLine } from '../people-lookup/Credits';
import RichTextEditor from '../form/RichTextEditor';
import {
    formatDisplayName,
    type AuthorAlias,
    type StructuredAuthorData,
} from '../../utils/authorUtils';
import { useSettings } from '../../contexts/SettingsContext';
import { getLibraryUrl } from '../../utils/libraryAccess';
import {
    isCurrentEditorSession,
    readEditorSession,
    type EditorSession,
} from '../../utils/editorSession';
import { useAuthorProfileEditor } from './useAuthorProfileEditor';
import type { AuthorProfileDraft, AuthorProfileResult } from './authorProfileDraft';
import AuthorIdentityFields from './AuthorIdentityFields';
import Icon from '../Icon';
import { primaryButtonClass, secondaryButtonClass } from '../ui/buttonStyles';

interface EditAuthorModalProps {
    isOpen: boolean;
    onClose: () => void;
    onSuccess: (updatedAuthor: AuthorProfileResult) => void;
    authorSlug?: string | undefined;
    initialName?: string;
    editorScope?: string | undefined;
}

const AuthorProfileEditor = ({
    onClose,
    onSuccess,
    authorSlug,
    initialName = '',
    session,
    restUrl,
}: EditAuthorModalProps & { session: EditorSession; restUrl: string | undefined }) => {
    const editor = useAuthorProfileEditor(authorSlug, initialName, session, restUrl);
    const { draft, update } = editor;
    const {
        entityType,
        type,
        simpleName,
        useStructured,
        struct,
        aliases,
        networkUserId,
        networkUserName,
        bio,
        overrideBio,
        photoUrl,
        overridePhoto,
        networkPhotoPreview,
    } = draft;
    const [newAlias, setNewAlias] = useState('');
    const callbacks = useRef({ onClose, onSuccess });
    useLayoutEffect(() => {
        callbacks.current = { onClose, onSuccess };
    }, [onClose, onSuccess]);
    const setEntityType = (value: AuthorProfileDraft['entityType']) =>
        update({ entityType: value });
    const setType = (value: AuthorProfileDraft['type']) => update({ type: value });
    const setSimpleName = (value: string) => update({ simpleName: value });
    const setUseStructured = (value: boolean) => update({ useStructured: value });
    const setStruct = (value: StructuredAuthorData) => update({ struct: value });
    const setAliases = (value: AuthorAlias[]) => update({ aliases: value });
    const setNetworkUserId = (value: number | undefined) => update({ networkUserId: value });
    const setNetworkUserName = (value: string) => update({ networkUserName: value });
    const setNetworkPhotoPreview = (value: string) => update({ networkPhotoPreview: value });
    const setBio = (value: string) => update({ bio: value });
    const setOverrideBio = (value: boolean) => update({ overrideBio: value });
    const setOverridePhoto = (value: boolean) => update({ overridePhoto: value });
    const isEdit = Boolean(authorSlug);
    const settings = useSettings();
    const save = (another = false) =>
        void editor.save((value) => {
            callbacks.current.onSuccess(value);
            callbacks.current.onClose();
        }, another);
    // xProfile exists only with the optional BuddyPress integration.
    const buddypress = settings?.installation?.detected_integrations?.buddypress === true;
    // Escape, the close button, the backdrop and Cancel are one door: while a save is in
    // flight it stays shut, and the footer says so.
    const saving = editor.saveState === 'saving';
    const requestClose = () => {
        if (!saving) onClose();
    };
    const displayPreview =
        useStructured && entityType === 'person'
            ? formatDisplayName(struct, 'person', '')
            : simpleName;
    const messages = {
        load: __('The author profile could not be loaded. Please try again.', 'free-library'),
        name: __('An author name is required.', 'free-library'),
        'network-user': __('Choose a valid user before linking this profile.', 'free-library'),
        photo: __('The selected photo could not be verified.', 'free-library'),
        identity: __(
            'The author type or linked user cannot be changed for this author. Nothing was saved.',
            'free-library',
        ),
        session: __(
            'The session changed. Reload and check the profile before saving again.',
            'free-library',
        ),
        identifier: __('Nothing was saved. One of the numbers below is not right.', 'free-library'),
        namesake: __(
            'Nothing was saved. The library has a record with this name already:',
            'free-library',
        ),
        unconfirmed: __(
            'Saving this profile could not be confirmed. Reload and check it before saving again.',
            'free-library',
        ),
        completion: __(
            'The profile was saved, but the view could not be refreshed. Reload before saving again.',
            'free-library',
        ),
    };
    return (
        <Modal
            title={
                isEdit
                    ? __('Edit Author Profile', 'free-library')
                    : __('Create Author Profile', 'free-library')
            }
            isOpen
            onClose={requestClose}
            className="free-library-modal-large"
            trapFocus
        >
            <div className="space-y-6 p-1">
                {editor.error && (
                    <p role="alert" className="fl-text-danger">
                        {messages[editor.error]}
                    </p>
                )}
                {editor.error === 'namesake' && (
                    <div className="space-y-3">
                        <ul className="m-0 list-disc pl-5">
                            {editor.sameName.map((person) => (
                                <li key={person.slug}>
                                    <a
                                        href={getLibraryUrl(settings, `/author/${person.slug}`)}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="fl-text-link underline"
                                    >
                                        {person.name}
                                    </a>
                                </li>
                            ))}
                        </ul>
                        <button
                            type="button"
                            className={secondaryButtonClass}
                            onClick={() => save(true)}
                        >
                            {__('This is somebody else of the same name', 'free-library')}
                        </button>
                    </div>
                )}
                {editor.loadState === 'loading' && (
                    <p role="status">{__('Loading author profile...', 'free-library')}</p>
                )}
                {editor.loadState === 'error' && editor.error === 'load' && (
                    <button
                        type="button"
                        className={secondaryButtonClass}
                        onClick={() => void editor.load()}
                    >
                        {__('Retry loading profile', 'free-library')}
                    </button>
                )}
                {editor.loadState === 'ready' && (
                    <>
                        <fieldset disabled={editor.blocked} className="m-0 space-y-6 border-0 p-0">
                            <legend className="sr-only">
                                {__('Author profile details', 'free-library')}
                            </legend>
                            <div className="flex fl-bg-sunken p-1 rounded-lg w-fit">
                                <button
                                    type="button"
                                    className={`px-4 py-1.5 text-sm font-medium rounded-md transition-all ${entityType === 'person' ? 'fl-bg-surface shadow fl-text-text' : 'fl-text-muted hover:fl-text-text'}`}
                                    onClick={() => setEntityType('person')}
                                >
                                    {__('Person', 'free-library')}
                                </button>
                                <button
                                    type="button"
                                    className={`px-4 py-1.5 text-sm font-medium rounded-md transition-all ${entityType === 'corporate' ? 'fl-bg-surface shadow fl-text-text' : 'fl-text-muted hover:fl-text-text'}`}
                                    onClick={() => setEntityType('corporate')}
                                >
                                    {__('Organization', 'free-library')}
                                </button>
                            </div>

                            <div className="p-5 border fl-border-border rounded-lg fl-bg-sunken">
                                {entityType === 'corporate' ? (
                                    <div>
                                        <label
                                            htmlFor="edit-author-organization-name"
                                            className="block text-xs font-bold uppercase fl-text-muted mb-1"
                                        >
                                            {__('Organization Name', 'free-library')}
                                        </label>
                                        <input
                                            id="edit-author-organization-name"
                                            type="text"
                                            value={simpleName}
                                            onChange={(e) => setSimpleName(e.target.value)}
                                            className="w-full p-2 border fl-border-control-border rounded"
                                        />
                                    </div>
                                ) : (
                                    <div>
                                        <div className="flex justify-between items-center mb-3">
                                            <h5 className="font-bold fl-text-text">
                                                {__('Personal Name', 'free-library')}
                                            </h5>
                                            <label
                                                htmlFor="edit-author-use-structured"
                                                className="flex items-center text-sm fl-text-link cursor-pointer"
                                            >
                                                <input
                                                    id="edit-author-use-structured"
                                                    type="checkbox"
                                                    checked={useStructured}
                                                    onChange={(e) =>
                                                        setUseStructured(e.target.checked)
                                                    }
                                                    className="mr-2"
                                                />
                                                {__('Use Structured Fields', 'free-library')}
                                            </label>
                                        </div>

                                        {!useStructured ? (
                                            <div>
                                                <label
                                                    htmlFor="edit-author-display-name"
                                                    className="block text-xs font-bold uppercase fl-text-muted mb-1"
                                                >
                                                    {__('Display Name', 'free-library')}
                                                </label>
                                                <input
                                                    id="edit-author-display-name"
                                                    type="text"
                                                    value={simpleName}
                                                    onChange={(e) => setSimpleName(e.target.value)}
                                                    className="w-full p-2 border fl-border-control-border rounded"
                                                    placeholder={__(
                                                        'e.g. Dr. Martin Luther King, Jr.',
                                                        'free-library',
                                                    )}
                                                />
                                            </div>
                                        ) : (
                                            <div className="grid grid-cols-12 gap-3">
                                                {/* Row 1: Title, First, Middle */}
                                                <div className="col-span-3 sm:col-span-2">
                                                    <label
                                                        htmlFor="edit-author-title"
                                                        className="block text-[10px] uppercase fl-text-muted font-bold mb-1"
                                                    >
                                                        {__('Title', 'free-library')}
                                                    </label>
                                                    <input
                                                        id="edit-author-title"
                                                        type="text"
                                                        value={struct.honorific_prefix}
                                                        onChange={(e) =>
                                                            setStruct({
                                                                ...struct,
                                                                honorific_prefix: e.target.value,
                                                            })
                                                        }
                                                        className="w-full p-2 border fl-border-control-border rounded text-sm"
                                                        placeholder={__('Dr.', 'free-library')}
                                                    />
                                                </div>
                                                <div className="col-span-5 sm:col-span-5">
                                                    <label
                                                        htmlFor="edit-author-first-name"
                                                        className="block text-[10px] uppercase fl-text-muted font-bold mb-1"
                                                    >
                                                        {__('First Name', 'free-library')}
                                                    </label>
                                                    <input
                                                        id="edit-author-first-name"
                                                        type="text"
                                                        value={struct.first_name}
                                                        onChange={(e) =>
                                                            setStruct({
                                                                ...struct,
                                                                first_name: e.target.value,
                                                            })
                                                        }
                                                        className="w-full p-2 border fl-border-control-border rounded text-sm"
                                                    />
                                                </div>
                                                <div className="col-span-4 sm:col-span-5">
                                                    <label
                                                        htmlFor="edit-author-middle-name"
                                                        className="block text-[10px] uppercase fl-text-muted font-bold mb-1"
                                                    >
                                                        {__('Middle / Initials', 'free-library')}
                                                    </label>
                                                    <input
                                                        id="edit-author-middle-name"
                                                        type="text"
                                                        value={struct.middle_name}
                                                        onChange={(e) =>
                                                            setStruct({
                                                                ...struct,
                                                                middle_name: e.target.value,
                                                            })
                                                        }
                                                        className="w-full p-2 border fl-border-control-border rounded text-sm"
                                                    />
                                                </div>

                                                {/* Row 2: Particle, Last, Suffix */}
                                                <div className="col-span-3 sm:col-span-2">
                                                    <label
                                                        htmlFor="edit-author-particle"
                                                        className="block text-[10px] uppercase fl-text-muted font-bold mb-1"
                                                        title={__(
                                                            'e.g. von, de, van der',
                                                            'free-library',
                                                        )}
                                                    >
                                                        {__('Particle', 'free-library')}
                                                    </label>
                                                    <input
                                                        id="edit-author-particle"
                                                        type="text"
                                                        value={struct.last_name_prefix}
                                                        onChange={(e) =>
                                                            setStruct({
                                                                ...struct,
                                                                last_name_prefix: e.target.value,
                                                            })
                                                        }
                                                        className="w-full p-2 border fl-border-control-border rounded text-sm fl-bg-sunken"
                                                        placeholder={__('von', 'free-library')}
                                                    />
                                                </div>
                                                <div className="col-span-6 sm:col-span-7">
                                                    <label
                                                        htmlFor="edit-author-surname"
                                                        className="block text-[10px] uppercase fl-text-muted font-bold mb-1"
                                                    >
                                                        {__('Surname', 'free-library')}
                                                    </label>
                                                    <input
                                                        id="edit-author-surname"
                                                        type="text"
                                                        value={struct.last_name}
                                                        onChange={(e) =>
                                                            setStruct({
                                                                ...struct,
                                                                last_name: e.target.value,
                                                            })
                                                        }
                                                        className="w-full p-2 border fl-border-control-border rounded text-sm font-medium"
                                                    />
                                                </div>
                                                <div className="col-span-3">
                                                    <label
                                                        htmlFor="edit-author-suffix"
                                                        className="block text-[10px] uppercase fl-text-muted font-bold mb-1"
                                                    >
                                                        {__('Suffix', 'free-library')}
                                                    </label>
                                                    <input
                                                        id="edit-author-suffix"
                                                        type="text"
                                                        value={struct.honorific_suffix}
                                                        onChange={(e) =>
                                                            setStruct({
                                                                ...struct,
                                                                honorific_suffix: e.target.value,
                                                            })
                                                        }
                                                        className="w-full p-2 border fl-border-control-border rounded text-sm"
                                                        placeholder={__('Jr.', 'free-library')}
                                                    />
                                                </div>
                                            </div>
                                        )}

                                        {useStructured && (
                                            <div className="mt-3 text-sm">
                                                <span className="fl-text-muted">
                                                    {__('Preview:', 'free-library')}
                                                </span>{' '}
                                                <strong>{displayPreview}</strong>
                                            </div>
                                        )}
                                    </div>
                                )}
                            </div>

                            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <h5 className="font-bold fl-text-text mb-2 border-b pb-1">
                                        {__('Life Dates', 'free-library')}
                                    </h5>
                                    <div className="flex gap-2">
                                        <label
                                            htmlFor="edit-author-date-of-birth"
                                            className="sr-only"
                                        >
                                            {__('Date of birth', 'free-library')}
                                        </label>
                                        <input
                                            id="edit-author-date-of-birth"
                                            type="text"
                                            value={struct.date_of_birth}
                                            onChange={(e) =>
                                                setStruct({
                                                    ...struct,
                                                    date_of_birth: e.target.value,
                                                })
                                            }
                                            placeholder={__('Born (YYYY)', 'free-library')}
                                            className="w-1/2 p-2 border rounded"
                                        />
                                        <label
                                            htmlFor="edit-author-date-of-death"
                                            className="sr-only"
                                        >
                                            {__('Date of death', 'free-library')}
                                        </label>
                                        <input
                                            id="edit-author-date-of-death"
                                            type="text"
                                            value={struct.date_of_death}
                                            onChange={(e) =>
                                                setStruct({
                                                    ...struct,
                                                    date_of_death: e.target.value,
                                                })
                                            }
                                            placeholder={__('Died (YYYY)', 'free-library')}
                                            className="w-1/2 p-2 border rounded"
                                        />
                                    </div>
                                </div>
                                <div>
                                    <h5 className="font-bold fl-text-text mb-2 border-b pb-1">
                                        {__('Alternative Names', 'free-library')}
                                    </h5>
                                    <div className="flex gap-2 mb-2">
                                        <label htmlFor="edit-author-new-alias" className="sr-only">
                                            {__('New alias', 'free-library')}
                                        </label>
                                        <input
                                            id="edit-author-new-alias"
                                            type="text"
                                            value={newAlias}
                                            onChange={(e) => setNewAlias(e.target.value)}
                                            placeholder={__('Enter alias...', 'free-library')}
                                            className="flex-grow p-2 border rounded text-sm"
                                        />
                                        <button
                                            type="button"
                                            className={secondaryButtonClass}
                                            onClick={() => {
                                                if (newAlias) {
                                                    setAliases([
                                                        ...aliases,
                                                        { name: newAlias, type: 'pseudonym' },
                                                    ]);
                                                    setNewAlias('');
                                                }
                                            }}
                                        >
                                            {__('Add', 'free-library')}
                                        </button>
                                    </div>
                                    <ul className="text-sm space-y-1">
                                        {aliases.map((a, i) => (
                                            <li
                                                key={i}
                                                className="flex justify-between fl-bg-sunken p-1 px-2 rounded"
                                            >
                                                <span>{a.name}</span>
                                                <button
                                                    type="button"
                                                    aria-label={sprintf(
                                                        /* translators: %s: alias name. */
                                                        __('Remove alias %s', 'free-library'),
                                                        a.name,
                                                    )}
                                                    onClick={() =>
                                                        setAliases(
                                                            aliases.filter((_, idx) => idx !== i),
                                                        )
                                                    }
                                                    className="fl-text-danger"
                                                >
                                                    &times;
                                                </button>
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            </div>

                            <AuthorIdentityFields
                                draft={draft}
                                wrong={editor.wrongIdentifier}
                                onChange={update}
                            />

                            <div className="fl-bg-sunken p-4 rounded border fl-border-border">
                                <div className="flex gap-4 mb-4">
                                    <label
                                        htmlFor="edit-author-type-network"
                                        className="flex items-center cursor-pointer"
                                    >
                                        <input
                                            id="edit-author-type-network"
                                            type="radio"
                                            checked={type === 'network'}
                                            disabled={isEdit}
                                            onChange={() => setType('network')}
                                            className="mr-2"
                                        />
                                        {__('Link to WordPress user', 'free-library')}
                                    </label>
                                    <label
                                        htmlFor="edit-author-type-custom"
                                        className="flex items-center cursor-pointer"
                                    >
                                        <input
                                            id="edit-author-type-custom"
                                            type="radio"
                                            checked={type === 'custom'}
                                            disabled={isEdit}
                                            onChange={() => setType('custom')}
                                            className="mr-2"
                                        />
                                        {__('Custom Profile', 'free-library')}
                                    </label>
                                </div>

                                {type === 'network' ? (
                                    <div className="space-y-4">
                                        <div>
                                            <span className="block text-xs font-bold uppercase fl-text-muted mb-1">
                                                {__('WordPress user', 'free-library')}
                                            </span>
                                            {networkUserId ? (
                                                <div className="flex items-center justify-between fl-bg-surface p-2 border rounded">
                                                    <div className="flex items-center gap-2">
                                                        {networkPhotoPreview && (
                                                            <img
                                                                src={networkPhotoPreview}
                                                                alt=""
                                                                className="w-6 h-6 rounded-full"
                                                            />
                                                        )}
                                                        <span className="font-medium">
                                                            {networkUserName ||
                                                                `ID: ${networkUserId}`}
                                                        </span>
                                                    </div>
                                                    <button
                                                        type="button"
                                                        className="fl-text-danger text-xs hover:underline disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:no-underline"
                                                        disabled={isEdit}
                                                        onClick={() => {
                                                            setNetworkUserId(undefined);
                                                            setNetworkUserName('');
                                                            setNetworkPhotoPreview('');
                                                        }}
                                                    >
                                                        {__('Change', 'free-library')}
                                                    </button>
                                                </div>
                                            ) : (
                                                <UserAutocomplete
                                                    onSelect={editor.selectNetworkUser}
                                                />
                                            )}
                                        </div>

                                        <div className="grid grid-cols-2 gap-4">
                                            <label
                                                htmlFor="edit-author-override-photo"
                                                className="flex items-center text-sm"
                                            >
                                                <input
                                                    id="edit-author-override-photo"
                                                    type="checkbox"
                                                    checked={overridePhoto}
                                                    onChange={(e) =>
                                                        setOverridePhoto(e.target.checked)
                                                    }
                                                    className="mr-2"
                                                />
                                                {__('Override Profile Photo', 'free-library')}
                                            </label>
                                            <label
                                                htmlFor="edit-author-override-bio"
                                                className="flex items-center text-sm"
                                            >
                                                <input
                                                    id="edit-author-override-bio"
                                                    type="checkbox"
                                                    checked={overrideBio}
                                                    onChange={(e) =>
                                                        setOverrideBio(e.target.checked)
                                                    }
                                                    className="mr-2"
                                                />
                                                {__('Override Bio', 'free-library')}
                                            </label>
                                        </div>
                                    </div>
                                ) : null}
                            </div>

                            {/* Photo Section */}
                            <div>
                                <span className="block text-sm font-bold mb-1">
                                    {__('Photo', 'free-library')}
                                </span>
                                {type === 'custom' || overridePhoto ? (
                                    <ImageUploader
                                        imageUrl={photoUrl}
                                        onSelect={editor.selectPhoto}
                                        onRemove={() =>
                                            update({ photoId: undefined, photoUrl: undefined })
                                        }
                                    />
                                ) : (
                                    <div className="flex items-center gap-3 p-3 fl-bg-sunken border border-dashed fl-border-control-border rounded fl-text-muted">
                                        {networkPhotoPreview ? (
                                            <>
                                                <img
                                                    src={networkPhotoPreview}
                                                    alt=""
                                                    className="w-12 h-12 rounded-full border fl-border-border"
                                                />
                                                <span className="text-sm">
                                                    {__(
                                                        'Using the linked user profile photo',
                                                        'free-library',
                                                    )}
                                                </span>
                                            </>
                                        ) : (
                                            <>
                                                <div className="w-12 h-12 rounded-full fl-bg-sunken flex items-center justify-center">
                                                    <Icon name="businessman" />
                                                </div>
                                                <span className="text-sm">
                                                    {__(
                                                        'Using the default placeholder',
                                                        'free-library',
                                                    )}
                                                </span>
                                            </>
                                        )}
                                    </div>
                                )}
                            </div>

                            {/* Bio Section */}
                            <div>
                                <span className="block text-sm font-bold mb-1">
                                    {__('Biography', 'free-library')}
                                </span>
                                {type === 'custom' || overrideBio ? (
                                    <>
                                        <RichTextEditor
                                            value={bio}
                                            onChange={setBio}
                                            ariaLabel={__('Biography', 'free-library')}
                                        />
                                        {draft.bioCredit && (
                                            <>
                                                <BioCreditLine credit={draft.bioCredit} />
                                                <label
                                                    htmlFor="edit-author-bio-is-own"
                                                    className="mt-1 flex items-center text-sm"
                                                >
                                                    <input
                                                        id="edit-author-bio-is-own"
                                                        type="checkbox"
                                                        checked={draft.bioIsOwn}
                                                        onChange={(e) =>
                                                            update({ bioIsOwn: e.target.checked })
                                                        }
                                                        className="me-2"
                                                    />
                                                    {__(
                                                        'I wrote this text anew. Leave the line about Wikipedia out.',
                                                        'free-library',
                                                    )}
                                                </label>
                                            </>
                                        )}
                                    </>
                                ) : (
                                    <div className="p-3 fl-bg-sunken border border-dashed fl-border-control-border rounded fl-text-muted text-sm italic">
                                        {buddypress
                                            ? __(
                                                  'Using the profile biography from the linked user (xProfile or user description).',
                                                  'free-library',
                                              )
                                            : __(
                                                  'Using the profile biography from the linked user (user description).',
                                                  'free-library',
                                              )}
                                    </div>
                                )}
                            </div>
                        </fieldset>
                        <div
                            className="flex justify-end gap-2 pt-4 border-t fl-border-border"
                            aria-busy={saving}
                        >
                            <button
                                type="button"
                                className={secondaryButtonClass}
                                onClick={requestClose}
                                disabled={saving}
                            >
                                {__('Cancel', 'free-library')}
                            </button>
                            <button
                                type="button"
                                className={primaryButtonClass}
                                onClick={() => save()}
                                disabled={editor.blocked}
                            >
                                {editor.saveState === 'saving'
                                    ? __('Saving...', 'free-library')
                                    : __('Save Changes', 'free-library')}
                            </button>
                        </div>
                    </>
                )}
            </div>
        </Modal>
    );
};

const EditAuthorModal = (props: EditAuthorModalProps) => {
    const settings = useSettings();
    const session = readEditorSession(settings);
    const restUrl = settings?.rest_url;
    if (!props.isOpen) return null;
    if (!isCurrentEditorSession(session) || window.freeLibrarySettings?.rest_url !== restUrl) {
        return (
            <Modal
                title={__('Author profile', 'free-library')}
                isOpen
                onClose={props.onClose}
                trapFocus
            >
                <p role="alert">
                    {__(
                        'Your session is unavailable. Reload before editing this profile.',
                        'free-library',
                    )}
                </p>
            </Modal>
        );
    }
    const scope = JSON.stringify([
        props.authorSlug ?? '',
        props.initialName ?? '',
        props.editorScope ?? '',
        session.isLoggedIn,
        session.userId,
        session.nonce,
        restUrl,
    ]);
    return <AuthorProfileEditor key={scope} {...props} session={session} restUrl={restUrl} />;
};

export default EditAuthorModal;
