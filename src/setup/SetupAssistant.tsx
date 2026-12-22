import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { useNotifications } from '../contexts/NotificationsContext';
import { useManagementOwner } from '../hooks/useManagementOwner';
import {
    commandFromDraft,
    draftFromState,
    publicPresentationDraftFromState,
    isSetupConflict,
    setupErrorMessage,
    validateDraft,
    validatePresetSchema,
    validateSetupState,
    type CompatibilityProfile,
    type IdentityKind,
    type PresetSchema,
    type PublicPresentationDraft,
    type SetupApiClient,
    type SetupDraft,
    type SetupState,
    type Visibility,
} from './types';
import { presetLabel, previewDimensionLabel, previewReasonLabel, visibilityLabel } from './labels';
import { AdoptionPanel } from './AdoptionPanel';
import { productName } from '../utils/productName';
import { useAdoptionWorkflow } from './useAdoptionWorkflow';
import { usePublicPresentation } from './usePublicPresentation';

export {
    adoptionReasonLabel,
    presetLabel,
    previewDimensionLabel,
    previewReasonLabel,
} from './labels';

type AssistantStatus =
    'loading' | 'editing' | 'saving' | 'saved' | 'load-error' | 'conflict' | 'save-error';

interface SetupAssistantProps {
    client: SetupApiClient;
    /** Whether a field holds something that was not saved. */
    onUnsaved?: (unsaved: boolean) => void;
}

const differs = <T extends object>(draft: T, saved: T): boolean =>
    (Object.keys(saved) as (keyof T)[]).some((field) => draft[field] !== saved[field]);

const emptyDraft: SetupDraft = {
    identityKind: null,
    identityName: '',
    identitySlug: '',
    compatibilityProfile: null,
};

export const SetupBootstrapError = () => (
    <section
        className="free-library-setup-assistant free-library-setup-bootstrap-error"
        aria-labelledby="free-library-setup-bootstrap-error-heading"
    >
        <div className="free-library-setup-error" role="alert" aria-live="assertive" tabIndex={-1}>
            <h2 id="free-library-setup-bootstrap-error-heading">
                {__('Setup assistant unavailable', 'free-library')}
            </h2>
            <p>
                {__(
                    'The setup assistant could not verify its secure connection settings. Refresh the page or contact an administrator.',
                    'free-library',
                )}
            </p>
        </div>
    </section>
);

/** Reader-facing label for a preset descriptor's deferred feature slug. */
const deferredFeatureLabel = (feature: string): string => {
    const labels: Record<string, string> = {
        invitations: __('Invitations', 'free-library'),
        native_workspaces: __('Native workspaces', 'free-library'),
        source_connectors: __('Source connectors', 'free-library'),
    };
    return labels[feature] || feature;
};

const validationFieldIds: Record<keyof SetupDraft, string> = {
    identityKind: 'free-library-setup-kind',
    identityName: 'free-library-setup-name',
    identitySlug: 'free-library-setup-slug',
    compatibilityProfile: 'free-library-setup-profile',
};

const publicPresentationFieldIds: Record<keyof PublicPresentationDraft, string> = {
    catalogueName: 'free-library-setup-public-catalogue-name',
    catalogueSummary: 'free-library-setup-public-catalogue-summary',
};

