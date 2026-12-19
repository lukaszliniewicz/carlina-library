import { __, _n, sprintf } from '@wordpress/i18n';
import { useSettings } from '../../contexts/SettingsContext';
import { getLibraryUrl } from '../../utils/libraryAccess';
import { itemPath } from '../../utils/itemPath';
import { formatDate } from '../../utils/date';
import { useModerationQueue } from './useModerationQueue';

const ModerationQueue = () => {
    const settings = useSettings();
    const {
        read,
        write,
        canAct,
        isEditor,
        authenticated,
        page,
        run,
        review,
        newDecision,
        changePage,
    } = useModerationQueue();
    if (!isEditor)
        return (
            <p role="alert" className="p-4 fl-text-muted">
                {__('You are not allowed to moderate Library submissions.', 'free-library')}
            </p>
        );
    if (read.status === 'session' || !authenticated)
        return (
            <p role="alert" className="p-4 fl-text-muted">
                {__(
                    'Your sign-in changed. Reload this page to load pending submissions.',
                    'free-library',
                )}
            </p>
        );
    const items = read.model?.items || [];
    const displayedPage = Number(new URLSearchParams(read.modelQuery).get('page')) || page;
    const busy = write?.phase === 'sending' || write?.phase === 'confirming';
    const failedRead = read.status === 'error';
    return (
        <div className="space-y-4" aria-busy={read.status === 'loading' || busy}>
            <p role="status" className="text-sm fl-text-muted">
                {read.status === 'loading'
                    ? __('Loading pending submissions…', 'free-library')
                    : failedRead
                      ? __('The pending queue could not be loaded.', 'free-library')
                      : read.model
                        ? sprintf(
                              /* translators: %d: total pending submissions across all pages. */
                              _n(
                                  '%d pending submission',
                                  '%d pending submissions',
                                  read.model.total,
                                  'free-library',
                              ),
                              read.model.total,
                          )
                        : ''}
            </p>
            {failedRead && (
                <div role="alert" className="rounded border fl-border-danger p-4 fl-text-danger">
                    {__(
                        'Could not verify the pending queue. Existing rows are from the previous read.',
                        'free-library',
                    )}{' '}
                    <button type="button" className="underline" disabled={busy} onClick={review}>
                        {__('Refresh queue', 'free-library')}
                    </button>
                </div>
            )}
            {write && (
                <div
                    role={busy ? 'status' : 'alert'}
                    className="rounded border fl-border-border p-4 text-sm fl-text-text"
                >
                    {write.phase === 'confirming'
                        ? __('Waiting for your decision…', 'free-library')
                        : write.phase === 'sending'
                          ? __('Submitting your decision…', 'free-library')
                          : write.phase === 'confirmed'
                            ? failedRead
                                ? __(
                                      'Your decision was saved, but the queue could not be refreshed.',
                                      'free-library',
                                  )
                                : __(
                                      'Your decision was saved. Refreshing the queue…',
                                      'free-library',
                                  )
                            : write.phase === 'session'
                              ? __(
                                    'Your permission or session could not be verified. Reload this page before making another decision.',
                                    'free-library',
                                )
                              : write.phase === 'rejected'
                                ? __(
                                      'This decision was refused. Review the current queue before making another decision.',
                                      'free-library',
                                  )
                                : __(
                                      'The decision may have completed, but could not be confirmed. Review the queue before starting a new decision.',
                                      'free-library',
                                  )}
                    {(write.phase === 'unconfirmed' || write.phase === 'rejected') && (
                        <div className="mt-3 flex flex-wrap gap-3">
                            <button
                                type="button"
                                className="button"
                                disabled={read.status === 'loading'}
                                onClick={review}
                            >
                                {__('Review queue', 'free-library')}
                            </button>
                            {write.reviewed && (
                                <button
                                    type="button"
                                    className="button"
                                    disabled={read.status !== 'ready'}
                                    onClick={newDecision}
                                >
                                    {__('Start a new decision', 'free-library')}
                                </button>
                            )}
                        </div>
                    )}
                </div>
            )}
            {read.status === 'ready' && items.length === 0 && read.model?.total === 0 && (
                <p className="p-4 text-center fl-text-muted fl-bg-sunken rounded border fl-border-border">
                    {__('No pending submissions.', 'free-library')}
                </p>
            )}
            {read.status === 'ready' &&
                items.length === 0 &&
                read.model &&
                read.model.total > 0 && (
                    <p className="p-4 fl-text-muted">
                        {__(
                            'The queue changed. Refresh or choose another page to review remaining submissions.',
                            'free-library',
                        )}
                    </p>
                )}
            {items.map((item) => {
                const href = getLibraryUrl(settings, itemPath(item.slug || String(item.id)));
                const submittedBy =
                    item.submitterName ||
                    (item.ownerId > 0
                        ? sprintf(
                              /* translators: %d: WordPress account ID, not a bibliographic author ID. */
                              __('Account #%d', 'free-library'),
                              item.ownerId,
                          )
                        : __('Unknown', 'free-library'));
                const date = item.createdAt.startsWith('0000-')
                    ? ''
                    : formatDate(item.createdAt.slice(0, 10), settings.locale);
                return (
                    <div
                        key={item.id}
                        className="p-4 fl-bg-surface border fl-border-border rounded shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-4"
                    >
                        <div className="flex-grow">
                            <h4 className="font-bold text-lg">{item.title}</h4>
                            <div className="text-sm fl-text-muted mb-2">
                                {__('Submitted by', 'free-library')}: {submittedBy} •{' '}
                                {date || __('Date unavailable', 'free-library')}
                            </div>
                            <div
                                className="text-sm fl-text-text"
                                dangerouslySetInnerHTML={{ __html: item.description }}
                            />
                        </div>
                        <div className="flex-shrink-0 flex flex-wrap gap-2 w-full md:w-auto mt-2 md:mt-0">
                            {href && (
                                <a
                                    href={href}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="button"
                                >
                                    {__('View', 'free-library')}
                                </a>
                            )}
                            <button
                                type="button"
                                className="button button-primary"
                                disabled={!canAct}
                                onClick={() => void run(item.id, 'approve')}
                            >
                                {__('Approve', 'free-library')}
                            </button>
                            <button
                                type="button"
                                className="button bg-red-600 text-white border-red-700 hover:bg-red-700"
                                disabled={!canAct}
                                onClick={() => void run(item.id, 'reject')}
                            >
                                {__('Reject', 'free-library')}
                            </button>
                        </div>
                    </div>
                );
            })}
            {read.model && read.model.pages > 1 && (
                <nav
                    aria-label={__('Pending submission pages', 'free-library')}
                    className="flex items-center gap-3"
                >
                    <button
                        type="button"
                        className="button"
                        disabled={read.status !== 'ready' || write !== null || page <= 1}
                        onClick={() => changePage(page - 1)}
                    >
                        {__('Previous', 'free-library')}
                    </button>
                    <span className="text-sm fl-text-muted">
                        {sprintf(
                            /* translators: 1: current pending page, 2: total pages. */
                            __('Page %1$d of %2$d', 'free-library'),
                            displayedPage,
                            read.model.pages,
                        )}
                    </span>
                    <button
                        type="button"
                        className="button"
                        disabled={
                            read.status !== 'ready' || write !== null || page >= read.model.pages
                        }
                        onClick={() => changePage(page + 1)}
                    >
                        {__('Next', 'free-library')}
                    </button>
                </nav>
            )}
        </div>
    );
};
export default ModerationQueue;
