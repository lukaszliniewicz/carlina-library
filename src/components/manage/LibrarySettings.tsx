import { lazy, Suspense, useEffect, useId, useMemo, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Link } from 'react-router-dom';
import { LoadingStatus } from '../ui/LoadingStatus';
import { onThisComputerOnly, ReachGuide, withoutHttps } from '../ui/ReachNote';
import { useChangeSettings, useSettings } from '../../contexts/SettingsContext';
import { useManagementOwner } from '../../hooks/useManagementOwner';
import { createLibrarySettingsClient } from '../../services/librarySettings';
import { captureManagementOwner, validateManagementBootstrap } from '../../utils/managementSession';
import { googleAnswer } from './settingsSections';
import { useLibrarySettings } from './useLibrarySettings';
import type {
    GoogleService,
    LibrarySettingsValues,
    SettingsSecret,
} from '../../services/librarySettingsTypes';

const CataloguePresentation = lazy(() => import('./CataloguePresentation'));
const InstallationSetup = lazy(() => import('./InstallationSetup'));
const ConnectAssistant = lazy(() => import('./ConnectAssistant'));
const fieldClass =
    'w-full rounded-lg border fl-border-control-border fl-bg-surface px-3 py-2 text-sm fl-text-text disabled:fl-bg-sunken disabled:fl-text-muted';
const buttonClass =
    'rounded-lg border fl-border-control-border fl-bg-surface px-3 py-2 text-sm font-semibold fl-text-text hover:fl-bg-sunken disabled:opacity-50 disabled:cursor-not-allowed';
