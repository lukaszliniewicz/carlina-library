/**
 * The regions of ui/anatomy.md section 3 as React components: rows, state words,
 * notices, dialogs, the language tabs, the filters and the pager. Class names are the
 * shared stylesheet's; nothing inside `.iarf-review` is styled with utilities.
 */
import { Fragment, forwardRef, useEffect, useRef } from '@wordpress/element';
import type { ButtonHTMLAttributes, MouseEvent, ReactNode } from 'react';
import { hasWork, useReview } from './reviewContext';
import type { ReviewView } from './reviewRoute';
import type { ReviewCounts, ReviewFilter, ReviewLive, ReviewRow } from './reviewTypes';
import {
    SIGNED_OUT,
    actor,
    day,
    failureWords,
    n,
    own,
    ownName,
    word,
    type SingleId,
} from './reviewWords';

/** Whether two titles read the same: a title left in English is not shown twice. */
export const sameText = (a: string | null, b: string | null) =>
    (a || '').trim() === (b || '').trim();

/** An address from the provider, kept only when it is a web address (never `javascript:`). */
export function webHref(url: string | null | undefined): string | null {
    if (!url) return null;
    try {
        const parsed = new URL(url, window.location.href);
        return parsed.protocol === 'https:' || parsed.protocol === 'http:' ? parsed.href : null;
    } catch {
        return null;
    }
}

const isPlainClick = (event: MouseEvent) =>
    event.button === 0 &&
    !event.metaKey &&
    !event.ctrlKey &&
    !event.shiftKey &&
    !event.altKey &&
    !event.defaultPrevented;

type ButtonKind = 'primary' | 'quiet' | undefined;

export const Button = forwardRef<
    HTMLButtonElement,
    ButtonHTMLAttributes<HTMLButtonElement> & { kind?: ButtonKind }
>(function ReviewButton({ kind, className = '', children, ...props }, ref) {
    const modifier = kind ? ` iarf-review-button--${kind}` : '';
    return (
        <button
            ref={ref}
            type="button"
            className={`iarf-review-button${modifier} ${className}`.trim()}
            {...props}
        >
            {children}
        </button>
    );
});

interface ViewLinkProps {
    to: ReviewView;
    className?: string;
    lang?: string;
    children: ReactNode;
    'aria-current'?: 'page' | undefined;
}

/** A link to another view of the tab, opened without reloading the page. */
export function ViewLink({ to, className, children, ...props }: ViewLinkProps) {
    const { go, href } = useReview();
    return (
        <a
            href={href(to)}
            className={className}
            {...props}
            onClick={(event) => {
                if (!isPlainClick(event)) return;
                event.preventDefault();
                void go(to);
            }}
        >
            {children}
        </a>
    );
}

const STATE_WORDS = {
    missing: 'Not translated',
    to_review: 'To review',
    reviewed: 'Reviewed',
} as const satisfies Record<string, SingleId>;
const FLAG_WORDS = {
    source_changed: 'English changed',
    has_draft: 'Draft',
    submitted: 'Handed in',
} as const satisfies Record<string, SingleId>;

const StateWord = ({ state }: { state: keyof typeof STATE_WORDS }) => (
    <span className={`iarf-review-state iarf-review-state--${state}`}>
        {word(STATE_WORDS[state])}
    </span>
);

const Flag = ({ flag }: { flag: keyof typeof FLAG_WORDS }) => (
    <span className={`iarf-review-flag iarf-review-flag--${flag}`}>{word(FLAG_WORDS[flag])}</span>
);

/** A meta line: its parts separated by a middle dot that screen readers skip. */
export function Meta({
    as: Tag = 'span',
    className = '',
    lang,
    children,
}: {
    as?: 'span' | 'p';
    className?: string;
    lang?: string;
    children: ReactNode[];
}) {
    const parts = children.filter(
        (part) => part !== null && part !== undefined && part !== false && part !== '',
    );
    return (
        <Tag className={`iarf-review-row__meta ${className}`.trim()} lang={lang}>
            {parts.map((part, index) => (
                <Fragment key={index}>
                    {index > 0 && (
                        <span className="iarf-review-row__sep" aria-hidden="true">
                            ·
                        </span>
                    )}
                    {typeof part === 'string' ? <span>{part}</span> : part}
                </Fragment>
            ))}
        </Tag>
    );
}

/** How the live text went live, in words: a person's review, or a model's publication. */
function liveWords(live: ReviewLive | null): string | null {
    if (!live) return null;
    if (live.reviewed_by)
        return word(
            'Reviewed by %1$s on %2$s',
            actor(live.reviewed_by, live.reviewed_via),
            day(live.reviewed_at || live.published_at),
        );
    return word('Published by a model on %s', day(live.published_at));
}

