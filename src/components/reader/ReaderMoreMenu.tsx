import { useEffect, useState } from '@wordpress/element';
import type { ReactNode, RefObject } from 'react';
import { __ } from '@wordpress/i18n';
import { Link } from 'react-router-dom';
import { ArrowLeftRight, Keyboard } from 'lucide-react';
import Icon, { type IconSource } from '../Icon';
import Modal from '../Modal';
import EditionRecordList from '../translation/EditionRecordList';
import { useRelatedEditionsRead } from '../translation/useRelatedEditionsRead';
import { getLanguageEndonym } from '../item-view/languagePresentation';
import { useBookmarkState } from '../../hooks/useBookmarkState';
import { useNotifications } from '../../contexts/NotificationsContext';
import { readBookmarkState } from '../../services/bookmarks';
import useShareToken, { withShareTokenFragment } from '../../hooks/useShareToken';
import { itemPath as itemPagePath } from '../../utils/itemPath';
import type { RelatedEditions } from '../../translation/relatedEditions';
import { ReaderOverlayPanel } from './ReaderOverlayPanel';

const rowClass =
    'flex min-h-10 w-full items-center gap-3 px-4 text-left text-sm fl-text-text no-underline hover:fl-bg-sunken disabled:cursor-wait disabled:opacity-60 pointer-coarse:min-h-[3.25rem] pointer-coarse:text-base';

const MenuRow = ({
    icon,
    label,
    hint,
    onClick,
    disabled,
    active = false,
    title,
}: {
    icon: IconSource;
    label: string;
    hint?: string;
    onClick: () => void;
    disabled?: boolean;
    active?: boolean;
    title?: string | undefined;
}) => (
    <button type="button" onClick={onClick} disabled={disabled} title={title} className={rowClass}>
        <Icon
            name={icon}
            className={`h-4 w-4 shrink-0 ${active ? 'fl-text-link' : 'fl-text-muted'}`}
        />
        <span className={`min-w-0 flex-1 ${active ? 'font-semibold fl-text-link' : ''}`}>
            {label}
        </span>
        {hint && (
            <kbd className="hidden rounded border fl-border-border px-1.5 font-sans text-xs fl-text-muted pointer-fine:inline">
                {hint}
            </kbd>
        )}
    </button>
);

const Separator = () => <hr className="m-0 my-1 border-0 border-t fl-border-border" />;

/** One language per related record, named in that language, for records not in this one's. */
const otherLanguageEditions = (model: RelatedEditions | null) => {
    if (!model) return [];
    const seen = new Set(model.languages);
    const result: { code: string; path: string }[] = [];
    for (const record of [...model.sources, ...model.group]) {
        if (!record.path) continue;
        const code = record.languages.find((language) => !seen.has(language));
        if (!code || code === 'und' || code === 'mul') continue;
        seen.add(code);
        result.push({ code, path: record.path });
    }
    return result;
};

