import { useState, useEffect, useLayoutEffect, useMemo, useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { Copy, Facebook, Mail, Send, Share2 } from 'lucide-react';
import Modal from '../Modal';
import { dangerButtonClass, primaryButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import UserAutocomplete from '../form/UserAutocomplete';
import { useSettings } from '../../contexts/SettingsContext';
import { ConfirmOptions, useNotifications } from '../../contexts/NotificationsContext';
import { isWorkspaceRecord } from '../my-library/workspaceRecords';
import {
    SharingDetails,
    readSharingDetails,
    isSharingFollowupFailure,
} from '../../services/sharingDetails';
import { withShareTokenFragment } from '../../hooks/useShareToken';
import { itemPath, slugSegment } from '../../utils/itemPath';
import { productName } from '../../utils/productName';
import {
    ReaderShareTarget,
    readerSharePagePath,
    readerShareMessage,
} from '../reader/readerShareLinks';

interface ShareModalProps {
    isOpen: boolean;
    onClose: () => void;
    entityId: number;
    entityType: 'item' | 'collection';
    entityTitle: string;
    entitySlug: string;
    visibility?: string;
    canManageAccess?: boolean;
    canChangeVisibility?: boolean;
    onVisibilityChange?: (visibility: string) => void;
    existingToken?: string;
    readerTarget?: ReaderShareTarget | null;
    /** The control to focus when the dialog closes, when it is not the active element. */
    returnFocus?: React.RefObject<HTMLElement | null>;
}

const readShareContentRevision = (
    value: unknown,
    entityType: 'item' | 'collection',
): number | null => {
    if (entityType !== 'item' || !isWorkspaceRecord(value)) return null;
    const revision = value.content_revision;
    return typeof revision === 'number' && Number.isSafeInteger(revision) && revision > 0
        ? revision
        : null;
};

const readCanIssueSecretLink = (
    value: unknown,
    entityType: 'item' | 'collection',
): boolean | undefined =>
    entityType === 'item' &&
    isWorkspaceRecord(value) &&
    typeof value.can_issue_secret_link === 'boolean'
        ? value.can_issue_secret_link
        : undefined;

const ShareModal = ({
    isOpen,
    onClose,
    entityId,
    entityType,
    entityTitle,
    entitySlug,
    visibility,
    canManageAccess = false,
    canChangeVisibility = false,
    onVisibilityChange,
    existingToken = '',
    readerTarget,
    returnFocus,
}: ShareModalProps) => {
    const settings = useSettings();
    const { confirm } = useNotifications();
    // Credentials remain in memory; this identity is never returned or logged.
    const scope = useMemo(
        () => ({
            isOpen,
            entityId,
            entityType,
            canManageAccess,
            canChangeVisibility,
            visibility,
            nonce: settings.rest_nonce,
            restUrl: settings.rest_url,
            authenticated:
                settings.is_logged_in === true &&
                Number.isSafeInteger(settings.user_id) &&
                settings.user_id > 0,
        }),
        [
            isOpen,
            entityId,
            entityType,
            canManageAccess,
            canChangeVisibility,
            visibility,
            settings.is_logged_in,
            settings.user_id,
            settings.rest_nonce,
            settings.rest_url,
        ],
    );
    const committed = useRef<typeof scope | null>(null);
    const pending = useRef<{ readDeferred: boolean } | null>(null);
    const feedbackVersion = useRef(0);
    const [access, setAccess] = useState<{
        scope: typeof scope;
        info: SharingDetails | null;
        error: string;
        revision: number | null;
        canIssueSecretLink?: boolean | undefined;
    }>({ scope, info: null, error: '', revision: null });
    const sharingInfo = access.scope === scope ? access.info : null;
    const error = access.scope === scope ? access.error : '';
    const contentRevision = access.scope === scope ? access.revision : null;
    const canIssueSecretLink =
        entityType !== 'item' ||
        (access.scope === scope ? access.canIssueSecretLink !== false : true);
    const setError = (message: string) => {
        if (committed.current === scope)
            setAccess({ scope, info: null, error: message, revision: null });
    };
    useLayoutEffect(() => {
        committed.current = scope;
        return () => {
            committed.current = null;
        };
    }, [scope]);
    const [isLoading, setIsLoading] = useState(false);
    const [isSaving, setIsSaving] = useState(false);
    const [copyStatus, setCopyStatus] = useState('');
    const [invitationStatus, setInvitationStatus] = useState('');
    const [startHere, setStartHere] = useState(true);
    const [pageInput, setPageInput] = useState('');
    const [includeExcerpt, setIncludeExcerpt] = useState(false);
    const [includeNote, setIncludeNote] = useState(false);
    const [includeCitation, setIncludeCitation] = useState(false);
    const [manageOpen, setManageOpen] = useState(false);
    const [reload, setReload] = useState(0);
    const currentVisibility = sharingInfo?.visibility || visibility;

    useEffect(() => {
        feedbackVersion.current++;
        setCopyStatus('');
        setInvitationStatus('');
        setStartHere(true);
        setPageInput(readerTarget?.page ? String(readerTarget.page) : '');
        setIncludeExcerpt(Boolean(readerTarget?.excerpt));
        setIncludeNote(false);
        setIncludeCitation(false);
        setManageOpen(false);
    }, [scope, readerTarget]);

    useEffect(() => {
        setAccess({ scope, info: null, error: '', revision: null });
        if (
            !scope.isOpen ||
            !scope.canManageAccess ||
            (scope.visibility === 'public' && !manageOpen)
        ) {
            setIsLoading(false);
            return;
        }
        if (pending.current) {
            pending.current.readDeferred = true;
            setIsLoading(false);
            return;
        }
        if (!scope.authenticated || !Number.isSafeInteger(scope.entityId) || scope.entityId <= 0) {
            setAccess({
                scope,
                info: null,
                error: __('Sharing details are unavailable.', 'free-library'),
                revision: null,
            });
            setIsLoading(false);
            return;
        }
        const controller = new AbortController();
        setIsLoading(true);
        const current = () => committed.current === scope && !controller.signal.aborted;
        void apiFetch<unknown>({
            path: `${scope.entityType}s/${scope.entityId}/share`,
            signal: controller.signal,
        })
            .then((data) => {
                const info = readSharingDetails(data, scope.entityType, scope.entityId);
                if (current())
                    setAccess({
                        scope,
                        info,
                        error: '',
                        revision: readShareContentRevision(data, scope.entityType),
                        canIssueSecretLink: readCanIssueSecretLink(data, scope.entityType),
                    });
            })
            .catch(() => {
                if (current())
                    setAccess({
                        scope,
                        info: null,
                        error: __(
                            'Could not load sharing settings. Please try again.',
                            'free-library',
                        ),
                        revision: null,
                    });
            })
            .finally(() => {
                if (current()) setIsLoading(false);
            });
        return () => controller.abort();
    }, [scope, manageOpen, reload]);

    const configuredBase = String(settings.library_page_url || '').trim();
    const base = configuredBase ? configuredBase.replace(/\/?$/, '/') : '';
    const entityPath =
        entityType === 'item'
            ? itemPath(entitySlug).slice(1)
            : entitySlug && `${entityType}/${slugSegment(entitySlug)}`;
    const itemLink = base && entityPath ? `${base}${entityPath}` : '';
    const hasPagePicker = readerTarget?.format === 'pdf' && Boolean(readerTarget.page);
    const pagePath =
        hasPagePicker && readerTarget
            ? readerSharePagePath(readerTarget, pageInput)
            : readerTarget?.path;
    const pageError = startHere && hasPagePicker && !pagePath;
    const targetLink =
        base && startHere && readerTarget
            ? pagePath
                ? `${base}${pagePath.replace(/^\//, '')}`
                : ''
            : itemLink;
    /* translators: %s: PDF page number. */
    const pdfPageLabel = sprintf(__('Page %s', 'free-library'), pageInput);
    const pageCountTotal = String(readerTarget?.pageCount || '');
    /* translators: %s: total number of pages in the PDF. */
    const pageCountLabel = sprintf(__('of %s', 'free-library'), pageCountTotal);
    const locationLabel =
        startHere && readerTarget
            ? hasPagePicker && !pageError
                ? pdfPageLabel
                : readerTarget.label
            : '';
    // Managers share this entity's own token, never an inherited collection
    // token from the incoming URL. A missing or revoked token stays absent.
    const availableToken = canManageAccess ? sharingInfo?.sharing_token || '' : existingToken;
    const token = currentVisibility === 'public' ? '' : availableToken;
    // A failed access-settings load must not masquerade as a newly granted private link.
    const link =
        targetLink && !(canManageAccess && currentVisibility !== 'public' && !token)
            ? withShareTokenFragment(targetLink, token)
            : '';
    const canCreateItemLink =
        entityType === 'item' &&
        canIssueSecretLink &&
        canManageAccess &&
        currentVisibility === 'private' &&
        sharingInfo !== null &&
        !sharingInfo.sharing_token &&
        !isLoading &&
        Boolean(targetLink);

    const messageParts = {
        excerpt: includeExcerpt ? readerTarget?.excerpt : '',
        note: includeNote ? readerTarget?.note : '',
        citation: includeCitation ? readerTarget?.citation : '',
    };
    const message = readerTarget
        ? readerShareMessage(entityTitle, locationLabel, link, messageParts)
        : link;
    const socialText = readerTarget
        ? readerShareMessage(entityTitle, locationLabel, '', messageParts)
        : entityTitle;
    const clearCopyStatus = () => {
        feedbackVersion.current++;
        setCopyStatus('');
    };

    type SharingPayload =
        | { user_ids: number[] }
        | { rotate_token: true }
        | { revoke_token: true }
        | { create_token: true }
        | { visibility: 'public' | 'private' };
    const mutate = async (
        method: 'POST' | 'DELETE' | 'PUT' | 'PATCH',
        data?: SharingPayload,
        userId?: number,
        confirmation?: ConfirmOptions,
    ): Promise<SharingDetails | undefined> => {
        if (
            committed.current !== scope ||
            !scope.isOpen ||
            !scope.authenticated ||
            !scope.canManageAccess ||
            ((method === 'PUT' || method === 'PATCH') && !scope.canChangeVisibility) ||
            (method === 'PUT' && entityType !== 'collection') ||
            (method === 'PATCH' && entityType !== 'item') ||
            (entityType === 'item' &&
                !canIssueSecretLink &&
                Boolean(data && ('create_token' in data || 'rotate_token' in data))) ||
            !sharingInfo ||
            error ||
            pending.current
        )
            return undefined;
        const expectedRevision = contentRevision;
        // Reserve synchronously, including time spent waiting for confirmation.
        const operation = { readDeferred: false };
        pending.current = operation;
        setIsSaving(true);
        setInvitationStatus('');
        clearCopyStatus();
        try {
            if (confirmation && !(await confirm(confirmation))) return undefined;
            if (committed.current !== scope || pending.current !== operation) return undefined;
            if (method === 'DELETE' && (!Number.isSafeInteger(userId) || (userId ?? 0) <= 0))
                return undefined;
            let requestData: unknown = data;
            if (method === 'PATCH') {
                if (!data || !('visibility' in data) || expectedRevision === null)
                    throw new Error('A current item revision is required.');
                requestData = {
                    visibility: data.visibility,
                    expected_revision: expectedRevision,
                };
            }
            setAccess({ scope, info: null, error: '', revision: null });
            const result = await apiFetch<unknown>({
                path:
                    method === 'PUT'
                        ? `${entityType}s/${entityId}`
                        : method === 'PATCH'
                          ? `items/${entityId}`
                          : `${entityType}s/${entityId}/share${userId ? `?user_id=${userId}` : ''}`,
                method,
                data: requestData,
            });
            if (committed.current !== scope || pending.current !== operation) return undefined;
            if (method === 'PUT' || method === 'PATCH') {
                if (
                    !data ||
                    !('visibility' in data) ||
                    !isWorkspaceRecord(result) ||
                    result.code !== undefined ||
                    (result.id !== entityId && result.id !== String(entityId))
                )
                    throw new Error('Invalid visibility acknowledgement.');
                if (method === 'PUT') {
                    if (result.visibility !== data.visibility)
                        throw new Error('Invalid visibility acknowledgement.');
                } else if (
                    result.command !== 'item_patch' ||
                    !isWorkspaceRecord(result.changes) ||
                    result.changes.visibility !== data.visibility ||
                    typeof result.content_revision !== 'number' ||
                    !Number.isSafeInteger(result.content_revision) ||
                    result.content_revision <= 0
                )
                    throw new Error('Invalid visibility acknowledgement.');
                onVisibilityChange?.(data.visibility);
                setReload((value) => value + 1);
                return undefined;
            }
            const info = readSharingDetails(result, entityType, entityId);
            setAccess({
                scope,
                info,
                error: '',
                revision: readShareContentRevision(result, entityType),
                canIssueSecretLink: readCanIssueSecretLink(result, entityType),
            });
            return info;
        } catch (failure) {
            if (committed.current !== scope || pending.current !== operation) return undefined;
            setError(
                entityType === 'collection' &&
                    isSharingFollowupFailure(failure, entityId, method === 'PUT')
                    ? __(
                          'Access changes were saved, but sharing details could not be refreshed. Refresh before making another change.',
                          'free-library',
                      )
                    : __(
                          'Could not confirm the access change. Refresh sharing details before trying again.',
                          'free-library',
                      ),
            );
            return undefined;
        } finally {
            if (pending.current === operation) {
                pending.current = null;
                if (committed.current !== null) setIsSaving(false);
                // Read only after an in-flight mutation or confirmation settles.
                if (operation.readDeferred && committed.current?.isOpen)
                    setReload((value) => value + 1);
            }
        }
    };

    const copyValue = async (value: string, copied: string = __('Copied!', 'free-library')) => {
        if (committed.current !== scope || !scope.isOpen) return;
        const version = ++feedbackVersion.current;
        try {
            await navigator.clipboard.writeText(value);
            if (committed.current === scope && feedbackVersion.current === version)
                setCopyStatus(copied);
        } catch {
            if (committed.current === scope && feedbackVersion.current === version)
                setCopyStatus(__('Select the link above and copy it manually.', 'free-library'));
        }
    };
    const copy = () => copyValue(link);
    const createAndCopyItemLink = async () => {
        if (!canCreateItemLink || isSaving) return;
        clearCopyStatus();
        const result = await mutate('POST', { create_token: true });
        if (!result) return;
        if (!result.sharing_token) {
            setError(__('Could not create the link. Please try again.', 'free-library'));
            return;
        }
        await copyValue(withShareTokenFragment(targetLink, result.sharing_token));
    };
    const rotateSecretLink = async () => {
        if (!canManageAccess || isSaving || !canIssueSecretLink) return;
        const hasToken = Boolean(sharingInfo?.sharing_token);
        if (entityType === 'item' && !hasToken) return;
        await mutate('POST', { rotate_token: true }, undefined, {
            title: hasToken
                ? __('Rotate secret link?', 'free-library')
                : __('Create secret link?', 'free-library'),
            message: hasToken
                ? __(
                      'The current secret link will stop working and a new one will be created. Continue?',
                      'free-library',
                  )
                : __(
                      'Create a secret link for this private collection? Anyone with the link can open it.',
                      'free-library',
                  ),
            confirmLabel: hasToken
                ? __('Rotate link', 'free-library')
                : __('Create link', 'free-library'),
            cancelLabel: __('Cancel', 'free-library'),
            destructive: hasToken,
        });
    };
    const revokeSecretLink = async () => {
        if (!canManageAccess || isSaving) return;
        await mutate('POST', { revoke_token: true }, undefined, {
            title: __('Revoke secret link?', 'free-library'),
            message: __(
                'The secret link will stop working. People you invited below keep their access.',
                'free-library',
            ),
            confirmLabel: __('Revoke link', 'free-library'),
            cancelLabel: __('Cancel', 'free-library'),
            destructive: true,
        });
    };
    const copyMessage = () => copyValue(message, __('Message and link copied!', 'free-library'));
    const nativeShare = async () => {
        if (committed.current !== scope || !scope.isOpen) return;
        try {
            await navigator.share({
                title: entityTitle,
                ...(readerTarget ? { text: socialText } : {}),
                url: link,
            });
        } catch (failure) {
            if (
                committed.current === scope &&
                (!(failure instanceof Error) || failure.name !== 'AbortError')
            )
                setCopyStatus(
                    __('Sharing was unavailable. You can copy the link instead.', 'free-library'),
                );
        }
    };
    const socialLinks = [
        {
            label: 'Facebook',
            href: `https://www.facebook.com/sharer/sharer.php?${new URLSearchParams({ u: link })}`,
            icon: (
                <Facebook
                    size={18}
                    fill="currentColor"
                    strokeWidth={0}
                    className="shrink-0 fl-text-link"
                    aria-hidden="true"
                    focusable="false"
                />
            ),
        },
        {
            label: 'X',
            href: `https://twitter.com/intent/tweet?${new URLSearchParams({ text: socialText, url: link })}`,
            icon: (
                <svg
                    width="18"
                    height="18"
                    viewBox="0 0 24 24"
                    fill="none"
                    className="shrink-0"
                    aria-hidden="true"
                    focusable="false"
                >
                    <path d="M4 3h4l12 18h-4L4 3Z" fill="currentColor" />
                    <path d="m4 21 7-8M13 11l7-8" stroke="currentColor" strokeWidth="2" />
                </svg>
            ),
        },
        {
            label: 'Telegram',
            href: `https://t.me/share/url?${new URLSearchParams({ url: link, text: socialText })}`,
            icon: (
                <Send
                    size={18}
                    className="shrink-0 text-sky-600"
                    aria-hidden="true"
                    focusable="false"
                />
            ),
        },
        {
            label: __('Email', 'free-library'),
            href: `mailto:?subject=${encodeURIComponent(entityTitle)}&body=${encodeURIComponent(message)}`,
            icon: <Mail size={18} className="shrink-0" aria-hidden="true" focusable="false" />,
        },
    ];
    const socialButtonClassName =
        'inline-flex items-center justify-center gap-2 rounded-lg border fl-border-border fl-bg-surface h-11 w-11 sm:h-auto sm:w-auto sm:px-3 sm:py-2 text-sm font-medium fl-text-text transition-colors hover:fl-border-control-border hover:fl-bg-sunken focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:fl-ring-focus';

    return (
        <Modal
            title={`${__('Share', 'free-library')}: ${entityTitle}`}
            isOpen={isOpen}
            onClose={onClose}
            returnFocus={returnFocus ?? null}
        >
            <div className="space-y-4">
                <section aria-label={__('Share link', 'free-library')}>
                    {readerTarget && (
                        <label
                            htmlFor="share-start-here"
                            className="mb-3 flex items-start gap-2 text-sm fl-text-text"
                        >
                            <input
                                id="share-start-here"
                                type="checkbox"
                                checked={startHere}
                                onChange={(event) => {
                                    setStartHere(event.target.checked);
                                    setCopyStatus('');
                                }}
                                className="mt-1"
                            />
                            <span>
                                {__('Start at', 'free-library')}{' '}
                                <strong>{readerTarget.label}</strong>
                            </span>
                        </label>
                    )}
                    {hasPagePicker && startHere && (
                        <div className="mb-3">
                            <label
                                htmlFor="share-pdf-page"
                                className="flex flex-wrap items-center gap-2 text-sm fl-text-text"
                            >
                                <span>{__('PDF page', 'free-library')}</span>
                                <input
                                    id="share-pdf-page"
                                    type="number"
                                    inputMode="numeric"
                                    min={1}
                                    max={readerTarget?.pageCount || 9999999}
                                    value={pageInput}
                                    onChange={(event) => {
                                        setPageInput(event.target.value);
                                        clearCopyStatus();
                                    }}
                                    aria-invalid={Boolean(pageError)}
                                    aria-describedby="share-pdf-page-help"
                                    className="h-10 w-24 rounded border fl-border-control-border fl-bg-surface px-3 text-sm"
                                />
                                {readerTarget?.pageCount && <span>{pageCountLabel}</span>}
                            </label>
                            <p
                                id="share-pdf-page-help"
                                className={`mt-1 text-xs ${pageError ? 'fl-text-danger' : 'fl-text-muted'}`}
                                role={pageError ? 'alert' : undefined}
                            >
                                {pageError
                                    ? __('Enter a valid page within this PDF.', 'free-library')
                                    : __(
                                          'Uses the PDF page number, which may differ from the printed page label.',
                                          'free-library',
                                      )}
                            </p>
                        </div>
                    )}
                    <div className="flex items-center gap-2">
                        <input
                            aria-label={__('Share link', 'free-library')}
                            value={link}
                            readOnly
                            onFocus={(event) => event.target.select()}
                            placeholder={
                                isLoading
                                    ? __('Preparing link…', 'free-library')
                                    : __('Link unavailable', 'free-library')
                            }
                            className="h-11 min-w-0 flex-1 rounded border fl-border-control-border fl-bg-surface px-3 text-sm"
                        />
                        <button
                            type="button"
                            className={`${primaryButtonClass} flex-shrink-0`}
                            disabled={isSaving || (!link && !canCreateItemLink)}
                            onClick={canCreateItemLink ? createAndCopyItemLink : copy}
                        >
                            {canCreateItemLink
                                ? isSaving
                                    ? __('Creating link…', 'free-library')
                                    : __('Create and copy link', 'free-library')
                                : __('Copy link', 'free-library')}
                        </button>
                    </div>
                    <p className="mt-2 text-xs leading-relaxed fl-text-muted">
                        {canCreateItemLink
                            ? __(
                                  'Create a link to let anyone who has it open this private item. Its collections keep their own access settings.',
                                  'free-library',
                              )
                            : token
                              ? __(
                                    'Anyone with this link can access the whole resource. Only send it to people you want to give access to.',
                                    'free-library',
                                )
                              : __(
                                    'Access follows this resource’s settings; this link does not change them.',
                                    'free-library',
                                )}
                        {readerTarget &&
                            ` ${__('The starting point does not limit access to the rest of the item.', 'free-library')}`}
                    </p>
                    {!base && (
                        <div className="mt-2 text-sm fl-text-warning">
                            <p>
                                {__(
                                    'A catalogue page must be configured before links can be shared.',
                                    'free-library',
                                )}
                            </p>
                            {settings?.can_manage_settings && settings?.settings_url && (
                                <a href={settings.settings_url} className="underline">
                                    {sprintf(
                                        /* translators: %s: Library name. */
                                        __('Open %s Settings', 'free-library'),
                                        productName(),
                                    )}
                                </a>
                            )}
                        </div>
                    )}
                    {readerTarget && (
                        <section
                            aria-label={__('Share message', 'free-library')}
                            className="mt-4 rounded-lg border fl-border-border fl-bg-sunken p-3"
                        >
                            <h5 className="mb-2 text-sm font-semibold fl-text-text">
                                {__('What to include', 'free-library')}
                            </h5>
                            <div className="space-y-2 text-sm fl-text-text">
                                {readerTarget.excerpt && (
                                    <label
                                        htmlFor="share-include-excerpt"
                                        className="flex items-start gap-2"
                                    >
                                        <input
                                            id="share-include-excerpt"
                                            type="checkbox"
                                            checked={includeExcerpt}
                                            onChange={(event) => {
                                                setIncludeExcerpt(event.target.checked);
                                                clearCopyStatus();
                                            }}
                                            className="mt-1"
                                        />
                                        <span>
                                            {__('Include selected passage', 'free-library')}
                                        </span>
                                    </label>
                                )}
                                {readerTarget.note && (
                                    <label
                                        htmlFor="share-include-note"
                                        className="flex items-start gap-2"
                                    >
                                        <input
                                            id="share-include-note"
                                            type="checkbox"
                                            checked={includeNote}
                                            onChange={(event) => {
                                                setIncludeNote(event.target.checked);
                                                clearCopyStatus();
                                            }}
                                            className="mt-1"
                                        />
                                        <span>
                                            {__(
                                                'Include my private note in the message',
                                                'free-library',
                                            )}
                                        </span>
                                    </label>
                                )}
                                {readerTarget.citation && (
                                    <label
                                        htmlFor="share-include-citation"
                                        className="flex items-start gap-2"
                                    >
                                        <input
                                            id="share-include-citation"
                                            type="checkbox"
                                            checked={includeCitation}
                                            onChange={(event) => {
                                                setIncludeCitation(event.target.checked);
                                                clearCopyStatus();
                                            }}
                                            className="mt-1"
                                        />
                                        <span>{__('Include saved citation', 'free-library')}</span>
                                    </label>
                                )}
                            </div>
                            <label
                                htmlFor="reader-share-preview"
                                className="mb-1 mt-3 block text-xs font-semibold fl-text-muted"
                            >
                                {__('Message preview', 'free-library')}
                            </label>
                            <textarea
                                id="reader-share-preview"
                                readOnly
                                value={message}
                                rows={5}
                                onFocus={(event) => event.target.select()}
                                className="block w-full resize-y rounded border fl-border-control-border fl-bg-surface p-2 text-sm leading-relaxed"
                            />
                            <button
                                type="button"
                                disabled={!link}
                                onClick={copyMessage}
                                className={`${primaryButtonClass} mt-2`}
                            >
                                {__('Copy message and link', 'free-library')}
                            </button>
                            <p className="mt-2 text-xs leading-relaxed fl-text-muted">
                                {__(
                                    'Your saved annotations stay private. The link opens the document location, not your personal bookmark or note. Copy link never includes passage text or notes.',
                                    'free-library',
                                )}
                            </p>
                            {includeNote && (
                                <p className="mt-1 text-xs font-medium fl-text-warning">
                                    {__(
                                        'Your note is included in the message preview and will be shared with the message.',
                                        'free-library',
                                    )}
                                </p>
                            )}
                        </section>
                    )}
                    <p role="status" className="mt-1 text-xs fl-text-muted">
                        {copyStatus}
                    </p>
                    {link && (
                        <details className="mt-3">
                            <summary className="cursor-pointer text-sm font-medium fl-text-link">
                                {__('Send via…', 'free-library')}
                            </summary>
                            <div className="mt-2 flex flex-wrap gap-2">
                                {socialLinks.map((social) => (
                                    <a
                                        key={social.label}
                                        href={social.href}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        aria-label={social.label}
                                        title={social.label}
                                        className={socialButtonClassName}
                                    >
                                        {social.icon}
                                        <span className="hidden sm:inline">{social.label}</span>
                                    </a>
                                ))}
                                {typeof navigator !== 'undefined' &&
                                    typeof navigator.share === 'function' && (
                                        <button
                                            type="button"
                                            onClick={nativeShare}
                                            aria-label={__('More apps…', 'free-library')}
                                            title={__('More apps…', 'free-library')}
                                            className={socialButtonClassName}
                                        >
                                            <Share2
                                                size={18}
                                                className="shrink-0"
                                                aria-hidden="true"
                                                focusable="false"
                                            />
                                            <span className="hidden sm:inline">
                                                {__('More apps…', 'free-library')}
                                            </span>
                                        </button>
                                    )}
                            </div>
                            {readerTarget && (
                                <p className="mt-2 text-xs fl-text-muted">
                                    {__(
                                        'Facebook shares the link only. The other options include your message preview.',
                                        'free-library',
                                    )}
                                </p>
                            )}
                        </details>
                    )}
                </section>
                {error && (
                    <div
                        role="alert"
                        className="rounded fl-bg-danger-surface p-3 text-sm fl-text-danger"
                    >
                        {error}{' '}
                        <button
                            type="button"
                            disabled={isSaving}
                            onClick={() => setReload((value) => value + 1)}
                            className="underline"
                        >
                            {__('Refresh details', 'free-library')}
                        </button>
                    </div>
                )}
                {canManageAccess && (
                    <details
                        open={manageOpen}
                        onToggle={(event) => setManageOpen(event.currentTarget.open)}
                        className="border-t fl-border-border pt-3"
                    >
                        <summary className="cursor-pointer text-sm font-medium fl-text-text">
                            {__('Manage access', 'free-library')}
                        </summary>
                        {isLoading ? (
                            <p className="py-3 text-sm fl-text-muted">
                                {__('Loading sharing settings…', 'free-library')}
                            </p>
                        ) : (
                            sharingInfo && (
                                <div className="mt-3 space-y-4">
                                    {canChangeVisibility &&
                                        ['public', 'private'].includes(currentVisibility ?? '') && (
                                            <div className="flex items-center justify-between gap-3 rounded fl-bg-sunken p-3 text-sm">
                                                <span>
                                                    {currentVisibility === 'private'
                                                        ? __('Private resource', 'free-library')
                                                        : __('Public resource', 'free-library')}
                                                </span>
                                                <button
                                                    type="button"
                                                    disabled={isSaving}
                                                    onClick={() =>
                                                        mutate(
                                                            entityType === 'item' ? 'PATCH' : 'PUT',
                                                            {
                                                                visibility:
                                                                    currentVisibility === 'private'
                                                                        ? 'public'
                                                                        : 'private',
                                                            },
                                                        )
                                                    }
                                                    className={secondaryButtonClass}
                                                >
                                                    {currentVisibility === 'private'
                                                        ? __('Make public', 'free-library')
                                                        : __('Make private', 'free-library')}
                                                </button>
                                            </div>
                                        )}
                                    {currentVisibility === 'private' &&
                                        (entityType === 'collection' ||
                                            Boolean(sharingInfo?.sharing_token) ||
                                            !canIssueSecretLink) && (
                                            <section aria-label={__('Secret link', 'free-library')}>
                                                <h2 className="mb-2 text-sm font-semibold">
                                                    {__('Secret link', 'free-library')}
                                                </h2>
                                                {entityType === 'item' &&
                                                !canIssueSecretLink &&
                                                !sharingInfo?.sharing_token ? (
                                                    <p className="text-xs leading-relaxed fl-text-muted">
                                                        {__(
                                                            'Only editors can create a secret link for an item in a group collection.',
                                                            'free-library',
                                                        )}
                                                    </p>
                                                ) : (
                                                    <>
                                                        <p className="mb-3 text-xs leading-relaxed fl-text-muted">
                                                            {entityType === 'collection'
                                                                ? __(
                                                                      'The secret link opens this collection and the direct items in it that are owned by the collection owner. It does not open private subcollections, group or course items, or items owned by other people. Each subcollection needs its own link. Revoking the link disables the link only; people invited below keep their access.',
                                                                      'free-library',
                                                                  )
                                                                : __(
                                                                      'This link opens this item independently of its collections. Revoking it does not revoke collection links or access granted to invited people.',
                                                                      'free-library',
                                                                  )}
                                                        </p>
                                                        {sharingInfo?.sharing_token ? (
                                                            <>
                                                                <div className="flex items-center gap-2">
                                                                    <input
                                                                        aria-label={__(
                                                                            'Secret link',
                                                                            'free-library',
                                                                        )}
                                                                        value={link}
                                                                        readOnly
                                                                        onFocus={(event) =>
                                                                            event.target.select()
                                                                        }
                                                                        className="h-11 min-w-0 flex-1 rounded border fl-border-control-border fl-bg-surface px-3 text-sm"
                                                                    />
                                                                    <button
                                                                        type="button"
                                                                        className={`${secondaryButtonClass} w-11 flex-shrink-0 justify-center px-0`}
                                                                        aria-label={__(
                                                                            'Copy secret link',
                                                                            'free-library',
                                                                        )}
                                                                        title={__(
                                                                            'Copy secret link',
                                                                            'free-library',
                                                                        )}
                                                                        disabled={!link || isSaving}
                                                                        onClick={copy}
                                                                    >
                                                                        <Copy
                                                                            size={18}
                                                                            aria-hidden="true"
                                                                        />
                                                                    </button>
                                                                </div>
                                                                <div className="mt-2 flex flex-wrap gap-2">
                                                                    {canIssueSecretLink && (
                                                                        <button
                                                                            type="button"
                                                                            disabled={isSaving}
                                                                            onClick={
                                                                                rotateSecretLink
                                                                            }
                                                                            className={
                                                                                secondaryButtonClass
                                                                            }
                                                                        >
                                                                            {__(
                                                                                'Rotate secret link',
                                                                                'free-library',
                                                                            )}
                                                                        </button>
                                                                    )}
                                                                    <button
                                                                        type="button"
                                                                        disabled={isSaving}
                                                                        onClick={revokeSecretLink}
                                                                        className={
                                                                            dangerButtonClass
                                                                        }
                                                                    >
                                                                        {__(
                                                                            'Revoke secret link',
                                                                            'free-library',
                                                                        )}
                                                                    </button>
                                                                </div>
                                                            </>
                                                        ) : (
                                                            <>
                                                                <p className="mb-2 text-xs leading-relaxed fl-text-muted">
                                                                    {__(
                                                                        'No secret link yet. Create one to share this private collection with anyone who has the link.',
                                                                        'free-library',
                                                                    )}
                                                                </p>
                                                                <button
                                                                    type="button"
                                                                    disabled={isSaving}
                                                                    onClick={rotateSecretLink}
                                                                    className={secondaryButtonClass}
                                                                >
                                                                    {__(
                                                                        'Create secret link',
                                                                        'free-library',
                                                                    )}
                                                                </button>
                                                            </>
                                                        )}
                                                    </>
                                                )}
                                            </section>
                                        )}
                                    {currentVisibility === 'private' && (
                                        <section aria-label={__('Invite people', 'free-library')}>
                                            <h2 className="mb-2 text-sm font-semibold">
                                                {__('Invite people', 'free-library')}
                                            </h2>
                                            <p className="mb-3 text-xs fl-text-muted">
                                                {__(
                                                    'Adding a person grants access and queues a notification. Delivery follows their notification settings.',
                                                    'free-library',
                                                )}
                                            </p>
                                            <UserAutocomplete
                                                onSelect={(user) => {
                                                    if (
                                                        !isSaving &&
                                                        !(sharingInfo.shared_users || []).some(
                                                            (entry) => entry.id === user.id,
                                                        )
                                                    )
                                                        void mutate('POST', {
                                                            user_ids: [user.id],
                                                        }).then((info) => {
                                                            if (
                                                                committed.current === scope &&
                                                                info?.shared_users.some(
                                                                    (entry) => entry.id === user.id,
                                                                )
                                                            )
                                                                setInvitationStatus(
                                                                    __(
                                                                        'Access granted. Notifications follow the recipient’s settings.',
                                                                        'free-library',
                                                                    ),
                                                                );
                                                        });
                                                }}
                                            />
                                            {invitationStatus && (
                                                <p
                                                    role="status"
                                                    className="mt-2 text-xs fl-text-muted"
                                                >
                                                    {invitationStatus}
                                                </p>
                                            )}
                                            <div className="mt-3 max-h-48 space-y-2 overflow-y-auto">
                                                {(sharingInfo.shared_users || []).map((user) => (
                                                    <div
                                                        key={user.id}
                                                        className="flex items-center justify-between gap-2 text-sm"
                                                    >
                                                        <span>{user.name}</span>
                                                        <button
                                                            type="button"
                                                            disabled={isSaving}
                                                            onClick={() =>
                                                                mutate('DELETE', undefined, user.id)
                                                            }
                                                            className="px-2 py-1 fl-text-danger"
                                                            aria-label={sprintf(
                                                                /* translators: %s: person's name. */
                                                                __(
                                                                    'Remove access for %s',
                                                                    'free-library',
                                                                ),
                                                                user.name,
                                                            )}
                                                        >
                                                            {__('Remove access', 'free-library')}
                                                        </button>
                                                    </div>
                                                ))}
                                            </div>
                                        </section>
                                    )}
                                </div>
                            )
                        )}
                    </details>
                )}
                <div className="flex justify-end border-t fl-border-border pt-3">
                    <button type="button" onClick={onClose} className={secondaryButtonClass}>
                        {__('Close', 'free-library')}
                    </button>
                </div>
            </div>
        </Modal>
    );
};
export default ShareModal;
