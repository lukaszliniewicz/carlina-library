/** Comments and reviews that wait for an editor. */
import apiFetch from '@wordpress/api-fetch';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { useNotifications } from '../../contexts/NotificationsContext';
import { useSettings } from '../../contexts/SettingsContext';
import { deleteComment } from '../../services/commentDeletion';
import { readEditorSession } from '../../utils/editorSession';
import { itemPath } from '../../utils/itemPath';
import { getLibraryUrl } from '../../utils/libraryAccess';
import StarRating from '../comments/StarRating';
import { quietButtonClass, secondaryButtonClass } from '../ui/buttonStyles';

export interface PendingComment {
    id: number;
    item_id: number;
    item_title: string;
    item_slug: string;
    author_name: string;
    content: string;
    type: string;
    rating: number;
    date_formatted: string;
    /** It had been approved, and its author has changed it since. */
    changed: boolean;
    /** What it says now; an approval names it. */
    version: string;
}

interface Waiting {
    comments: PendingComment[];
    total: number;
}

export default function PendingComments() {
    const settings = useSettings();
    const { confirm } = useNotifications();
    const [waiting, setWaiting] = useState<Waiting | null>(null);
    const [error, setError] = useState('');
    const [said, setSaid] = useState('');
    const [busy, setBusy] = useState(0);

    const latest = useRef(0);

    const read = useCallback(async () => {
        const mine = ++latest.current;
        try {
            // Decided ones leave the list, so its first page is always the next work.
            const answer = await apiFetch<Waiting>({
                path: 'comments?status=pending&per_page=20',
            });
            // An older answer may still list what has been decided since.
            if (mine !== latest.current) return;
            setWaiting(answer);
            setError('');
        } catch {
            if (mine !== latest.current) return;
            setError(__('Comments that wait for approval could not be read.', 'free-library'));
        }
    }, []);
    useEffect(() => void read(), [read]);

    const decide = async ({ id, item_id: itemId, version }: PendingComment, approve: boolean) => {
        if (
            !approve &&
            !(await confirm({
                message: __('Delete this comment? This cannot be undone.', 'free-library'),
                destructive: true,
                confirmLabel: __('Delete', 'free-library'),
            }))
        )
            return;
        latest.current++;
        setBusy(id);
        setSaid('');
        try {
            if (approve) {
                await apiFetch({
                    path: `comments/${id}/approve`,
                    method: 'POST',
                    data: { version },
                });
                setSaid(__('Approved. Everybody can see it now.', 'free-library'));
            } else {
                const outcome = await deleteComment(id, itemId, {
                    session: readEditorSession(settings),
                    restUrl: settings.rest_url,
                    shareToken: '',
                });
                if (outcome.kind !== 'deleted') throw new Error(outcome.kind);
                setSaid(
                    outcome.activity === 'complete'
                        ? __('Deleted.', 'free-library')
                        : __(
                              'Comments were deleted, but public activity removal could not be verified.',
                              'free-library',
                          ),
                );
            }
            await read();
        } catch (problem) {
            await read();
            setError(
                (problem as { code?: unknown } | null)?.code === 'comment_changed'
                    ? __(
                          'The comment has changed in the meantime. Read it again before you approve it.',
                          'free-library',
                      )
                    : __('That did not work. Look at the list and try again.', 'free-library'),
            );
        }
        setBusy(0);
    };

    // A library whose comments appear at once has nothing to show here, unless some are left from before.
    if (settings.comments !== 'approval' && !waiting?.total && !said && !error) return null;
    return (
        <section aria-labelledby="fl-pending-comments" className="mt-10">
            <h2 id="fl-pending-comments" className="m-0 text-xl font-bold fl-text-text">
                {__('Comments', 'free-library')}
            </h2>
            <p role="status" className="m-0 mt-2 text-sm fl-text-muted">
                {said} {!waiting && !error && __('Loading…', 'free-library')}
                {waiting &&
                    (waiting.total
                        ? sprintf(
                              /* translators: %d: number of comments. */
                              _n(
                                  '%d comment waits for approval.',
                                  '%d comments wait for approval.',
                                  waiting.total,
                                  'free-library',
                              ),
                              waiting.total,
                          )
                        : __('No comment waits for approval.', 'free-library'))}
            </p>
            {error && (
                <p role="alert" className="m-0 mt-2 text-sm fl-text-danger">
                    {error}{' '}
                    <button
                        type="button"
                        className="font-bold underline"
                        onClick={() => void read()}
                    >
                        {__('Try again', 'free-library')}
                    </button>
                </p>
            )}
            <ul className="m-0 mt-3 list-none divide-y fl-border-border p-0">
                {waiting?.comments.map((comment) => (
                    <li key={comment.id} className="py-4">
                        <p className="m-0 text-sm fl-text-muted">
                            <span className="font-semibold fl-text-text">
                                {comment.author_name}
                            </span>
                            {', '}
                            {comment.date_formatted}
                            {', '}
                            <a
                                href={getLibraryUrl(
                                    settings,
                                    itemPath(comment.item_slug || String(comment.item_id)),
                                )}
                                className="fl-text-link"
                            >
                                {comment.item_title}
                            </a>
                            {comment.changed && (
                                <span className="block">
                                    {__(
                                        'It was approved before, and its author has changed it.',
                                        'free-library',
                                    )}
                                </span>
                            )}
                        </p>
                        {comment.type === 'review' && comment.rating > 0 && (
                            <div className="mt-2">
                                <StarRating rating={comment.rating} readOnly />
                            </div>
                        )}
                        <div
                            className="prose prose-sm mt-2 max-w-none fl-text-text"
                            dangerouslySetInnerHTML={{ __html: comment.content }}
                        />
                        <div className="mt-3 flex flex-wrap gap-3">
                            <button
                                type="button"
                                className={secondaryButtonClass}
                                disabled={busy !== 0}
                                onClick={() => void decide(comment, true)}
                            >
                                {__('Approve', 'free-library')}
                            </button>
                            <button
                                type="button"
                                className={quietButtonClass}
                                disabled={busy !== 0}
                                onClick={() => void decide(comment, false)}
                            >
                                {__('Delete', 'free-library')}
                            </button>
                        </div>
                    </li>
                ))}
            </ul>
        </section>
    );
}