/** Save to My Books: the saved state is read the first time the menu opens. */
const SaveRow = ({
    open,
    itemId,
    session,
    loginUrl,
}: {
    open: boolean;
    itemId: number;
    session: { isLoggedIn: boolean; userId: number; nonce: string };
    loginUrl: string;
}) => {
    const { notify } = useNotifications();
    // `saved: null` is a read that failed; the row then offers to check again.
    const [known, setKnown] = useState<{ itemId: number; saved: boolean | null } | null>(null);
    const signedIn = session.isLoggedIn && session.userId > 0;
    const ready = known?.itemId === itemId;
    const wanted = open && signedIn && !ready;
    useEffect(() => {
        if (!wanted) return undefined;
        const request = new AbortController();
        readBookmarkState(session.userId, itemId, request.signal).then(
            (saved) => {
                if (!request.signal.aborted) setKnown({ itemId, saved });
            },
            () => {
                if (!request.signal.aborted) setKnown({ itemId, saved: null });
            },
        );
        return () => request.abort();
    }, [wanted, session.userId, itemId]);
    const bookmark = useBookmarkState({
        itemId,
        initialIsBookmarked: ready && known.saved === true,
        userId: session.userId,
        isLoggedIn: signedIn,
        restNonce: session.nonce,
        onFailure: (recovered) =>
            notify(
                recovered
                    ? __(
                          'The request could not be confirmed. Saved status has been refreshed.',
                          'free-library',
                      )
                    : __(
                          'Could not verify the saved status. Please check it again.',
                          'free-library',
                      ),
                'error',
            ),
    });
    if (!signedIn)
        return (
            <a
                href={loginUrl}
                className={rowClass}
                title={__('Log in to save books', 'free-library')}
            >
                <Icon name="book-plus" className="h-4 w-4 shrink-0 fl-text-muted" />
                <span className="min-w-0 flex-1">{__('Save to My Books', 'free-library')}</span>
            </a>
        );
    if (!ready)
        return (
            <MenuRow
                icon="book-plus"
                disabled
                label={__('Checking My Books…', 'free-library')}
                onClick={() => undefined}
            />
        );
    const saved = known.saved === null ? null : bookmark.isBookmarked;
    if (saved === null)
        return (
            <MenuRow
                icon="update"
                disabled={bookmark.isPending}
                label={__('Check saved status', 'free-library')}
                onClick={() => (known.saved === null ? setKnown(null) : void bookmark.change())}
            />
        );
    return (
        <MenuRow
            icon={saved ? 'book-check' : 'book-plus'}
            active={saved}
            disabled={bookmark.isPending}
            label={
                saved
                    ? __('Remove from My Books', 'free-library')
                    : __('Save to My Books', 'free-library')
            }
            onClick={() => void bookmark.change()}
        />
    );
};

export interface ReaderFormatSwitch {
    id: number;
    label: string;
    onSelect: () => void;
}