/** The state words, flags and facts of an item or a row. */
export function itemFacts(
    item: Pick<ReviewRow, 'state' | 'machine_checked' | 'flags' | 'suggestion_count' | 'live'>,
    suggestions: boolean,
): ReactNode[] {
    return [
        <StateWord key="state" state={item.state} />,
        item.machine_checked ? (
            <span key="checked">{word('Checked by a second model')}</span>
        ) : null,
        ...(['source_changed', 'has_draft', 'submitted'] as const)
            .filter((flag) => item.flags[flag])
            .map((flag) => <Flag key={flag} flag={flag} />),
        suggestions && item.suggestion_count > 0 ? (
            <span key="suggestions">{n('%d suggestion', item.suggestion_count)}</span>
        ) : null,
        item.live ? <span key="live">{liveWords(item.live)}</span> : null,
    ];
}

/** A notice box; each line inside is its own paragraph, as in the shared screens. */
export function Notice({
    kind = 'info',
    role,
    children,
}: {
    kind?: 'info' | 'warning' | 'success' | 'error';
    role?: string;
    children: ReactNode;
}) {
    return (
        <div
            className={`iarf-review-notice iarf-review-notice--${kind}`}
            role={role || (kind === 'error' ? 'alert' : 'note')}
        >
            {children}
        </div>
    );
}

/** A refusal in words, with a sign-in link when the session has run out. */
export function SignInLink() {
    const { loginUrl } = useReview();
    if (!loginUrl) return null;
    const separator = loginUrl.includes('?') ? '&' : '?';
    return (
        <>
            {' '}
            <a
                className="iarf-review-link"
                href={`${loginUrl}${separator}redirect_to=${encodeURIComponent(window.location.href)}`}
            >
                {word('Sign in')}
            </a>
        </>
    );
}

/**
 * A native dialog (anatomy 3.6), open while `open` is true; Escape and Cancel call
 * `onClose`. It opens in the top layer from inside the app's shadow root.
 */
export function Dialog({
    open,
    title,
    titleId,
    onClose,
    buttons,
    children,
}: {
    open: boolean;
    title: string;
    titleId: string;
    onClose: () => void;
    buttons: ReactNode;
    children: ReactNode;
}) {
    const ref = useRef<HTMLDialogElement | null>(null);
    useEffect(() => {
        const dialog = ref.current;
        if (!dialog) return;
        if (open && !dialog.open) {
            if (typeof dialog.showModal === 'function') dialog.showModal();
            else dialog.setAttribute('open', '');
        }
        if (!open && dialog.open) {
            if (typeof dialog.close === 'function') dialog.close();
            else dialog.removeAttribute('open');
        }
    }, [open]);
    return (
        <dialog
            ref={ref}
            className="iarf-review-dialog"
            aria-labelledby={titleId}
            onCancel={(event) => {
                event.preventDefault();
                onClose();
            }}
        >
            <h2 className="iarf-review-dialog__title" id={titleId}>
                {title}
            </h2>
            {children}
            <div className="iarf-review-dialog__buttons">{buttons}</div>
        </dialog>
    );
}

/**
 * The view's heading (Manage owns the `h1`, so the shared headings drop a level). After
 * the view changed inside the tab it takes focus once ready, so a screen reader starts there.
 */
export function ViewTitle({
    className,
    id,
    lang,
    children,
}: {
    className: string;
    id?: string;
    lang?: string;
    children: ReactNode;
}) {
    const { moved } = useReview();
    const ref = useRef<HTMLHeadingElement | null>(null);
    useEffect(() => {
        if (!moved.current) return;
        moved.current = false;
        ref.current?.focus();
    }, [moved]);
    return (
        <h2
            ref={ref}
            className={className}
            id={id}
            tabIndex={-1}
            lang={lang}
            data-review-view-title=""
        >
            {children}
        </h2>
    );
}

/** The language tabs, when the person reads several; each keeps the view, in another language. */
export function LanguageTabs({
    languages,
    current,
    viewFor,
}: {
    languages: string[];
    current: string;
    viewFor: (language: string) => ReviewView;
}) {
    if (languages.length < 2) return null;
    return (
        <nav className="iarf-review-langs" aria-label={word('Language')}>
            {languages.map((tag) => (
                <ViewLink
                    key={tag}
                    className="iarf-review-langs__link"
                    to={viewFor(tag)}
                    lang={tag}
                    aria-current={tag === current ? 'page' : undefined}
                >
                    {ownName(tag)}
                </ViewLink>
            ))}
        </nav>
    );
}

