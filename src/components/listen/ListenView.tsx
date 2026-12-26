import { useCallback, useId, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import { Link, useNavigate, useParams } from 'react-router-dom';
import useShareToken, {
    shareTokenHeaders,
    withShareTokenFragment,
} from '../../hooks/useShareToken';
import { machineNote, readMadeByMachine } from '../../editions/edition';
import { itemPath } from '../../utils/itemPath';
import { fileDetailLine } from '../../utils/libraryFiles';
import CoverImage from '../cover/CoverImage';
import FauxCover from '../FauxCover';
import { getItemLanguageLabel } from '../item-view/languagePresentation';
import { readerMetadataPath } from '../reader/readerRequestPath';
import { ReaderUnavailable } from '../reader/ReaderUnavailable';
import { readReaderSession, useVersionPayload } from '../reader/useReaderPayload';
import SelectField from '../ui/SelectField';
import { quietButtonClass } from '../ui/buttonStyles';
import { readListeningPayload, type ListeningPayload } from './listeningPayload';
import { Player } from './Player';
import { useListeningPlace } from './useListeningPlace';

/** The people the work is by; an editor or translator only where nobody else is named. */
const bylineOf = ({ authors_full: people }: ListeningPayload['item']): string => {
    const role = (person: (typeof people)[number]) => person.role || person.author_role || 'author';
    const authors = people.filter((person) => /^(?:corporate_)?author$/.test(role(person)));
    return (authors.length ? authors : people)
        .map((person) => (person.display_name || person.name).trim())
        .filter(Boolean)
        .join(', ');
};

function Cover({ payload }: { payload: ListeningPayload }) {
    const [failed, setFailed] = useState(false);
    const { cover, item } = payload;
    return (
        <span className="fl-cover-frame block w-full rounded shadow-sm">
            {cover && !failed ? (
                <CoverImage
                    src={cover.url}
                    srcSet={cover.srcset || undefined}
                    sizes="(min-width: 1024px) 272px, 96px"
                    alt=""
                    priority
                    onError={() => setFailed(true)}
                />
            ) : (
                <FauxCover
                    compact
                    item={{
                        id: item.id,
                        title: item.title,
                        item_author: bylineOf(item),
                        date_display: item.date_display,
                    }}
                />
            )}
        </span>
    );
}

/** By the room the theme leaves, which on a wide screen can be a narrow column. */
const columns =
    'grid grid-cols-[6rem_minmax(0,1fr)] gap-x-5 gap-y-6 @3xl:grid-cols-[17rem_minmax(0,1fr)] @3xl:gap-x-12';

const loadingShape = (
    <div aria-hidden="true" className={columns}>
        <span className="fl-skeleton block aspect-[2/3] w-full rounded" />
        <div className="space-y-3 @3xl:pt-2">
            <span className="fl-skeleton block h-8 w-3/4" />
            <span className="fl-skeleton block h-5 w-1/3" />
        </div>
        <span className="fl-skeleton col-span-2 block h-72 rounded-xl @3xl:col-span-1 @3xl:col-start-2" />
    </div>
);

/** A recording: what it is, and the player for it. */
const ListenView = () => {
    const { versionId } = useParams();
    const navigate = useNavigate();
    const recordingId = useId();
    const shareToken = useShareToken();
    const [attempt, setAttempt] = useState(0);
    const session = readReaderSession();
    const { payload, owner, isLoading, error } = useVersionPayload(
        { versionId, shareToken, retryAttempt: attempt, session },
        readListeningPayload,
    );
    const place = useListeningPlace({ owner, payload, session, shareToken });
    const retry = () => setAttempt((value) => value + 1);

    const id = payload?.version.id ?? 0;
    const { nonce } = session;
    const renew = useCallback(async () => {
        const value = await apiFetch<unknown>({
            path: readerMetadataPath(id, { assetRefresh: Date.now() }),
            headers: { ...shareTokenHeaders(shareToken), 'X-WP-Nonce': nonce },
        });
        if (!owner?.isCurrent()) throw new Error('recording_retired');
        return readListeningPayload(value, id).asset_url;
    }, [id, owner, shareToken, nonce]);

    if (error)
        return (
            <ReaderUnavailable
                heading={__('Unable to open this recording', 'free-library')}
                message={error}
                isSignedIn={session.isLoggedIn}
                onRetry={retry}
                onBack={() => navigate(-1)}
            />
        );

    const frame = '@container mx-auto max-w-5xl px-4 pb-16 pt-6 sm:px-6 lg:pt-10';
    if (isLoading || !payload || place.start === null)
        return (
            <div className={frame}>
                <p role="status" className="sr-only">
                    {__('Loading the recording…', 'free-library')}
                </p>
                {loadingShape}
            </div>
        );

    const { item, version, texts, recordings } = payload;
    const byline = bylineOf(item);
    const machine = readMadeByMachine(version.edition);
    const itemHref = withShareTokenFragment(itemPath(item.slug), shareToken);
    const offered = (['epub', 'pdf'] as const).flatMap((format) => {
        const file =
            texts.find((row) => row.format === format && row.is_primary) ??
            texts.find((row) => row.format === format);
        return file ? [file] : [];
    });
    const details = ({
        language_code: code,
        variant_label: label,
    }: ListeningPayload['recordings'][number]) =>
        fileDetailLine(label, code && code !== 'und' ? getItemLanguageLabel(code) : '');
    /** The file's own name helps where two recordings would read the same. */
    const recordingName = (recording: ListeningPayload['recordings'][number]) => {
        const name = details(recording);
        const alike = recordings.filter((each) => details(each) === name).length > 1;
        return [name, alike || !name ? recording.original_filename : '']
            .filter(Boolean)
            .join(' · ');
    };

    return (
        <div className={frame}>
            <div className={columns}>
                <div className="@3xl:row-span-2">
                    <Cover payload={payload} />
                </div>
                <header className="min-w-0 self-center @3xl:self-start">
                    <h1
                        dir="auto"
                        className="m-0 break-words text-xl font-bold leading-snug fl-text-text @lg:text-2xl @3xl:text-3xl"
                    >
                        {item.title}
                    </h1>
                    {byline && (
                        <p dir="auto" className="m-0 mt-1 fl-text-muted @lg:text-lg">
                            {byline}
                        </p>
                    )}
                    {machine && (
                        <p className="m-0 mt-2 text-sm fl-text-muted">
                            {version.waiting && (
                                <strong className="block fl-text-text">
                                    {__('Listeners do not see this file yet', 'free-library')}
                                </strong>
                            )}
                            {machineNote(machine)}
                        </p>
                    )}
                    <nav
                        aria-label={__('More of this work', 'free-library')}
                        className="-ms-3 mt-1 flex flex-wrap"
                    >
                        <Link to={itemHref} className={quietButtonClass}>
                            {__('Details and files', 'free-library')}
                        </Link>
                        {offered.map((file) => (
                            <Link
                                key={file.id}
                                to={withShareTokenFragment(`/reader/${file.id}`, shareToken)}
                                className={quietButtonClass}
                            >
                                {file.format === 'epub'
                                    ? __('Read EPUB', 'free-library')
                                    : __('Read PDF', 'free-library')}
                            </Link>
                        ))}
                    </nav>
                </header>
                <div className="col-span-2 min-w-0 @3xl:col-span-1 @3xl:col-start-2">
                    {recordings.length > 1 && (
                        <div className="mb-4">
                            <label
                                htmlFor={recordingId}
                                className="mb-1 block text-sm font-semibold fl-text-text"
                            >
                                {__('Recording', 'free-library')}
                            </label>
                            <SelectField
                                id={recordingId}
                                className="h-11 w-full rounded-md border fl-border-control-border fl-bg-surface ps-3 text-sm fl-text-text"
                                value={version.id}
                                onChange={(event) =>
                                    navigate(
                                        withShareTokenFragment(
                                            `/listen/${event.target.value}`,
                                            shareToken,
                                        ),
                                    )
                                }
                            >
                                {recordings.map((recording) => (
                                    <option key={recording.id} value={recording.id}>
                                        {recordingName(recording) ||
                                            sprintf(
                                                /* translators: %d: number of a file that has no name. */
                                                __('Recording %d', 'free-library'),
                                                recording.id,
                                            )}
                                    </option>
                                ))}
                            </SelectField>
                        </div>
                    )}
                    {place.unread && (
                        <p role="alert" className="m-0 mb-4 fl-text-text">
                            {__(
                                'Your saved place could not be read, so this begins at the beginning.',
                                'free-library',
                            )}{' '}
                            <button type="button" onClick={retry} className={quietButtonClass}>
                                {__('Try again', 'free-library')}
                            </button>
                        </p>
                    )}
                    <Player
                        key={`${version.id}:${attempt}`}
                        payload={payload}
                        byline={byline}
                        start={place.start}
                        renew={renew}
                        place={place}
                    />
                    {place.saveFailed && (
                        <p role="status" className="m-0 mt-4 text-sm fl-text-muted">
                            {__(
                                'Your place could not be saved. It will be tried again.',
                                'free-library',
                            )}
                        </p>
                    )}
                </div>
            </div>
        </div>
    );
};

export default ListenView;