export const ReaderMoreMenu = ({
    open,
    sheet,
    onClose,
    triggerRef,
    itemId,
    itemSlug,
    itemTitle,
    session,
    loginUrl,
    onCopyCitation,
    onOpenFile,
    openingFile,
    onShowShortcuts,
    onShare,
    onNote,
    noteDisabled = false,
    formatSwitches = [],
}: {
    open: boolean;
    sheet: boolean;
    onClose: () => void;
    triggerRef: RefObject<HTMLElement | null>;
    itemId: number;
    itemSlug: string;
    itemTitle: string;
    session: { isLoggedIn: boolean; userId: number; nonce: string };
    loginUrl: string;
    onCopyCitation: () => void;
    onOpenFile: () => void;
    openingFile: boolean;
    /** The list of keys. */
    onShowShortcuts?: () => void;
    /** Share this place; the menu carries the same entries at every width. */
    onShare?: () => void;
    /** A note on this page, where the marker has its place in the bar. */
    onNote?: (() => void) | undefined;
    noteDisabled?: boolean;
    formatSwitches?: readonly ReaderFormatSwitch[];
}) => {
    const shareToken = useShareToken();
    const { status, model, current, retry } = useRelatedEditionsRead(itemId, shareToken);
    const [editionsOwner, setEditionsOwner] = useState<typeof current | null>(null);
    const editionsOpen = editionsOwner === current && status === 'ready' && current();
    const closeEditions = () =>
        setEditionsOwner((previous) => (previous === current ? null : previous));
    const languages = status === 'ready' ? otherLanguageEditions(model) : [];
    const records = model ? [...model.sources, ...model.group] : [];
    const itemPath = itemSlug ? withShareTokenFragment(itemPagePath(itemSlug), shareToken) : null;
    const run = (action: () => void) => () => {
        onClose();
        action();
    };

    let editions: ReactNode = null;
    if (status === 'error')
        editions = (
            <MenuRow
                icon="warning"
                label={__('Retry loading related editions', 'free-library')}
                onClick={retry}
            />
        );
    else if (status === 'ready' && records.length > 0)
        editions = (
            <>
                {languages.length > 0 && (
                    <div className="px-4 pb-2 pt-2">
                        <p className="m-0 mb-2 text-xs font-semibold uppercase tracking-[0.04em] fl-text-muted">
                            {__('Also in', 'free-library')}
                        </p>
                        <div className="flex flex-wrap gap-2">
                            {languages.map((language) => (
                                <Link
                                    key={language.code}
                                    to={language.path}
                                    lang={language.code}
                                    onClick={(event) => {
                                        if (!current()) event.preventDefault();
                                        else onClose();
                                    }}
                                    className="inline-flex h-9 items-center justify-center rounded-lg border fl-border-control-border px-3 text-sm leading-none fl-text-text no-underline hover:fl-bg-sunken pointer-coarse:h-11"
                                >
                                    {getLanguageEndonym(language.code, language.code)}
                                </Link>
                            ))}
                        </div>
                    </div>
                )}
                <MenuRow
                    icon="translation"
                    label={__('Languages and editions', 'free-library')}
                    onClick={() => {
                        onClose();
                        if (current()) setEditionsOwner(() => current);
                    }}
                />
            </>
        );

    return (
        <>
            <ReaderOverlayPanel
                open={open}
                sheet={sheet}
                title={__('More', 'free-library')}
                hideTitle
                onClose={onClose}
                triggerRef={triggerRef}
                width="sm"
            >
                <div className={sheet ? 'pb-3' : 'py-1.5'}>
                    <SaveRow open={open} itemId={itemId} session={session} loginUrl={loginUrl} />
                    {onNote && (
                        <MenuRow
                            icon="edit-page"
                            label={__('Add a note here', 'free-library')}
                            disabled={noteDisabled}
                            onClick={run(onNote)}
                        />
                    )}
                    {onShare && (
                        <MenuRow
                            icon="share"
                            label={__('Share this place', 'free-library')}
                            onClick={run(onShare)}
                        />
                    )}
                    <MenuRow
                        icon="editor-quote"
                        label={__('Copy citation', 'free-library')}
                        onClick={run(onCopyCitation)}
                    />
                    {formatSwitches.map((format) => (
                        <MenuRow
                            key={format.id}
                            icon={ArrowLeftRight}
                            label={format.label}
                            onClick={run(format.onSelect)}
                        />
                    ))}
                    <MenuRow
                        icon={openingFile ? 'update' : 'external'}
                        label={
                            openingFile
                                ? __('Opening the file…', 'free-library')
                                : __('Open the file', 'free-library')
                        }
                        disabled={openingFile}
                        onClick={run(onOpenFile)}
                    />
                    {onShowShortcuts && (
                        <MenuRow
                            icon={Keyboard}
                            label={__('Keyboard shortcuts', 'free-library')}
                            hint="?"
                            onClick={run(onShowShortcuts)}
                        />
                    )}
                    {editions && (
                        <>
                            <Separator />
                            {editions}
                        </>
                    )}
                </div>
            </ReaderOverlayPanel>
            <Modal
                title={__('Languages and editions', 'free-library')}
                isOpen={editionsOpen}
                onClose={closeEditions}
                trapFocus
                className="fl-editions-dialog"
            >
                <p className="fl-editions-intro">
                    {__('Related to', 'free-library')} <strong>{itemTitle}</strong>
                </p>
                <p className="fl-editions-hint">
                    {__(
                        'Choose an edition to view its details and available formats. Your reading position stays with this copy.',
                        'free-library',
                    )}
                </p>
                <EditionRecordList records={records} current={current} onNavigate={closeEditions} />
                {itemPath && (
                    <Link
                        to={itemPath}
                        onClick={(event) => {
                            if (!current()) event.preventDefault();
                            else closeEditions();
                        }}
                        className="fl-editions-footer"
                    >
                        {__('Back to this catalogue record', 'free-library')}
                    </Link>
                )}
            </Modal>
        </>
    );
};