/** The filters in the order the queue shows them, with their words. */
const FILTER_WORDS: [ReviewFilter, SingleId][] = [
    ['all', 'All'],
    ['to_review', 'To review'],
    ['source_changed', 'English changed'],
    ['has_draft', 'Drafts'],
    ['submitted', 'Handed in'],
    ['suggestions', 'Suggestions'],
    ['reviewed', 'Reviewed'],
    ['missing', 'Not translated'],
];

/** Filter links with their counts; an empty filter is left out, except All and the current one. */
export function Filters({
    counts,
    current,
    suggestions,
    viewFor,
}: {
    counts: ReviewCounts & { all: number };
    current: ReviewFilter | null;
    suggestions: boolean;
    viewFor: (filter: ReviewFilter) => ReviewView;
}) {
    return (
        <nav className="iarf-review-filters" aria-label={word('Filter')}>
            {FILTER_WORDS.filter(
                ([filter]) =>
                    (filter !== 'suggestions' || suggestions) &&
                    (filter === 'all' || filter === current || counts[filter] > 0),
            ).map(([filter, label]) => (
                <ViewLink
                    key={filter}
                    className="iarf-review-filter"
                    to={viewFor(filter)}
                    aria-current={filter === current ? 'page' : undefined}
                >
                    {word(label)}{' '}
                    <span className="iarf-review-filter__count">{counts[filter]}</span>
                </ViewLink>
            ))}
        </nav>
    );
}

/** What is left and what is done, in words. */
export function countWords(counts: ReviewCounts, total: number, suggestions: boolean): string[] {
    const words: string[] = [];
    if (!hasWork(counts) && total > 0) words.push(word('Nothing left to review.'));
    if (counts.to_review) words.push(n('%d to review', counts.to_review));
    if (counts.reviewed) words.push(n('%d reviewed', counts.reviewed));
    if (counts.source_changed) words.push(n('%d with the English changed', counts.source_changed));
    if (counts.missing) words.push(n('%d not translated', counts.missing));
    if (counts.submitted) words.push(n('%d handed in', counts.submitted));
    if (suggestions && counts.suggestions) words.push(n('%d with suggestions', counts.suggestions));
    return words;
}

/** A long list's pages (anatomy 3.6): Previous, the page, Next; nowhere to go is disabled. */
export function Pager({
    page,
    pages,
    viewFor,
}: {
    page: number;
    pages: number;
    viewFor: (page: number) => ReviewView;
}) {
    if (pages < 2) return null;
    const words = word('Page %1$d of %2$d', page, pages);
    return (
        <nav className="iarf-review-pager" aria-label={words}>
            {page > 1 ? (
                <ViewLink className="iarf-review-button" to={viewFor(page - 1)}>
                    {word('Previous')}
                </ViewLink>
            ) : (
                <Button disabled>{word('Previous')}</Button>
            )}
            <span className="iarf-review-status">{words}</span>
            {page < pages ? (
                <ViewLink className="iarf-review-button" to={viewFor(page + 1)}>
                    {word('Next')}
                </ViewLink>
            ) : (
                <Button disabled>{word('Next')}</Button>
            )}
        </nav>
    );
}

export function Loading() {
    return (
        <p className="iarf-review-status" role="status">
            {word('Loading…')}
        </p>
    );
}

/** A view that could not be read: the refusal in words, and a way on. */
export function Failure({
    code,
    onRetry,
    back = true,
}: {
    code: string;
    onRetry?: () => void;
    back?: boolean;
}) {
    const final = ['review_forbidden', 'review_not_found', 'review_language_unknown'].includes(
        code,
    );
    const unread = ['malformed', 'unknown', 'offline'].includes(code);
    return (
        <>
            <Notice kind="error">
                <p>
                    {unread ? own.loadFailed() : failureWords(code)}
                    {SIGNED_OUT.includes(code) && <SignInLink />}
                </p>
            </Notice>
            {((onRetry && !final) || back) && (
                <p className="iarf-review-item__links">
                    {onRetry && !final && <Button onClick={onRetry}>{word('Try again')}</Button>}
                    {back && (
                        <ViewLink
                            className="iarf-review-item__back"
                            to={{ name: 'start', language: null }}
                        >
                            {word('Back to %s', word('Translations'))}
                        </ViewLink>
                    )}
                </p>
            )}
        </>
    );
}