export const SetupAssistant = ({ client, onUnsaved }: SetupAssistantProps) => {
    const { notify, confirm: requestConfirmation } = useNotifications();
    const [status, setStatus] = useState<AssistantStatus>('loading');

    const [state, setState] = useState<SetupState | null>(null);
    const [draft, setDraft] = useState<SetupDraft>(emptyDraft);
    const owner = useManagementOwner(client);
    const isCurrent = owner.current;
    const {
        state: publicPresentationState,
        draft: publicPresentationDraft,
        status: publicPresentationStatus,
        errors: publicPresentationErrors,
        errorText: publicPresentationErrorText,
        load: loadPublicPresentation,
        update: updatePublicPresentationDraft,
        save: savePublicPresentation,
    } = usePublicPresentation(client, isCurrent, notify);
    const unsaved =
        (state !== null && differs(draft, draftFromState(state))) ||
        (publicPresentationState !== null &&
            differs(
                publicPresentationDraft,
                publicPresentationDraftFromState(publicPresentationState),
            ));
    useEffect(() => {
        onUnsaved?.(unsaved);
        return () => onUnsaved?.(false);
    }, [onUnsaved, unsaved]);
    const [presets, setPresets] = useState<PresetSchema | null>(null);

    const [validationErrors, setValidationErrors] = useState<
        Partial<Record<keyof SetupDraft, string>>
    >({});
    const [errorMessage, setErrorMessage] = useState('');

    const loadRequest = useRef(0);

    const assistantRef = useRef<HTMLElement | null>(null);
    const focusValidationError = useRef(false);
    const validationSummaryRef = useRef<HTMLDivElement | null>(null);

    useEffect(() => {
        if (!focusValidationError.current || Object.keys(validationErrors).length === 0) return;
        focusValidationError.current = false;
        const firstField = Object.keys(validationErrors)[0] as keyof SetupDraft;
        const target = assistantRef.current?.querySelector<HTMLElement>(
            `#${validationFieldIds[firstField]}`,
        );
        if (target instanceof HTMLElement) {
            target.focus();
        } else {
            validationSummaryRef.current?.focus();
        }
    }, [validationErrors]);

    useEffect(() => {
        if (Object.keys(publicPresentationErrors).length === 0) {
            return;
        }
        const firstField = Object.keys(
            publicPresentationErrors,
        )[0] as keyof PublicPresentationDraft;
        assistantRef.current
            ?.querySelector<HTMLElement>(`#${publicPresentationFieldIds[firstField]}`)
            ?.focus();
    }, [publicPresentationErrors]);

    const adoptionWorkflow = useAdoptionWorkflow({
        client,
        isCurrent,
        state,
        presets,
        setState,
        notify,
        requestConfirmation,
    });
    const {
        completeExposureChoices,
        previewStatus,
        selectedPresetId,
        setSelectedPresetId,
        exposureChoices,
        setExposureChoices,
        preview,
        setAdoptionStatus,
        adoptionRequestStatus,
        setAdoptionErrorText,
        exposureRefreshRequired,
        setExposureRefreshRequired,
        previewErrorMessage,
        clearLocalReview,
        requestAdoptionStatus,
        selectedPreset,
        previewAdoption,
    } = adoptionWorkflow;

    const load = useCallback(
        async (preserveDraft = false) => {
            if (!isCurrent()) return;
            const requestNumber = ++loadRequest.current;
            if (!preserveDraft) {
                setStatus('loading');
                setErrorMessage('');
            }
            try {
                const [rawState, rawPresets, adoptionLoadResult] = await Promise.all([
                    client.getState(),
                    client.getPresets(),
                    requestAdoptionStatus(),
                ]);
                if (!isCurrent() || requestNumber !== loadRequest.current) return;
                const nextState = validateSetupState(rawState);
                const nextPresets = validatePresetSchema(rawPresets);
                if (
                    !nextState ||
                    !nextPresets ||
                    (!adoptionLoadResult.stale && !adoptionLoadResult.status)
                ) {
                    throw { code: 'free_library_setup_invalid_response' };
                }
                setState(nextState);
                setPresets(nextPresets);
                if (adoptionLoadResult.status) {
                    setAdoptionStatus(adoptionLoadResult.status);
                    setAdoptionErrorText('');
                }
                if (!preserveDraft) setDraft(draftFromState(nextState));
                setSelectedPresetId((current) =>
                    current && nextPresets.presets[current]
                        ? current
                        : nextPresets.preset_ids[0] || '',
                );
                setStatus('editing');
                setValidationErrors({});
            } catch (error) {
                if (!isCurrent() || requestNumber !== loadRequest.current) return;
                setStatus('load-error');
                setErrorMessage(setupErrorMessage(error, 'load'));
                notify(setupErrorMessage(error, 'load'), { kind: 'error' });
            }
        },
        [
            client,
            notify,
            requestAdoptionStatus,
            isCurrent,
            setAdoptionStatus,
            setAdoptionErrorText,
            setSelectedPresetId,
        ],
    );

    useEffect(() => {
        void load();
    }, [load]);

    const updateDraft = (patch: Partial<SetupDraft>) => {
        setDraft((current) => ({ ...current, ...patch }));
        setValidationErrors({});
        if (status === 'saved' || status === 'conflict' || status === 'save-error')
            setStatus('editing');
        setErrorMessage('');
    };

    const save = async () => {
        if (!isCurrent()) return;
        if (!state || status === 'saving') return;
        const errors = validateDraft(draft);
        if (Object.keys(errors).length > 0) {
            focusValidationError.current = true;
            setValidationErrors(errors);
            setStatus('editing');
            setErrorMessage(
                __('Complete the required installation details before saving.', 'free-library'),
            );
            return;
        }

        setStatus('saving');
        setErrorMessage('');
        try {
            const nextState = await client.replaceState(commandFromDraft(state, draft));
            if (!isCurrent()) return;
            setState(nextState);
            setDraft(draftFromState(nextState));
            setStatus('saved');
            setValidationErrors({});
            notify(__('Installation details saved.', 'free-library'), {
                kind: 'success',
            });
        } catch (error) {
            if (!isCurrent()) return;
            const message = setupErrorMessage(error, 'save');
            if (isSetupConflict(error)) {
                try {
                    const currentState = await client.getState();
                    if (!isCurrent()) return;
                    setState(currentState);
                    setStatus('conflict');
                    setErrorMessage(message);
                    notify(message, { kind: 'error' });
                } catch (reloadError) {
                    if (!isCurrent()) return;
                    const reloadMessage = setupErrorMessage(reloadError, 'save');
                    setStatus('save-error');
                    setErrorMessage(reloadMessage);
                    notify(reloadMessage, { kind: 'error' });
                }
                return;
            }
            setStatus('save-error');
            setErrorMessage(message);
            notify(message, { kind: 'error' });
        }
    };

    const saveLabel =
        status === 'saving'
            ? __('Saving…', 'free-library')
            : status === 'saved'
              ? __('Saved', 'free-library')
              : __('Save installation details', 'free-library');
    const publicPresentationSaveLabel =
        publicPresentationStatus === 'saving'
            ? __('Saving…', 'free-library')
            : publicPresentationStatus === 'saved'
              ? __('Saved', 'free-library')
              : __('Save public catalogue copy', 'free-library');

    if (!owner.valid)
        return (
            <p role="alert">
                {__('The session changed. Reload before managing setup.', 'free-library')}
            </p>
        );

    return (
        <section
            ref={assistantRef}
            className="free-library-setup-assistant"
            aria-labelledby="free-library-setup-heading"
        >
            <div className="free-library-setup-header">
                <div>
                    <h2 id="free-library-setup-heading">
                        {__('Define this library installation', 'free-library')}
                    </h2>
                    <p>
                        {__(
                            'Choose the identity and compatibility profile that describe this installation. Presets below are planning previews only; they do not change library settings or permissions.',
                            'free-library',
                        )}
                    </p>
                </div>
                <span className="free-library-setup-status" aria-live="polite">
                    {status === 'loading' && __('Loading…', 'free-library')}
                    {status === 'saving' && __('Saving…', 'free-library')}
                    {status === 'saved' && __('Saved', 'free-library')}
                    {status === 'conflict' && __('Review required', 'free-library')}
                </span>
            </div>

            {status === 'loading' && (
                <p className="free-library-setup-loading" aria-live="polite">
                    {__('Loading the current setup state…', 'free-library')}
                </p>
            )}
            {(status === 'load-error' || status === 'save-error' || status === 'conflict') && (
                <div className="free-library-setup-error" role="alert">
                    <p>{errorMessage}</p>
                    {status === 'load-error' && (
                        <button type="button" className="button" onClick={() => void load()}>
                            {__('Retry loading', 'free-library')}
                        </button>
                    )}
                    {status === 'conflict' && (
                        <p>
                            {__(
                                'Your draft is still present. Check it, then use the save button to retry against the newly loaded revision.',
                                'free-library',
                            )}
                        </p>
                    )}
                </div>
            )}

            {Object.keys(validationErrors).length > 0 && (
                <div
                    id="free-library-setup-validation-summary"
                    className="free-library-setup-error free-library-setup-validation-summary"
                    role="alert"
                    aria-live="assertive"
                    tabIndex={-1}
                    ref={validationSummaryRef}
                >
                    <h3>{__('Review required fields', 'free-library')}</h3>
                    <p>{__('Correct the highlighted fields before saving.', 'free-library')}</p>
                    <ul>
                        {Object.values(validationErrors).map((message) => (
                            <li key={message}>{message}</li>
                        ))}
                    </ul>
                </div>
            )}

            {state && (
                <form
                    className="free-library-setup-form"
                    onSubmit={(event) => {
                        event.preventDefault();
                        void save();
                    }}
                >
                    <fieldset disabled={status === 'saving'}>
                        <legend>{__('Installation identity', 'free-library')}</legend>
                        <div className="free-library-setup-field">
                            <label htmlFor="free-library-setup-kind">
                                {__('Identity type', 'free-library')}
                            </label>
                            <select
                                id="free-library-setup-kind"
                                value={draft.identityKind || ''}
                                onChange={(event) =>
                                    updateDraft({
                                        identityKind: (event.target.value ||
                                            null) as IdentityKind | null,
                                    })
                                }
                                aria-invalid={Boolean(validationErrors.identityKind)}
                                aria-describedby={
                                    validationErrors.identityKind
                                        ? 'free-library-setup-kind-error'
                                        : undefined
                                }
                            >
                                <option value="">
                                    {__('Choose an identity type', 'free-library')}
                                </option>
                                <option value="personal">{__('Personal', 'free-library')}</option>
                                <option value="organization">
                                    {__('Organization', 'free-library')}
                                </option>
                            </select>
                            {validationErrors.identityKind && (
                                <span
                                    id="free-library-setup-kind-error"
                                    className="free-library-setup-field-error"
                                >
                                    {validationErrors.identityKind}
                                </span>
                            )}
                        </div>
                        <div className="free-library-setup-field">
                            <label htmlFor="free-library-setup-name">
                                {__('Name', 'free-library')}
                            </label>
                            <input
                                id="free-library-setup-name"
                                type="text"
                                value={draft.identityName}
                                onChange={(event) =>
                                    updateDraft({ identityName: event.target.value })
                                }
                                aria-invalid={Boolean(validationErrors.identityName)}
                                aria-describedby={
                                    validationErrors.identityName
                                        ? 'free-library-setup-name-error'
                                        : undefined
                                }
                            />
                            {validationErrors.identityName && (
                                <span
                                    id="free-library-setup-name-error"
                                    className="free-library-setup-field-error"
                                >
                                    {validationErrors.identityName}
                                </span>
                            )}
                        </div>
                        <div className="free-library-setup-field">
                            <label htmlFor="free-library-setup-slug">
                                {__('Slug (optional)', 'free-library')}
                            </label>
                            <input
                                id="free-library-setup-slug"
                                type="text"
                                value={draft.identitySlug}
                                onChange={(event) =>
                                    updateDraft({ identitySlug: event.target.value })
                                }
                                aria-describedby="free-library-setup-slug-help"
                            />
                            <span
                                id="free-library-setup-slug-help"
                                className="free-library-setup-help"
                            >
                                {__(
                                    'The server will sanitize this value. Leave it empty to let the server keep it empty.',
                                    'free-library',
                                )}
                            </span>
                        </div>
                    </fieldset>

                    <fieldset disabled={status === 'saving'}>
                        <legend>{__('Compatibility profile', 'free-library')}</legend>
                        <div className="free-library-setup-field">
                            <label htmlFor="free-library-setup-profile">
                                {__('Profile', 'free-library')}
                            </label>
                            <select
                                id="free-library-setup-profile"
                                value={draft.compatibilityProfile || ''}
                                onChange={(event) =>
                                    updateDraft({
                                        compatibilityProfile: (event.target.value ||
                                            null) as Exclude<CompatibilityProfile, 'legacy'> | null,
                                    })
                                }
                                aria-invalid={Boolean(validationErrors.compatibilityProfile)}
                                aria-describedby={
                                    [
                                        'free-library-setup-profile-help',
                                        validationErrors.compatibilityProfile
                                            ? 'free-library-setup-profile-error'
                                            : undefined,
                                    ]
                                        .filter(Boolean)
                                        .join(' ') || undefined
                                }
                            >
                                <option value="">
                                    {__('Choose a compatibility profile', 'free-library')}
                                </option>
                                <option value="neutral">
                                    {sprintf(
                                        /* translators: %s: Library name. */
                                        __('Neutral %s', 'free-library'),
                                        productName(),
                                    )}
                                </option>
                                <option value="iarf">
                                    {__('Host-managed organization', 'free-library')}
                                </option>
                            </select>
                            <span
                                id="free-library-setup-profile-help"
                                className="free-library-setup-help"
                            >
                                {__(
                                    'This profile is an explicit choice. It is never inferred from optional integrations.',
                                    'free-library',
                                )}
                            </span>
                            {validationErrors.compatibilityProfile && (
                                <span
                                    id="free-library-setup-profile-error"
                                    className="free-library-setup-field-error"
                                >
                                    {validationErrors.compatibilityProfile}
                                </span>
                            )}
                        </div>
                    </fieldset>

                    <div className="free-library-setup-actions">
                        <button
                            type="submit"
                            className="button button-primary"
                            disabled={status === 'saving'}
                            aria-busy={status === 'saving'}
                        >
                            {saveLabel}
                        </button>
                        <span className="free-library-setup-revision" aria-live="polite">
                            {__('Current revision:', 'free-library')} {state.revision}
                        </span>
                    </div>
                </form>
            )}

            {!publicPresentationState &&
                (publicPresentationStatus === 'loading' ||
                    publicPresentationStatus === 'load-error') && (
                    <section
                        className="free-library-setup-form"
                        aria-labelledby="free-library-setup-public-presentation-heading"
                    >
                        <h3 id="free-library-setup-public-presentation-heading">
                            {__('Public catalogue presentation', 'free-library')}
                        </h3>
                        {publicPresentationStatus === 'loading' ? (
                            <p className="free-library-setup-loading" aria-live="polite">
                                {__('Loading the public catalogue copy…', 'free-library')}
                            </p>
                        ) : (
                            <div className="free-library-setup-error" role="alert">
                                <p>{publicPresentationErrorText}</p>
                                <button
                                    id="free-library-setup-retry-public-presentation"
                                    type="button"
                                    className="button"
                                    onClick={() => void loadPublicPresentation()}
                                >
                                    {__('Retry public catalogue copy', 'free-library')}
                                </button>
                            </div>
                        )}
                    </section>
                )}

            {publicPresentationState && (
                <form
                    className="free-library-setup-form"
                    aria-labelledby="free-library-setup-public-presentation-heading"
                    onSubmit={(event) => {
                        event.preventDefault();
                        void savePublicPresentation();
                    }}
                >
                    <fieldset disabled={publicPresentationStatus === 'saving'}>
                        <legend id="free-library-setup-public-presentation-heading">
                            {__('Public catalogue presentation', 'free-library')}
                        </legend>
                        <p className="free-library-setup-help">
                            {__(
                                'These values are public catalogue copy. They are deliberately separate from the private installation identity and are never filled from it automatically.',
                                'free-library',
                            )}
                        </p>
                        {publicPresentationErrorText && (
                            <div className="free-library-setup-error" role="alert">
                                <p>{publicPresentationErrorText}</p>
                                {publicPresentationStatus === 'conflict' && (
                                    <p>
                                        {__(
                                            'Your public-copy draft is still present. Review it, then save again to retry against the newly loaded revision.',
                                            'free-library',
                                        )}
                                    </p>
                                )}
                            </div>
                        )}
                        <div className="free-library-setup-field">
                            <label htmlFor="free-library-setup-public-catalogue-name">
                                {__('Public catalogue name', 'free-library')}
                            </label>
                            <input
                                id="free-library-setup-public-catalogue-name"
                                type="text"
                                maxLength={190}
                                value={publicPresentationDraft.catalogueName}
                                onChange={(event) =>
                                    updatePublicPresentationDraft({
                                        catalogueName: event.target.value,
                                    })
                                }
                                aria-invalid={Boolean(publicPresentationErrors.catalogueName)}
                                aria-describedby={
                                    publicPresentationErrors.catalogueName
                                        ? 'free-library-setup-public-catalogue-name-error'
                                        : undefined
                                }
                            />
                            {publicPresentationErrors.catalogueName && (
                                <span
                                    id="free-library-setup-public-catalogue-name-error"
                                    className="free-library-setup-field-error"
                                >
                                    {publicPresentationErrors.catalogueName}
                                </span>
                            )}
                        </div>
                        <div className="free-library-setup-field">
                            <label htmlFor="free-library-setup-public-catalogue-summary">
                                {__('Public catalogue summary', 'free-library')}
                            </label>
                            <textarea
                                id="free-library-setup-public-catalogue-summary"
                                rows={3}
                                maxLength={500}
                                value={publicPresentationDraft.catalogueSummary}
                                onChange={(event) =>
                                    updatePublicPresentationDraft({
                                        catalogueSummary: event.target.value,
                                    })
                                }
                                aria-invalid={Boolean(publicPresentationErrors.catalogueSummary)}
                                aria-describedby={
                                    publicPresentationErrors.catalogueSummary
                                        ? 'free-library-setup-public-catalogue-summary-error'
                                        : undefined
                                }
                            />
                            {publicPresentationErrors.catalogueSummary && (
                                <span
                                    id="free-library-setup-public-catalogue-summary-error"
                                    className="free-library-setup-field-error"
                                >
                                    {publicPresentationErrors.catalogueSummary}
                                </span>
                            )}
                        </div>
                    </fieldset>
                    <div className="free-library-setup-actions">
                        <button
                            id="free-library-setup-save-public-presentation"
                            type="submit"
                            className="button button-primary"
                            disabled={publicPresentationStatus === 'saving'}
                            aria-busy={publicPresentationStatus === 'saving'}
                        >
                            {publicPresentationSaveLabel}
                        </button>
                        <span
                            id="free-library-setup-public-presentation-revision"
                            className="free-library-setup-revision"
                            aria-live="polite"
                        >
                            {__('Public copy revision:', 'free-library')}{' '}
                            {publicPresentationState.revision}
                        </span>
                    </div>
                </form>
            )}

            {presets && (
                <section
                    className="free-library-setup-presets"
                    aria-labelledby="free-library-setup-presets-heading"
                >
                    <h3 id="free-library-setup-presets-heading">
                        {__('Explore setup presets', 'free-library')}
                    </h3>
                    <p>
                        {__(
                            'These descriptors are metadata-only planning aids. Selecting one requests an exposure preview and never applies it.',
                            'free-library',
                        )}
                    </p>
                    <div className="free-library-setup-field">
                        <label htmlFor="free-library-setup-preset">
                            {__('Preset', 'free-library')}
                        </label>
                        <select
                            id="free-library-setup-preset"
                            value={selectedPresetId}
                            onChange={(event) => {
                                clearLocalReview();
                                setSelectedPresetId(event.target.value);
                                setExposureChoices({});
                                setExposureRefreshRequired(false);
                            }}
                        >
                            {presets.preset_ids.map((presetId) => (
                                <option key={presetId} value={presetId}>
                                    {presetLabel(presetId)}
                                </option>
                            ))}
                        </select>
                    </div>
                    {selectedPreset && selectedPreset.deferred_features.length > 0 && (
                        <div className="free-library-setup-preset-detail">
                            <p className="free-library-setup-help">
                                {__('Not available yet for this preset:', 'free-library')}
                            </p>
                            <ul>
                                {selectedPreset.deferred_features.map((feature) => (
                                    <li key={feature}>{deferredFeatureLabel(feature)}</li>
                                ))}
                            </ul>
                        </div>
                    )}
                    {selectedPreset?.exposure_intent.kind === 'choice_required' && (
                        <fieldset>
                            <legend>{__('Exposure choices for preview', 'free-library')}</legend>
                            <div className="free-library-setup-field">
                                <label htmlFor="free-library-setup-catalogue-visibility">
                                    {__('Catalogue visibility', 'free-library')}
                                </label>
                                <select
                                    id="free-library-setup-catalogue-visibility"
                                    value={exposureChoices.catalogue_visibility || ''}
                                    onChange={(event) => {
                                        clearLocalReview();
                                        setExposureChoices((current) => ({
                                            ...current,
                                            catalogue_visibility: event.target.value as Visibility,
                                        }));
                                    }}
                                >
                                    <option value="">
                                        {__('Choose a visibility', 'free-library')}
                                    </option>
                                    <option value="public">{__('Public', 'free-library')}</option>
                                    <option value="members_only">
                                        {__('Members only', 'free-library')}
                                    </option>
                                </select>
                            </div>
                            <div className="free-library-setup-field">
                                <label htmlFor="free-library-setup-access-visibility">
                                    {__('Content access visibility', 'free-library')}
                                </label>
                                <select
                                    id="free-library-setup-access-visibility"
                                    value={exposureChoices.access_visibility || ''}
                                    onChange={(event) => {
                                        clearLocalReview();
                                        setExposureChoices((current) => ({
                                            ...current,
                                            access_visibility: event.target.value as Visibility,
                                        }));
                                    }}
                                >
                                    <option value="">
                                        {__('Choose a visibility', 'free-library')}
                                    </option>
                                    <option value="public">{__('Public', 'free-library')}</option>
                                    <option value="members_only">
                                        {__('Members only', 'free-library')}
                                    </option>
                                </select>
                            </div>
                        </fieldset>
                    )}
                    <div className="free-library-setup-preview" aria-live="polite">
                        {exposureRefreshRequired && (
                            <div className="free-library-setup-error" role="status">
                                <p>
                                    {__(
                                        'The setup state changed. Refresh the exposure preview before creating another adoption preview.',
                                        'free-library',
                                    )}
                                </p>
                                <button
                                    type="button"
                                    className="button"
                                    onClick={() => setExposureRefreshRequired(false)}
                                >
                                    {__('Refresh exposure preview', 'free-library')}
                                </button>
                            </div>
                        )}
                        {previewStatus === 'loading' && (
                            <p>{__('Loading the exposure preview…', 'free-library')}</p>
                        )}
                        {previewStatus === 'error' && (
                            <p className="free-library-setup-field-error">
                                {previewErrorMessage ||
                                    __('The exposure preview is unavailable.', 'free-library')}
                            </p>
                        )}
                        {previewStatus === 'ready' && preview && (
                            <>
                                <h4>{__('Preview only', 'free-library')}</h4>
                                <p>
                                    {__(
                                        'No settings, permissions, or capabilities have been changed.',
                                        'free-library',
                                    )}
                                </p>
                                <dl className="free-library-setup-preview-target">
                                    <div>
                                        <dt>{__('Catalogue', 'free-library')}</dt>
                                        <dd>
                                            {visibilityLabel(
                                                preview.exposure_target?.catalogue_visibility,
                                            )}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt>{__('Content access', 'free-library')}</dt>
                                        <dd>
                                            {visibilityLabel(
                                                preview.exposure_target?.access_visibility,
                                            )}
                                        </dd>
                                    </div>
                                </dl>
                                <ul className="free-library-setup-preview-cards">
                                    {preview.cards.map((card) => (
                                        <li key={card.dimension}>
                                            <strong>{previewDimensionLabel(card.dimension)}</strong>
                                            <span>{previewReasonLabel(card.deferred_reason)}</span>
                                        </li>
                                    ))}
                                </ul>
                            </>
                        )}
                    </div>
                    <div className="free-library-setup-adoption-actions">
                        <p className="free-library-setup-help">
                            {__(
                                'Creating this adoption preview changes nothing. Only the separately confirmed visibility controls below can change the two legacy visibility settings; roles, pages, storage, and the remaining setup stages stay untouched.',
                                'free-library',
                            )}
                        </p>
                        <button
                            id="free-library-setup-adoption-preview"
                            type="button"
                            className="button button-primary"
                            onClick={() => void previewAdoption()}
                            disabled={
                                !selectedPreset ||
                                previewStatus !== 'ready' ||
                                !preview?.preview_ready ||
                                !completeExposureChoices(selectedPreset, exposureChoices) ||
                                adoptionRequestStatus === 'loading' ||
                                exposureRefreshRequired
                            }
                            aria-busy={adoptionRequestStatus === 'loading'}
                        >
                            {adoptionRequestStatus === 'loading'
                                ? __('Creating preview…', 'free-library')
                                : __('Create adoption preview', 'free-library')}
                        </button>
                    </div>
                </section>
            )}

            <AdoptionPanel workflow={adoptionWorkflow} presets={presets} />
        </section>
    );
};