const secretLabels: Record<SettingsSecret, string> = {
    google_api_key: __('Google Books API key', 'free-library'),
    google_oauth_client_secret: __('Shared client secret', 'free-library'),
    google_drive_client_secret: __('Drive client secret', 'free-library'),
    youtube_client_secret: __('YouTube client secret', 'free-library'),
};
export default function LibrarySettings({
    onDirtyChange,
    section,
    onSetUp,
    onHighlights,
}: {
    onDirtyChange: (dirty: boolean) => void;
    /** Which of the parts is shown. The others keep what was typed into them. */
    section: string;
    onSetUp?: () => void;
    /** Opens the highlights, for those who may choose them. */
    onHighlights?: () => void;
}) {
    const runtime = useSettings();
    const changeSettings = useChangeSettings();
    const {
        rest_url: restUrl,
        rest_nonce: restNonce,
        user_id: userId,
        is_logged_in: isLoggedIn,
        can_manage_settings: canManageSettings,
    } = runtime;
    const googled = googleAnswer(runtime.settings_notice);
    const id = useId();
    const [setupOpened, setSetupOpened] = useState(section === 'setup');
    const [presentationOpened, setPresentationOpened] = useState(section === 'presentation');
    const [presentationDirty, setPresentationDirty] = useState(false);
    const client = useMemo(() => {
        const bootstrap = validateManagementBootstrap({
            rest_url: restUrl,
            rest_nonce: restNonce,
        });
        return bootstrap
            ? createLibrarySettingsClient(
                  bootstrap,
                  captureManagementOwner(bootstrap, {
                      rest_url: restUrl,
                      rest_nonce: restNonce,
                      user_id: userId,
                      is_logged_in: isLoggedIn,
                      can_manage_settings: canManageSettings === true,
                  }),
              )
            : null;
    }, [restUrl, restNonce, userId, isLoggedIn, canManageSettings]);
    const { current: isCurrent, valid: ownerValid } = useManagementOwner(client);
    const {
        snapshot,
        draft,
        secrets,
        clearSecrets,
        loading,
        busy,
        error,
        reviewRequired,
        revealedKey,
        settingsDirty,
        change,
        changeSecret,
        clearSecret,
        hideKey,
        reload,
        save,
        googleAction,
        keyAction,
    } = useLibrarySettings(client, isCurrent, presentationDirty);
    const dirty = settingsDirty || presentationDirty;

    useEffect(() => {
        if (isCurrent()) onDirtyChange(dirty);
    }, [dirty, onDirtyChange, isCurrent]);
    // What was saved shows on the rest of this page too, not only after the next visit.
    const values = snapshot?.values;
    useEffect(() => {
        if (values)
            changeSettings({
                catalogue_paging: values.catalogue_paging,
                personal_ratings: values.personal_ratings === 'on',
                recommendation_settings: values.recommendation_settings,
                hide_catalogue_intro: values.hide_catalogue_intro,
            });
    }, [values, changeSettings]);
    const forgetKey = useRef(hideKey);
    forgetKey.current = hideKey;
    useEffect(() => {
        if (section === 'setup') setSetupOpened(true);
        if (section === 'presentation') setPresentationOpened(true);
        // A key that was shown does not stay in sight behind another part.
        return () => forgetKey.current();
    }, [section]);
    useEffect(
        () => () => {
            onDirtyChange(false);
        },
        [onDirtyChange],
    );

    if (!runtime.can_manage_settings)
        return (
            <p role="alert">
                {__('Only administrators can manage installation settings.', 'free-library')}
            </p>
        );
    if (!client || !ownerValid)
        return (
            <p role="alert">
                {__(
                    'The session changed or settings could not be initialized. Reload before managing settings.',
                    'free-library',
                )}
            </p>
        );
    if (loading) return <LoadingStatus label={__('Loading settings…', 'free-library')} />;
    if (!snapshot || !draft)
        return (
            <div role="alert" className="space-y-4">
                <p>{error}</p>
                <button type="button" className={buttonClass} onClick={reload}>
                    {__('Retry', 'free-library')}
                </button>
            </div>
        );

    const text = (
        key: keyof LibrarySettingsValues,
        label: string,
        help?: string,
        numeric?: { min: number; max: number },
    ) => (
        <label className="block space-y-1.5 text-sm" htmlFor={`${id}-${key}`}>
            <span id={`${id}-${key}-label`} className="block font-semibold fl-text-text">
                {label}
            </span>
            <input
                id={`${id}-${key}`}
                className={fieldClass}
                type={numeric ? 'number' : 'text'}
                min={numeric?.min}
                max={numeric?.max}
                step={numeric ? 1 : undefined}
                maxLength={numeric ? undefined : 2048}
                required={numeric !== undefined}
                aria-invalid={
                    numeric !== undefined &&
                    typeof draft[key] === 'number' &&
                    Number.isNaN(draft[key])
                        ? true
                        : undefined
                }
                value={
                    typeof draft[key] === 'number' && Number.isNaN(draft[key])
                        ? ''
                        : String(draft[key])
                }
                onChange={(event) =>
                    change(key, numeric ? event.target.valueAsNumber : event.target.value)
                }
                aria-describedby={help ? `${id}-${key}-help` : undefined}
                aria-labelledby={`${id}-${key}-label`}
            />
            {numeric !== undefined &&
                typeof draft[key] === 'number' &&
                Number.isNaN(draft[key]) && (
                    <span className="block text-xs fl-text-danger">
                        {__('Enter a number for this setting.', 'free-library')}
                    </span>
                )}
            {help && (
                <span
                    id={`${id}-${key}-help`}
                    className="block text-xs leading-relaxed fl-text-muted"
                >
                    {help}
                </span>
            )}
        </label>
    );
    const checkbox = (
        key: string,
        label: string,
        checked: boolean,
        onChange: (checked: boolean) => void,
        help?: string,
        disabled = false,
    ) => (
        <label htmlFor={`${id}-${key}`} className="block space-y-1.5 text-sm">
            <span className="flex items-start gap-2">
                <input
                    id={`${id}-${key}`}
                    type="checkbox"
                    className="mt-0.5 shrink-0"
                    checked={checked}
                    disabled={disabled}
                    onChange={(event) => onChange(event.target.checked)}
                />
                <span className="font-semibold fl-text-text">{label}</span>
            </span>
            {help && (
                <span className="block pl-6 text-xs leading-relaxed fl-text-muted">{help}</span>
            )}
        </label>
    );
    const toggle = (
        key: keyof LibrarySettingsValues,
        label: string,
        help?: string,
        disabled = false,
    ) =>
        checkbox(
            key,
            label,
            Boolean(draft[key]),
            (checked) => change(key, checked),
            help,
            disabled,
        );
    const recommendations = draft.recommendation_settings;
    const changeRecommendations = (part: Partial<typeof recommendations>) =>
        change('recommendation_settings', { ...recommendations, ...part });
    const select = (
        key: keyof LibrarySettingsValues,
        label: string,
        options: Array<[string, string]>,
    ) => (
        <label className="block space-y-1.5 text-sm" htmlFor={`${id}-${key}`}>
            <span id={`${id}-${key}-label`} className="block font-semibold fl-text-text">
                {label}
            </span>
            <select
                id={`${id}-${key}`}
                aria-labelledby={`${id}-${key}-label`}
                className={fieldClass}
                value={String(draft[key])}
                onChange={(event) =>
                    change(key, key === 'page_id' ? Number(event.target.value) : event.target.value)
                }
            >
                {!options.some(([value]) => value === String(draft[key])) && (
                    <option value={String(draft[key])} disabled>
                        {__('Unrecognized stored value', 'free-library')}
                    </option>
                )}
                {options.map(([value, title]) => (
                    <option key={value} value={value}>
                        {title}
                    </option>
                ))}
            </select>
        </label>
    );
    const secret = (key: SettingsSecret) => (
        <div className="space-y-2">
            <label className="block space-y-1.5 text-sm" htmlFor={`${id}-${key}`}>
                <span className="block font-semibold fl-text-text">
                    {secretLabels[key]}{' '}
                    <span className="font-normal fl-text-muted">
                        {snapshot.secrets[key]
                            ? __('· Configured', 'free-library')
                            : __('· Not configured', 'free-library')}
                    </span>
                </span>
                <input
                    id={`${id}-${key}`}
                    type="password"
                    autoComplete="new-password"
                    maxLength={2048}
                    className={fieldClass}
                    value={secrets[key] || ''}
                    disabled={clearSecrets.includes(key)}
                    placeholder={__('Leave blank to keep the saved value', 'free-library')}
                    onChange={(event) => changeSecret(key, event.target.value)}
                />
            </label>
            {snapshot.secrets[key] && (
                <label
                    htmlFor={`${id}-clear-${key}`}
                    className="flex items-center gap-2 text-xs fl-text-muted"
                >
                    <input
                        id={`${id}-clear-${key}`}
                        type="checkbox"
                        checked={clearSecrets.includes(key)}
                        onChange={(event) => clearSecret(key, event.target.checked)}
                    />
                    {__('Remove saved value on save', 'free-library')}
                </label>
            )}
        </div>
    );
    const card = (title: string, description: string, children: React.ReactNode) => (
        <section className="space-y-5 rounded-xl border fl-border-border fl-bg-surface p-4 sm:p-6">
            <div>
                <h3 className="text-lg font-semibold fl-text-text">{title}</h3>
                <p className="mt-1 text-sm leading-relaxed fl-text-muted">{description}</p>
            </div>
            {children}
        </section>
    );
    const connection = (service: GoogleService, label: string) => {
        const status = snapshot.status[service];
        return (
            <div className="space-y-3 rounded-lg border fl-border-border p-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h4 className="font-semibold fl-text-text">{label}</h4>
                    <span
                        className={`text-sm ${
                            status.connected ? 'fl-text-success' : 'fl-text-muted'
                        }`}
                    >
                        {status.connected
                            ? __('Connected', 'free-library')
                            : __('Not connected', 'free-library')}
                    </span>
                </div>
                <p className="text-xs fl-text-muted">
                    {__(
                        'Status reflects the saved authorization; it does not contact Google.',
                        'free-library',
                    )}
                </p>
                {status.expires_at > 0 && (
                    <p className="text-xs fl-text-muted">
                        {__('Authorization expiry:', 'free-library')}{' '}
                        {new Date(status.expires_at * 1000).toLocaleString()}
                    </p>
                )}
                <div className="flex flex-wrap gap-2">
                    <button
                        type="button"
                        className={buttonClass}
                        disabled={
                            dirty ||
                            reviewRequired ||
                            !status.configured ||
                            !snapshot.status.google_client_available
                        }
                        onClick={() => googleAction(service, 'connect')}
                    >
                        {status.connected
                            ? __('Reconnect', 'free-library')
                            : __('Connect', 'free-library')}
                    </button>
                    {status.connected && (
                        <button
                            type="button"
                            className={buttonClass}
                            disabled={dirty || reviewRequired}
                            onClick={() => googleAction(service, 'disconnect')}
                        >
                            {__('Disconnect', 'free-library')}
                        </button>
                    )}
                </div>
            </div>
        );
    };
    const visibilityOptions: Array<[string, string]> = [
        ['public', __('Public', 'free-library')],
        ['members_only', __('Members only', 'free-library')],
    ];

    return (
        <div className="space-y-5">
            {googled && (
                <p
                    role={googled === 'failed' ? 'alert' : 'status'}
                    className="rounded-lg border fl-border-border fl-bg-sunken p-4 text-sm fl-text-text"
                >
                    {googled === 'failed'
                        ? __(
                              'Google authorization did not complete. Review the connection status and try connecting again.',
                              'free-library',
                          )
                        : __(
                              'Google connection settings updated. Review each service’s status below.',
                              'free-library',
                          )}
                </p>
            )}
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 className="text-2xl font-bold fl-text-text">
                        {__('Settings', 'free-library')}
                    </h2>
                    <p className="mt-1 text-sm fl-text-muted">
                        {__(
                            'Configure this Library. Changes apply to everyone using it.',
                            'free-library',
                        )}
                    </p>
                </div>
                <button type="button" className={buttonClass} disabled={busy} onClick={reload}>
                    {__('Reload settings', 'free-library')}
                </button>
            </div>
            {error && (
                <div
                    role="alert"
                    className="rounded-lg border fl-border-danger fl-bg-danger-surface p-4 text-sm fl-text-danger"
                >
                    {error}{' '}
                    <span>
                        {__(
                            'Reload settings to review the saved values before retrying.',
                            'free-library',
                        )}
                    </span>
                </div>
            )}
            <form onSubmit={save} hidden={section === 'presentation' || section === 'assistant'}>
                <fieldset disabled={busy} className="min-w-0 space-y-6 border-0 p-0">
                    <div hidden={section !== 'general'} className="space-y-6">
                        {card(
                            __('Catalogue', 'free-library'),
                            __(
                                'Choose the catalogue page and default access. Existing item permissions remain unchanged.',
                                'free-library',
                            ),
                            <>
                                <div className="grid gap-5 sm:grid-cols-2">
                                    {select('page_id', __('Library page', 'free-library'), [
                                        ['0', __('No catalogue page', 'free-library')],
                                        ...snapshot.pages.map(
                                            (page) =>
                                                [String(page.id), page.title] as [string, string],
                                        ),
                                    ])}
                                    {select(
                                        'catalogue_visibility',
                                        __('Default catalogue visibility', 'free-library'),
                                        visibilityOptions,
                                    )}
                                    {select(
                                        'access_visibility',
                                        __('Default file and video access', 'free-library'),
                                        visibilityOptions,
                                    )}
                                </div>
                                {select(
                                    'catalogue_paging',
                                    __('Long lists in the catalogue', 'free-library'),
                                    [
                                        ['pages', __('In pages', 'free-library')],
                                        ['scroll', __('Go on while you scroll', 'free-library')],
                                    ],
                                )}
                                {toggle(
                                    'hide_catalogue_intro',
                                    __(
                                        'Leave out the heading and description above the catalogue',
                                        'free-library',
                                    ),
                                    __(
                                        'The page then starts with the search box. The name of the library stays in the title of the browser tab.',
                                        'free-library',
                                    ),
                                )}
                                <p className="text-xs fl-text-muted">
                                    {__(
                                        'To create or adopt a catalogue page, open Installation setup.',
                                        'free-library',
                                    )}
                                </p>
                            </>,
                        )}
                        {withoutHttps() &&
                            card(
                                __('Access from elsewhere', 'free-library'),
                                onThisComputerOnly()
                                    ? __(
                                          'The library opens on this computer only. Other devices and other people need an address that they can reach, with HTTPS.',
                                          'free-library',
                                      )
                                    : __(
                                          'The library has an address without HTTPS. Passwords can be read on the way, and assistants cannot be connected.',
                                          'free-library',
                                      ),
                                <p className="m-0 text-sm">
                                    <ReachGuide />
                                </p>,
                            )}
                        {card(
                            __('Comments and reviews', 'free-library'),
                            __(
                                'Below each item, people can say what they think of it. Switched off, comments that are already there stay readable.',
                                'free-library',
                            ),
                            <>
                                {select('comments', __('Who can comment', 'free-library'), [
                                    ['open', __('Everybody who logs in', 'free-library')],
                                    [
                                        'approval',
                                        __(
                                            'Everybody who logs in, once an editor has approved it',
                                            'free-library',
                                        ),
                                    ],
                                    ['off', __('Nobody', 'free-library')],
                                ])}
                                {checkbox(
                                    'personal-ratings',
                                    __('Let people rate works for themselves', 'free-library'),
                                    draft.personal_ratings === 'on',
                                    (on) => change('personal_ratings', on ? 'on' : 'off'),
                                    __(
                                        'One to five stars, without a review. Nobody else sees them, and the catalogue can be sorted by them.',
                                        'free-library',
                                    ),
                                )}
                            </>,
                        )}
                        {draft.invitations_enabled !== undefined &&
                            card(
                                __('Invitations', 'free-library'),
                                __(
                                    'An invitation is a link with which one person makes one account in this library.',
                                    'free-library',
                                ),
                                toggle(
                                    'invitations_enabled',
                                    __('Let administrators invite people', 'free-library'),
                                    __(
                                        'You invite somebody under "People", once the page is loaded again. Switched off, no invitation works.',
                                        'free-library',
                                    ),
                                ),
                            )}
                        {card(
                            __('Reading apps', 'free-library'),
                            __(
                                'Members can add this library to an app on their phone, tablet or e-reader, find books there and download them.',
                                'free-library',
                            ),
                            toggle(
                                'reading_apps_enabled',
                                __('Let members connect reading apps', 'free-library'),
                                __(
                                    'Each app gets a password of its own, which opens only the books its owner can read here. Switching this off stops all of them.',
                                    'free-library',
                                ),
                            ),
                        )}
                        {card(
                            __('Recommendations', 'free-library'),
                            __(
                                'People can recommend what is elsewhere, with a link and a word on why. Recommendations have a page of their own, apart from the catalogue. A library for oneself hardly needs them.',
                                'free-library',
                            ),
                            <>
                                {checkbox(
                                    'recommendations-used',
                                    __('Have recommendations in this library', 'free-library'),
                                    recommendations.used,
                                    (used) => changeRecommendations({ used }),
                                    __(
                                        'Switched off, nothing is lost: a work that was recommended stays in the catalogue as any other, and is a recommendation again when you switch this on.',
                                        'free-library',
                                    ),
                                )}
                                {recommendations.used && (
                                    <>
                                        {checkbox(
                                            'recommendations-enabled',
                                            __('Allow editorial selections', 'free-library'),
                                            recommendations.enabled,
                                            (enabled) => changeRecommendations({ enabled }),
                                            __(
                                                'Administrators and curators can then recommend in the name of the library.',
                                                'free-library',
                                            ),
                                        )}
                                        <div className="grid gap-5 sm:grid-cols-2">
                                            {(['label', 'curator_name'] as const).map((key) => (
                                                <label
                                                    key={key}
                                                    htmlFor={`${id}-recommendation-${key}`}
                                                    className="block space-y-1.5 text-sm"
                                                >
                                                    <span className="block font-semibold">
                                                        {key === 'label'
                                                            ? __(
                                                                  'Label of a selection',
                                                                  'free-library',
                                                              )
                                                            : __(
                                                                  'Name of the curator',
                                                                  'free-library',
                                                              )}
                                                    </span>
                                                    <input
                                                        id={`${id}-recommendation-${key}`}
                                                        className={fieldClass}
                                                        maxLength={key === 'label' ? 120 : 190}
                                                        value={recommendations[key]}
                                                        onChange={(event) =>
                                                            changeRecommendations({
                                                                [key]: event.target.value,
                                                            })
                                                        }
                                                    />
                                                </label>
                                            ))}
                                        </div>
                                        {checkbox(
                                            'recommendation-show-note',
                                            __('Display editorial notes', 'free-library'),
                                            recommendations.show_note,
                                            (shown) => changeRecommendations({ show_note: shown }),
                                        )}
                                    </>
                                )}
                            </>,
                        )}
                        {card(
                            __('Translation & profiles', 'free-library'),
                            __(
                                'Enable translation features once the installation is ready.',
                                'free-library',
                            ),
                            <>
                                {!snapshot.status.localization_ready && (
                                    <p className="rounded-lg fl-bg-warning-surface p-3 text-sm fl-text-warning">
                                        {__(
                                            'Translation features need the localization migration to be applied and verified before they can be enabled.',
                                            'free-library',
                                        )}
                                    </p>
                                )}
                                {toggle(
                                    'localization_enabled',
                                    __('Translation workspace', 'free-library'),
                                    undefined,
                                    !snapshot.status.localization_ready &&
                                        !draft.localization_enabled,
                                )}
                                {toggle(
                                    'variant_player_enabled',
                                    __('Localized media variants', 'free-library'),
                                    undefined,
                                    !snapshot.status.localization_ready &&
                                        !draft.variant_player_enabled,
                                )}
                                {text(
                                    'bp_bio_field_name',
                                    __('BuddyPress biography field', 'free-library'),
                                    __(
                                        'Exact profile field name, such as Bio. Used when BuddyPress is available.',
                                        'free-library',
                                    ),
                                )}
                            </>,
                        )}
                    </div>
                    <div hidden={section !== 'google'} className="space-y-6">
                        {card(
                            __('Upload & video defaults', 'free-library'),
                            __(
                                'How videos are kept and played, and the folder in Google Drive.',
                                'free-library',
                            ),
                            <>
                                <div className="grid gap-5 sm:grid-cols-2">
                                    {select(
                                        'video_stream_provider',
                                        __('Video streaming', 'free-library'),
                                        [
                                            ['youtube', 'YouTube'],
                                            ['original_file', __('Original file', 'free-library')],
                                        ],
                                    )}
                                    {select(
                                        'video_archive_provider',
                                        __('Video archive', 'free-library'),
                                        [
                                            ['google_drive', 'Google Drive'],
                                            ['local', __('Local storage', 'free-library')],
                                        ],
                                    )}
                                    {text(
                                        'google_drive_folder_id',
                                        __('Google Drive upload folder ID', 'free-library'),
                                    )}
                                    {text(
                                        'direct_upload_threshold',
                                        __('Direct upload threshold (MB)', 'free-library'),
                                        __(
                                            'Larger files upload directly from the browser to Google Drive.',
                                            'free-library',
                                        ),
                                        { min: 1, max: 102400 },
                                    )}
                                </div>
                                <p className="text-sm fl-text-muted">
                                    {__(
                                        'Unlisted YouTube videos and shareable Google Drive links are not strictly private.',
                                        'free-library',
                                    )}
                                </p>
                                <p className="text-sm fl-text-text">
                                    {__(
                                        'New files are stored on this server, in Google Drive or in an S3 bucket.',
                                        'free-library',
                                    )}{' '}
                                    <Link
                                        to="?tab=files&storage=1"
                                        className="font-bold fl-text-link"
                                    >
                                        {__('Choose where', 'free-library')}
                                    </Link>
                                </p>
                            </>,
                        )}
                        {card(
                            __('Google connections', 'free-library'),
                            __(
                                'Save your credentials, then connect each service. Use one shared OAuth web client with the Drive and YouTube APIs enabled.',
                                'free-library',
                            ),
                            <>
                                {!snapshot.status.google_client_available && (
                                    <p role="status" className="text-sm fl-text-warning">
                                        {__(
                                            'The Google client library is unavailable. Install the complete Library plugin package to connect.',
                                            'free-library',
                                        )}
                                    </p>
                                )}
                                {text(
                                    'google_oauth_client_id',
                                    __('Shared OAuth client ID', 'free-library'),
                                )}
                                {secret('google_oauth_client_secret')}
                                <label
                                    htmlFor={`${id}-redirect-uri`}
                                    className="block space-y-1.5 text-sm"
                                >
                                    <span className="block font-semibold">
                                        {__('Authorized redirect URI', 'free-library')}
                                    </span>
                                    <input
                                        id={`${id}-redirect-uri`}
                                        readOnly
                                        className={fieldClass}
                                        value={snapshot.status.oauth_redirect_uri}
                                        onFocus={(event) => event.currentTarget.select()}
                                    />
                                    <span className="block text-xs fl-text-muted">
                                        {__(
                                            'Register this exact address in Google Cloud. Existing callback registrations continue to work.',
                                            'free-library',
                                        )}
                                    </span>
                                </label>
                                {dirty && (
                                    <p className="text-sm fl-text-warning">
                                        {__(
                                            'Save or discard your changes before managing connections.',
                                            'free-library',
                                        )}
                                    </p>
                                )}
                                <div className="grid gap-4 sm:grid-cols-2">
                                    {connection('drive', 'Google Drive')}
                                    {connection('youtube', 'YouTube')}
                                </div>
                                <details className="rounded-lg border fl-border-border p-4">
                                    <summary className="cursor-pointer text-sm font-semibold">
                                        {__('Legacy service credentials', 'free-library')}
                                    </summary>
                                    <div className="mt-5 space-y-5">
                                        <p className="text-sm fl-text-muted">
                                            {__(
                                                'These remain available as fallbacks when shared credentials are not configured.',
                                                'free-library',
                                            )}
                                        </p>
                                        {text(
                                            'google_drive_client_id',
                                            __('Drive client ID', 'free-library'),
                                        )}
                                        {secret('google_drive_client_secret')}
                                        <button
                                            type="button"
                                            disabled={
                                                dirty ||
                                                reviewRequired ||
                                                !draft.google_drive_client_id ||
                                                !snapshot.secrets.google_drive_client_secret
                                            }
                                            className={buttonClass}
                                            onClick={() => googleAction('drive', 'migrate')}
                                        >
                                            {__(
                                                'Use Drive credentials for both services',
                                                'free-library',
                                            )}
                                        </button>
                                        {text(
                                            'youtube_client_id',
                                            __('YouTube client ID', 'free-library'),
                                        )}
                                        {secret('youtube_client_secret')}
                                        <button
                                            type="button"
                                            disabled={
                                                dirty ||
                                                reviewRequired ||
                                                !draft.youtube_client_id ||
                                                !snapshot.secrets.youtube_client_secret
                                            }
                                            className={buttonClass}
                                            onClick={() => googleAction('youtube', 'migrate')}
                                        >
                                            {__(
                                                'Use YouTube credentials for both services',
                                                'free-library',
                                            )}
                                        </button>
                                    </div>
                                </details>
                            </>,
                        )}
                        {card(
                            __('Book metadata', 'free-library'),
                            __(
                                'An optional Google Books API key enables ISBN lookups.',
                                'free-library',
                            ),
                            secret('google_api_key'),
                        )}
                    </div>
                    <div hidden={section !== 'encryption'} className="space-y-6">
                        {card(
                            __('File encryption', 'free-library'),
                            __(
                                'Encrypt supported uploads before storing them, both locally and on Google Drive. Videos and subtitles stay unencrypted for streaming.',
                                'free-library',
                            ),
                            <>
                                {toggle(
                                    'encryption_enable',
                                    __(
                                        'Encrypt supported uploads (local and Google Drive)',
                                        'free-library',
                                    ),
                                    undefined,
                                    !snapshot.secrets.encryption_key && !draft.encryption_enable,
                                )}
                                <div className="space-y-3 rounded-lg fl-bg-sunken p-4">
                                    <p className="text-sm font-semibold">
                                        {snapshot.secrets.encryption_key
                                            ? __('Encryption key configured', 'free-library')
                                            : __('No encryption key configured', 'free-library')}
                                    </p>
                                    <p className="text-sm leading-relaxed fl-text-muted">
                                        {__(
                                            'Keep a secure backup of this key. Losing or replacing it makes existing encrypted files unreadable.',
                                            'free-library',
                                        )}
                                    </p>
                                    <button
                                        type="button"
                                        className={buttonClass}
                                        disabled={dirty || reviewRequired}
                                        onClick={() =>
                                            keyAction(
                                                snapshot.secrets.encryption_key
                                                    ? 'reveal'
                                                    : 'generate',
                                            )
                                        }
                                    >
                                        {snapshot.secrets.encryption_key
                                            ? __('Show key for backup', 'free-library')
                                            : __('Generate encryption key', 'free-library')}
                                    </button>
                                    {revealedKey && (
                                        <div className="space-y-2">
                                            <label
                                                htmlFor={`${id}-revealed-key`}
                                                className="block space-y-1.5 text-sm"
                                            >
                                                <span className="block font-semibold">
                                                    {__(
                                                        'Encryption key · hides after one minute',
                                                        'free-library',
                                                    )}
                                                </span>
                                                <input
                                                    id={`${id}-revealed-key`}
                                                    className={fieldClass}
                                                    readOnly
                                                    value={revealedKey}
                                                    onFocus={(event) =>
                                                        event.currentTarget.select()
                                                    }
                                                    autoComplete="off"
                                                />
                                            </label>
                                            <button
                                                type="button"
                                                className={buttonClass}
                                                onClick={() => hideKey()}
                                            >
                                                {__('Hide key', 'free-library')}
                                            </button>
                                        </div>
                                    )}
                                </div>
                                <label
                                    htmlFor={`${id}-mime-types`}
                                    className="block space-y-1.5 text-sm"
                                >
                                    <span className="block font-semibold">
                                        {__('Encrypted file MIME types', 'free-library')}
                                    </span>
                                    <textarea
                                        id={`${id}-mime-types`}
                                        rows={8}
                                        maxLength={8192}
                                        className={`${fieldClass} font-mono`}
                                        value={draft.encryption_mimetypes}
                                        onChange={(event) =>
                                            change('encryption_mimetypes', event.target.value)
                                        }
                                    />
                                    <span className="block text-xs fl-text-muted">
                                        {__(
                                            'One MIME type per line. Videos and recognized video formats are always excluded.',
                                            'free-library',
                                        )}
                                    </span>
                                </label>
                                <p className="text-sm fl-text-muted">
                                    {__(
                                        'Only new uploads are encrypted. Existing files keep their current storage.',
                                        'free-library',
                                    )}
                                </p>
                            </>,
                        )}
                        {card(
                            __('PDF covers', 'free-library'),
                            snapshot.status.imagick_available
                                ? __(
                                      'Imagick is available for PDF cover generation.',
                                      'free-library',
                                  )
                                : __(
                                      'Imagick is unavailable. Automatic PDF cover generation is disabled.',
                                      'free-library',
                                  ),
                            null,
                        )}
                    </div>
                </fieldset>
                {section !== 'setup' && (
                    <div className="sticky bottom-0 z-10 mt-6 flex flex-wrap items-center justify-between gap-3 rounded-xl border fl-border-border fl-bg-surface p-4 shadow-sm">
                        <p role="status" className="text-sm fl-text-muted">
                            {busy
                                ? __('Working…', 'free-library')
                                : settingsDirty
                                  ? __('You have unsaved changes.', 'free-library')
                                  : presentationDirty
                                    ? __(
                                          'You have unsaved catalogue presentation changes.',
                                          'free-library',
                                      )
                                    : __('Settings are up to date.', 'free-library')}
                        </p>
                        <button
                            type="submit"
                            disabled={busy || reviewRequired || !settingsDirty}
                            className="rounded-lg fl-bg-action px-5 py-2.5 text-sm font-semibold fl-text-on-action hover:fl-bg-action-hover disabled:opacity-50 disabled:cursor-not-allowed"
                        >
                            {busy
                                ? __('Saving…', 'free-library')
                                : __('Save settings', 'free-library')}
                        </button>
                    </div>
                )}
            </form>
            {presentationOpened && (
                <div hidden={section !== 'presentation'}>
                    <Suspense fallback={<LoadingStatus label={__('Loading…', 'free-library')} />}>
                        <CataloguePresentation onDirtyChange={setPresentationDirty} />
                    </Suspense>
                    {onHighlights && (
                        <section className="mt-6 flex flex-wrap items-center justify-between gap-x-8 gap-y-4 rounded-xl border fl-border-border p-5">
                            <div className="min-w-0 flex-1 basis-80">
                                <h3 className="text-lg font-semibold">
                                    {__('Highlights', 'free-library')}
                                </h3>
                                <p className="mt-1 text-sm fl-text-muted">
                                    {__(
                                        'A row of works above the catalogue, chosen by the people who look after it.',
                                        'free-library',
                                    )}
                                </p>
                            </div>
                            <button type="button" className={buttonClass} onClick={onHighlights}>
                                {__('Manage highlights', 'free-library')}
                            </button>
                        </section>
                    )}
                </div>
            )}
            {section === 'assistant' && (
                <Suspense fallback={<LoadingStatus label={__('Loading…', 'free-library')} />}>
                    <ConnectAssistant />
                </Suspense>
            )}
            {setupOpened && (
                <div hidden={section !== 'setup'}>
                    {dirty && (
                        <p className="rounded-lg fl-bg-warning-surface p-4 text-sm fl-text-warning">
                            {__(
                                'Save your settings in another section (or reload to discard them), and save the catalogue presentation, before opening installation setup.',
                                'free-library',
                            )}
                        </p>
                    )}
                    <div hidden={dirty}>
                        <Suspense
                            fallback={
                                <LoadingStatus
                                    label={__('Loading installation setup…', 'free-library')}
                                />
                            }
                        >
                            <InstallationSetup onSetUp={onSetUp} />
                        </Suspense>
                    </div>
                </div>
            )}
        </div>
    );
}
