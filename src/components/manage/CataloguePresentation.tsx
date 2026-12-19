import { captureManagementOwner, validateManagementBootstrap } from '../../utils/managementSession';
import { useEffect, useId, useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useSettings } from '../../contexts/SettingsContext';
import {
    createSetupApiClient,
    publicPresentationDraftFromState,
    type PublicPresentationState,
} from '../../setup/types';

import { usePublicPresentation } from '../../setup/usePublicPresentation';
import { useManagementOwner } from '../../hooks/useManagementOwner';

export default function CataloguePresentation({
    onDirtyChange,
    onSaved,
}: {
    onDirtyChange: (dirty: boolean) => void;
    onSaved?: (presentation: PublicPresentationState['presentation']) => void;
}) {
    const settings = useSettings();
    const {
        rest_url: restUrl,
        rest_nonce: restNonce,
        user_id: userId,
        is_logged_in: isLoggedIn,
        can_manage_settings: canManageSettings,
    } = settings;
    const id = useId();
    const client = useMemo(() => {
        const bootstrap = validateManagementBootstrap({
            rest_url: restUrl,
            rest_nonce: restNonce,
        });
        return bootstrap
            ? createSetupApiClient(
                  bootstrap,
                  undefined,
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
        state: snapshot,
        draft,
        status,
        errors,
        errorText: error,
        load,
        update,
        save: savePresentation,
    } = usePublicPresentation(client, isCurrent);
    const busy = status === 'saving';
    const saved = status === 'saved';
    const dirty = Boolean(
        snapshot &&
        JSON.stringify(draft) !== JSON.stringify(publicPresentationDraftFromState(snapshot)),
    );
    useEffect(() => {
        if (isCurrent()) onDirtyChange(dirty);
    }, [dirty, onDirtyChange, isCurrent]);
    const save = async (event: React.FormEvent) => {
        event.preventDefault();
        const state = await savePresentation();
        if (!state || !isCurrent()) return;
        if (window.freeLibrarySettings) {
            window.freeLibrarySettings.presentationSource = state.presentation;
            window.freeLibrarySettings.presentation = state.presentation;
        }
        if (isCurrent()) onSaved?.(state.presentation);
    };
    if (!client)
        return (
            <p role="alert">
                {__(
                    'Library settings could not initialize. Reload this page to try again.',
                    'free-library',
                )}
            </p>
        );
    if (!ownerValid)
        return (
            <p role="alert">
                {__('The session changed. Reload before managing setup.', 'free-library')}
            </p>
        );
    return (
        <form onSubmit={save} className="space-y-4 rounded-xl border fl-border-border p-5">
            <h3 className="text-lg font-semibold">
                {__('Catalogue heading and description', 'free-library')}
            </h3>
            <p className="text-sm fl-text-muted">
                {__(
                    'Set the public heading and introductory text for your library.',
                    'free-library',
                )}
            </p>
            {error && (
                <p role="alert" className="fl-text-danger">
                    {error}
                </p>
            )}
            {!snapshot ? (
                <p role="status">
                    {error ? (
                        <button type="button" onClick={() => void load()}>
                            {__('Retry', 'free-library')}
                        </button>
                    ) : (
                        __('Loading…', 'free-library')
                    )}
                </p>
            ) : (
                <fieldset disabled={busy} className="space-y-4 border-0 p-0">
                    <label htmlFor={`${id}-name`} className="block text-sm font-medium">
                        {__('Catalogue heading', 'free-library')}
                        <input
                            required
                            className="mt-2 block w-full rounded-lg border fl-border-border px-3 py-2"
                            id={`${id}-name`}
                            value={draft.catalogueName}
                            aria-invalid={Boolean(errors.catalogueName)}
                            aria-describedby={`${id}-name-hint${errors.catalogueName ? ` ${id}-name-error` : ''}`}
                            onChange={(event) => {
                                update({ catalogueName: event.target.value });
                            }}
                        />
                    </label>
                    <p id={`${id}-name-hint`} className="text-xs fl-text-muted">
                        {__('Plain text, one line, maximum 190 bytes.', 'free-library')}
                    </p>
                    {errors.catalogueName && (
                        <p id={`${id}-name-error`} className="text-sm fl-text-danger">
                            {errors.catalogueName}
                        </p>
                    )}
                    <label htmlFor={`${id}-summary`} className="block text-sm font-medium">
                        {__('Catalogue description', 'free-library')}
                        <input
                            required
                            className="mt-2 block w-full rounded-lg border fl-border-border px-3 py-2"
                            id={`${id}-summary`}
                            value={draft.catalogueSummary}
                            aria-invalid={Boolean(errors.catalogueSummary)}
                            aria-describedby={`${id}-summary-hint${errors.catalogueSummary ? ` ${id}-summary-error` : ''}`}
                            onChange={(event) => {
                                update({ catalogueSummary: event.target.value });
                            }}
                        />
                    </label>
                    <p id={`${id}-summary-hint`} className="text-xs fl-text-muted">
                        {__('Plain text, one line, maximum 500 bytes.', 'free-library')}
                    </p>
                    {errors.catalogueSummary && (
                        <p id={`${id}-summary-error`} className="text-sm fl-text-danger">
                            {errors.catalogueSummary}
                        </p>
                    )}
                    <button
                        type="submit"
                        disabled={!dirty || busy}
                        className="rounded-lg fl-bg-action px-4 py-2 font-semibold fl-text-on-action disabled:opacity-50"
                    >
                        {busy
                            ? __('Saving…', 'free-library')
                            : __('Save catalogue presentation', 'free-library')}
                    </button>
                    {saved && (
                        <p role="status">{__('Catalogue presentation saved.', 'free-library')}</p>
                    )}
                </fieldset>
            )}
        </form>
    );
}
