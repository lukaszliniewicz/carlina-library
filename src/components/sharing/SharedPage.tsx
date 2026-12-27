/** What somebody sees who opened a link: one work, or the works of a collection or a list, and nothing else of the Library. */
import { useCallback, useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Link, Route, Routes, useLocation } from 'react-router-dom';
import useShareToken, { keepSharedToken, withShareTokenFragment } from '../../hooks/useShareToken';
import { formatDate } from '../../utils/date';
import AppearanceSurface from '../appearance/AppearanceSurface';
import { ListenView, ReaderView } from '../readingViews';
import { LoadingStatus } from '../ui/LoadingStatus';
import { secondaryButtonClass } from '../ui/buttonStyles';
import { readShared, type Shared } from './sharedRead';
import { SharedRow } from './SharedRow';
import { SharedWork } from './SharedWork';

const PER_PAGE = 200;

function Message({ title, children }: { title: string; children: React.ReactNode }) {
    return (
        <div className="mx-auto flex min-h-[70vh] max-w-xl flex-col justify-center px-6 py-16">
            <h1 className="m-0 text-3xl font-bold fl-text-text">{title}</h1>
            <div className="mt-3 text-base leading-relaxed fl-text-muted">{children}</div>
        </div>
    );
}

/** Until when the link opens anything. */
function Until({ day }: { day: string | null }) {
    if (!day) return null;
    return (
        <p className="m-0 px-4 py-6 text-center text-sm fl-text-muted">
            {sprintf(
                /* translators: %s: date. */
                __('You can open this until %s.', 'free-library'),
                formatDate(day),
            )}
        </p>
    );
}

function SharedHome({ token }: { token: string }) {
    const [read, setRead] = useState<{ token: string; pages: Shared[] } | null>(null);
    const [failed, setFailed] = useState<'closed' | 'later' | ''>('');
    const [attempt, setAttempt] = useState(0);
    const [more, setMore] = useState(false);
    const load = useCallback(
        async (page: number) => {
            setMore(page > 1);
            try {
                const answer = await readShared(token, page);
                setRead((before) => ({
                    token,
                    pages: page > 1 && before ? [...before.pages, answer] : [answer],
                }));
                setFailed('');
            } catch (reason) {
                const code = (reason as { code?: unknown } | null)?.code;
                setFailed(code === 'share_link_closed' ? 'closed' : 'later');
            }
            setMore(false);
        },
        [token],
    );
    useEffect(() => void load(1), [load, attempt]);

    if (failed === 'closed')
        return (
            <Message title={__('This link does not open anything any more', 'free-library')}>
                <p className="m-0">
                    {__('Ask the person who sent it to you for a new one.', 'free-library')}
                </p>
            </Message>
        );
    const first = read?.pages[0];
    if (!first || !read)
        return failed ? (
            <Message title={__('That did not work', 'free-library')}>
                <p className="m-0">
                    {__('The link could not be opened just now.', 'free-library')}
                </p>
                <button
                    type="button"
                    className={`${secondaryButtonClass} mt-5`}
                    onClick={() => setAttempt((value) => value + 1)}
                >
                    {__('Try again', 'free-library')}
                </button>
            </Message>
        ) : (
            <LoadingStatus label={__('Loading…', 'free-library')} />
        );
    if (first.item)
        return (
            <>
                <SharedWork slug={first.item.slug} />
                <Until day={first.last_day} />
            </>
        );
    const works = read.pages.flatMap(({ items }) => items);
    return (
        <div className="mx-auto max-w-3xl px-4 py-8 sm:px-6">
            <h1 className="m-0 text-3xl font-bold fl-text-text">
                {first.type === 'list'
                    ? sprintf(
                          /* translators: %s: name of a person. */
                          __('Bookmarks of %s', 'free-library'),
                          first.title,
                      )
                    : first.title}
            </h1>
            {first.description && (
                <div
                    className="prose mt-3 max-w-none leading-relaxed fl-text-text"
                    dangerouslySetInnerHTML={{ __html: first.description }}
                />
            )}
            <p className="m-0 mt-3 text-sm fl-text-muted">
                {sprintf(
                    /* translators: %d: number of works. */
                    _n('%d work', '%d works', first.total, 'free-library'),
                    first.total,
                )}
            </p>
            <ul className="m-0 mt-5 list-none border-t fl-border-border p-0">
                {works.map((item) => (
                    <SharedRow key={item.id} item={item} token={token} />
                ))}
            </ul>
            {works.length < first.total && read.pages.length * PER_PAGE < first.total && (
                <button
                    type="button"
                    className={`${secondaryButtonClass} mt-5`}
                    disabled={more}
                    onClick={() => void load(read.pages.length + 1)}
                >
                    {__('Show more', 'free-library')}
                </button>
            )}
            {failed && (
                <p role="alert" className="m-0 mt-3 text-sm fl-text-danger">
                    {__('The rest could not be loaded just now. Try again.', 'free-library')}
                </p>
            )}
            <Until day={first.last_day} />
        </div>
    );
}

export default function SharedPage() {
    const token = useShareToken();
    const location = useLocation();
    // Views set addresses of their own, such as the page of a book. The link stays with them.
    useEffect(keepSharedToken, [location]);

    if (!token)
        return (
            <AppearanceSurface className="min-h-screen">
                <Message title={__('This link is not complete', 'free-library')}>
                    <p className="m-0">
                        {__(
                            'Its last part is missing, the one after the # sign. Open the whole link, as it was sent to you.',
                            'free-library',
                        )}
                    </p>
                </Message>
            </AppearanceSurface>
        );
    const home = withShareTokenFragment('/', token);
    return (
        <Routes>
            <Route
                path="/reader/:versionId"
                element={
                    <AppearanceSurface className="h-screen min-h-0 w-full">
                        <ReaderView />
                    </AppearanceSurface>
                }
            />
            <Route
                path="/listen/:versionId"
                element={
                    <AppearanceSurface className="fl-item-page min-h-screen">
                        <ListenView />
                    </AppearanceSurface>
                }
            />
            <Route
                path="/item/:slug"
                element={
                    <AppearanceSurface className="fl-item-page min-h-screen">
                        <SharedWork back={home} />
                    </AppearanceSurface>
                }
            />
            <Route
                path="/"
                element={
                    <AppearanceSurface className="fl-item-page min-h-screen">
                        <SharedHome key={token} token={token} />
                    </AppearanceSurface>
                }
            />
            <Route
                path="*"
                element={
                    <AppearanceSurface className="min-h-screen">
                        <Message title={__('There is nothing here', 'free-library')}>
                            <Link to={home} className="font-semibold fl-text-link">
                                {__('Open what was shared with you', 'free-library')}
                            </Link>
                        </Message>
                    </AppearanceSurface>
                }
            />
        </Routes>
    );
}
