/** What the Sources tab says about a source, a folder and a refusal. */
import { __, _n, sprintf } from '@wordpress/i18n';
import type { LinkedFile } from './linksClient';
import type { Blocked, Source } from './sourcesClient';
import type { SourcesError } from './sourcesTransport';

const locale = () =>
    (typeof document === 'undefined' ? '' : document.documentElement.lang) || undefined;

export function inLocale<T>(format: (tag: string | undefined) => T): T {
    try {
        return format(locale());
    } catch {
        // A page language may carry a subtag that Intl refuses.
        return format(undefined);
    }
}

export const count = (value: number): string =>
    inLocale((tag) => new Intl.NumberFormat(tag).format(value));

export function size(bytes: number): string {
    const [unit, one] =
        bytes >= 1e9
            ? (['gigabyte', 1e9] as const)
            : bytes >= 1e6
              ? (['megabyte', 1e6] as const)
              : (['kilobyte', 1000] as const);
    const small = unit === 'kilobyte';
    return inLocale((tag) =>
        new Intl.NumberFormat(tag, {
            style: 'unit',
            unit,
            maximumFractionDigits: small ? 0 : 1,
        }).format(small ? Math.max(bytes / one, bytes ? 1 : 0) : bytes / one),
    );
}

export const moment = (value: string): string => {
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return value;
    return inLocale((tag) =>
        new Intl.DateTimeFormat(tag, { dateStyle: 'long', timeStyle: 'short' }).format(date),
    );
};

export const isBusy = (source: Source): boolean =>
    // Pausing stops the search for files, not the works that were added.
    ['importing', 'creating', 'taking_back', 'removing'].includes(source.activity.state) ||
    (source.enabled && ['scanning', 'analysing', 'grouping'].includes(source.activity.state));

export const isCopying = ({ copying }: Source): boolean => copying?.state === 'copying';

/** Whether a source is being removed, or was and stopped on the way. Nothing else can be done with it. */
export const isLeaving = ({ activity }: Source): boolean =>
    activity.state === 'removing' || activity.reason === 'removal_stopped';

/** Where the files are, as the person who set the site up named it. */
const placeName = (alias: string, folder: string | null): string =>
    folder ? `${alias}/${folder}` : alias;

/** How Google Drive is named as a server. */
const DRIVE = 'drive.google.com';

/** Where the files of a source are. */
export function placeSentence({ place, import: list, upload }: Source): string {
    if (list)
        return sprintf(
            /* translators: %s: name of a file. */
            __('A list of books: %s', 'free-library'),
            list.name,
        );
    if (upload) return __('Uploaded from a computer', 'free-library');
    if (!place) return __('Its settings cannot be read.', 'free-library');
    if ('alias' in place)
        return sprintf(
            /* translators: %s: folder on the server, such as books/fiction. */
            __('%s on this server', 'free-library'),
            placeName(place.alias, place.folder),
        );
    if ('bucket' in place)
        return place.folder
            ? sprintf(
                  /* translators: 1: folder, 2: name of an S3 bucket, 3: address of the storage. */
                  __('%1$s in the bucket %2$s on %3$s', 'free-library'),
                  place.folder,
                  place.bucket,
                  place.server,
              )
            : sprintf(
                  /* translators: 1: name of an S3 bucket, 2: address of the storage. */
                  __('The whole bucket %1$s on %2$s', 'free-library'),
                  place.bucket,
                  place.server,
              );
    if (place.server === DRIVE)
        return sprintf(
            /* translators: 1: folder, 2: email address of a Google account. */
            __('%1$s in the Google Drive of %2$s', 'free-library'),
            place.folder ?? '',
            place.account,
        );
    return place.folder
        ? sprintf(
              /* translators: 1: folder, 2: address of a server, 3: name of an account there. */
              __('%1$s on %2$s, as %3$s', 'free-library'),
              place.folder,
              place.server,
              place.account,
          )
        : sprintf(
              /* translators: 1: address of a server, 2: name of an account there. */
              __('All files on %1$s, as %2$s', 'free-library'),
              place.server,
              place.account,
          );
}

/** The server of a source that is not on this one. */
export const serverOf = ({ place }: Source): string | null =>
    place && 'server' in place ? place.server : null;

/** The account with which its server is read. */
export const accountOf = ({ place }: Source): string | null =>
    place && 'account' in place ? place.account : null;

/** The bucket that a source is in. */
export const bucketOf = ({ place }: Source): string | null =>
    place && 'bucket' in place ? place.bucket : null;

/**
 * The address to connect a source with again. A storage whose name begins like the bucket
 * would lose that part of its name, unless the bucket is in the path.
 */
export function addressOf(source: Source): string {
    const server = serverOf(source) ?? '';
    const bucket = bucketOf(source);
    return bucket && server.replace(/^https?:\/\//, '').startsWith(`${bucket}.`)
        ? `${server}/${bucket}`
        : server;
}

/** Why the files of a source cannot be reached. */
function awaySentence(source: Source): string {
    const server = serverOf(source);
    if (source.service === 'gdrive' && source.answer === 'refused')
        return sprintf(
            /* translators: %s: email address of a Google account. */
            __(
                'The Library cannot look into the Google Drive of %s. Connect that account again in the settings, then scan again.',
                'free-library',
            ),
            accountOf(source) ?? '',
        );
    if (server && source.answer === 'refused')
        return sprintf(
            /* translators: %s: address of a server. */
            __('%s no longer lets the Library in. Connect it again.', 'free-library'),
            server,
        );
    if (server && source.answer === 'locked' && source.service === 's3')
        return sprintf(
            /* translators: %s: address of S3 storage. */
            __('The Library can no longer read its key for %s. Connect it again.', 'free-library'),
            server,
        );
    if (server && source.answer === 'locked')
        return sprintf(
            /* translators: %s: address of a server. */
            __(
                'The Library can no longer read its password for %s. Connect it again.',
                'free-library',
            ),
            server,
        );
    if (server && source.answer === 'missing')
        return sprintf(
            /* translators: %s: address of a server. */
            __(
                'The folder is no longer on %s. If it was moved back or shared again, scan again.',
                'free-library',
            ),
            server,
        );
    if (server)
        return sprintf(
            /* translators: %s: address of a server. */
            __('%s did not answer. Scan again when it can be reached.', 'free-library'),
            server,
        );
    return __(
        'The folder cannot be opened. Check that the disk is connected and that the web server may read it.',
        'free-library',
    );
}

/** How far a list of books has been read. */
function importSentence(
    { activity, proposals }: Source,
    { read, records, left_out: leftOut }: NonNullable<Source['import']>,
): string {
    if (activity.state === 'importing')
        return sprintf(
            /* translators: 1: number of works read, 2: number of all works. */
            __('Reading the list: %1$s of %2$s works.', 'free-library'),
            count(activity.found ?? read),
            count(records),
        );
    if (activity.state === 'failed' && read < records)
        return sprintf(
            /* translators: 1: number of works read, 2: number of all works. */
            __('Stopped after %1$s of %2$s works.', 'free-library'),
            count(read),
            count(records),
        );
    if (activity.state === 'failed')
        return proposals.withdrawing && !proposals.accepted
            ? __('Stopped before all works had been taken back.', 'free-library')
            : __('Stopped before all chosen works had arrived.', 'free-library');
    const all = sprintf(
        /* translators: %s: number of works. */
        _n('%s work was read.', '%s works were read.', read, 'free-library'),
        count(read),
    );
    return leftOut ? `${all} ${leftOutSentence(leftOut)}` : all;
}

export const leftOutSentence = (number: number): string =>
    sprintf(
        /* translators: %s: number of entries in a list of books. */
        _n(
            '%s entry has no title and is left out.',
            '%s entries have no title and are left out.',
            number,
            'free-library',
        ),
        count(number),
    );

/** The state of a source, as one or two sentences. */
const uploadSentence = ({ files, here }: NonNullable<Source['upload']>): string =>
    here?.files
        ? sprintf(
              /* translators: 1: number of files that have arrived, 2: number of all files. */
              __(
                  '%1$s of %2$s files have arrived. Go on with the upload, or use what is there.',
                  'free-library',
              ),
              count(here.files),
              count(files),
          )
        : __('No file has arrived yet.', 'free-library');

export function stateSentence(source: Source): string {
    const { activity, files, last_scan: lastScan } = source;
    if (source.upload?.open) return uploadSentence(source.upload);
    if (!source.reachable && !(serverOf(source) && isBusy(source))) return awaySentence(source);
    if (activity.state === 'creating')
        return sprintf(
            /* translators: %s: number of works. */
            __('Adding works: %s left.', 'free-library'),
            count(activity.found ?? 0),
        );
    if (activity.state === 'taking_back')
        return sprintf(
            /* translators: %s: number of works. */
            __('Taking works back: %s left.', 'free-library'),
            count(activity.found ?? 0),
        );
    if (source.import) return importSentence(source, source.import);
    if (!source.enabled)
        return activity.state === 'failed'
            ? __(
                  'Paused, with works still on their way. Resume to carry on with them.',
                  'free-library',
              )
            : __('Paused. New files are not looked for.', 'free-library');
    if (activity.state === 'scanning')
        return activity.found
            ? sprintf(
                  /* translators: %s: number of files found so far. */
                  __('Looking for files: %s so far.', 'free-library'),
                  count(activity.found),
              )
            : __('Looking for files…', 'free-library');
    if (activity.state === 'analysing') {
        const total = files.waiting + files.analysed + files.unsupported + files.failed;
        return sprintf(
            /* translators: 1: number of files read, 2: number of all files. */
            __('Reading files: %1$s of %2$s.', 'free-library'),
            count(total - files.waiting),
            count(total),
        );
    }
    if (activity.state === 'grouping')
        return __('All files are read. Sorting them into works…', 'free-library');
    if (activity.state === 'failed' && source.proposals.accepted && !files.waiting)
        return sprintf(
            /* translators: %s: number of works. */
            _n(
                'Stopped with %s work still to add. Scan again to carry on.',
                'Stopped with %s works still to add. Scan again to carry on.',
                source.proposals.accepted,
                'free-library',
            ),
            count(source.proposals.accepted),
        );
    if (activity.state === 'failed' && source.proposals.withdrawing && !files.waiting)
        return sprintf(
            /* translators: %s: number of works. */
            _n(
                'Stopped with %s work still to take back. Scan again to carry on.',
                'Stopped with %s works still to take back. Scan again to carry on.',
                source.proposals.withdrawing,
                'free-library',
            ),
            count(source.proposals.withdrawing),
        );
    if (activity.state === 'failed')
        return activity.reason === 'stalled' && files.waiting
            ? sprintf(
                  /* translators: %s: number of files still to be read. */
                  _n(
                      'Stopped with %s file still to read. Scan again to carry on.',
                      'Stopped with %s files still to read. Scan again to carry on.',
                      files.waiting,
                      'free-library',
                  ),
                  count(files.waiting),
              )
            : __(
                  'The last scan ended before it had finished. If nobody stopped it, look in the error log of the site.',
                  'free-library',
              );
    if (!lastScan) return __('Not scanned yet.', 'free-library');
    const scanned = sprintf(
        /* translators: 1: date and time, 2: number of files. */
        _n(
            'Last scanned on %1$s: %2$s file.',
            'Last scanned on %1$s: %2$s files.',
            lastScan.files,
            'free-library',
        ),
        moment(lastScan.finished_at),
        count(lastScan.files),
    );
    const problems = lastScan.problems + files.failed;
    if (!problems) return scanned;
    return `${scanned} ${sprintf(
        /* translators: %s: number of files. */
        _n('%s could not be read.', '%s could not be read.', problems, 'free-library'),
        count(problems),
    )}`;
}

/** What the scans of a source found, once it is at rest. */
export function foundSentence(source: Source): string {
    if (isBusy(source)) return '';
    const {
        new_work: fresh,
        new_version: versions,
        known_work: known,
        other_format: other,
    } = source.proposals;
    const copies = source.proposals.duplicate_file;
    const parts: string[] = [];
    if (fresh + versions)
        parts.push(
            sprintf(
                /* translators: %s: number of works. */
                _n('%s work to add', '%s works to add', fresh + versions, 'free-library'),
                count(fresh + versions),
            ),
        );
    if (known)
        parts.push(
            sprintf(
                /* translators: %s: number of works. */
                _n(
                    '%s that the Library may already have',
                    '%s that the Library may already have',
                    known,
                    'free-library',
                ),
                count(known),
            ),
        );
    if (other)
        parts.push(
            sprintf(
                /* translators: %s: number of works. */
                _n(
                    '%s in a format that the Library does not take',
                    '%s in formats that the Library does not take',
                    other,
                    'free-library',
                ),
                count(other),
            ),
        );
    if (copies)
        parts.push(
            sprintf(
                /* translators: %s: number of files. */
                _n('%s copy of another file', '%s copies of other files', copies, 'free-library'),
                count(copies),
            ),
        );
    if (!parts.length) return '';
    const list = inLocale((tag) =>
        new Intl.ListFormat(tag, { style: 'long', type: 'conjunction' }).format(parts),
    );
    /* translators: %s: a list such as "1,288 works to add and 9 copies of other files". */
    return sprintf(__('Found: %s.', 'free-library'), list);
}

/** How many works in the Library have lost their file in this source, or have a changed one. */
export function linksSentence({ links: { gone, changed } }: Source): string {
    const parts: string[] = [];
    if (gone)
        parts.push(
            sprintf(
                /* translators: %s: number of files. */
                _n(
                    '%s file that the Library uses is gone.',
                    '%s files that the Library uses are gone.',
                    gone,
                    'free-library',
                ),
                count(gone),
            ),
        );
    if (changed)
        parts.push(
            sprintf(
                /* translators: %s: number of files. */
                _n(
                    '%s file that the Library uses has changed and waits to be accepted.',
                    '%s files that the Library uses have changed and wait to be accepted.',
                    changed,
                    'free-library',
                ),
                count(changed),
            ),
        );
    return parts.join(' ');
}

/** How many items lost a file when a source was removed. */
export const withoutSourceSentence = (items: number): string =>
    items
        ? sprintf(
              /* translators: %s: number of items. */
              _n(
                  '%s item in the Library lost a file when its source was removed.',
                  '%s items in the Library lost a file when their source was removed.',
                  items,
                  'free-library',
              ),
              count(items),
          )
        : '';

/** Many files are missing at once. That is a disk or a folder more often than a decision. */
/** How far the files are on their way into the Library, or an empty text. */
export function copyingSentence({ copying }: Source): string {
    if (!copying) return '';
    const { state, files, reason } = copying;
    if (state === 'copying')
        return files
            ? sprintf(
                  /* translators: %s: number of files. */
                  _n(
                      'Copying files into the Library, %s to go.',
                      'Copying files into the Library, %s to go.',
                      files,
                      'free-library',
                  ),
                  count(files),
              )
            : __('Copying files into the Library…', 'free-library');
    const left = sprintf(
        /* translators: %s: number of files. */
        _n(
            '%s file was not copied into the Library.',
            '%s files were not copied into the Library.',
            files,
            'free-library',
        ),
        count(files),
    );
    return reason ? `${left} ${reason}` : left;
}

export const unseenSentence = (unseen: number): string =>
    sprintf(
        /* translators: %s: number of files. */
        _n(
            'The last scan did not find %s file that was there before. If it was moved or a disk is not connected, put it back and scan again.',
            'The last scan did not find %s files that were there before. If they were moved or a disk is not connected, put them back and scan again.',
            unseen,
            'free-library',
        ),
        count(unseen),
    );

/** What happened to the file of a work, and what can be done about it. */
export function trouble({ state, doubt }: LinkedFile): string {
    if (state === 'gone')
        return __(
            'The file is gone. Put it back and scan again, or remove the file from the item.',
            'free-library',
        );
    if (doubt === 'broken')
        return __(
            'The file has changed and cannot be opened. If it was still being copied, scan again once the copy is complete.',
            'free-library',
        );
    if (doubt === 'format')
        return __(
            'The file has changed and is of another kind now. Check that it is still the same book before you accept it.',
            'free-library',
        );
    if (doubt === 'identifiers')
        return __(
            'The file has changed and names another ISBN or DOI than the item. Check that it is still the same book before you accept it.',
            'free-library',
        );
    return __(
        'The file has changed since it was added. Nobody can read it here until the new one is accepted.',
        'free-library',
    );
}

/** What is left to do when a Nextcloud did not take back an app password. */
export const passwordLeft = (server: string): string =>
    sprintf(
        /* translators: %s: address of a Nextcloud. */
        __(
            '%s did not confirm that the app password is withdrawn. Delete it there, in the security settings of the account.',
            'free-library',
        ),
        server,
    );

/** Why a folder cannot be added. */
export function blockedSentence({ reason, label }: Blocked): string {
    if (reason === 'nextcloud_data')
        return __('Belongs to Nextcloud, which has to be asked for its files.', 'free-library');
    if (reason === 'uploads') return __('The Library keeps its own uploads here.', 'free-library');
    if (!label) return __('Already part of another source.', 'free-library');
    if (reason === 'is_source')
        return sprintf(
            /* translators: %s: name of a source. */
            __('Already added as %s.', 'free-library'),
            label,
        );
    if (reason === 'contains_source')
        return sprintf(
            /* translators: %s: name of a source. */
            __('Contains %s, which is a source already.', 'free-library'),
            label,
        );
    return sprintf(
        /* translators: %s: name of a source. */
        __('Already read as part of %s.', 'free-library'),
        label,
    );
}

/** Why a folder that wp-config.php names is not offered. */
export function refusedSentence(alias: string, reason: string): string {
    if (reason === 'invalid_roots')
        return __('CARLINA_LIBRARY_SOURCE_ROOTS has to be a list of folders.', 'free-library');
    const why: Record<string, string> = {
        invalid_alias: __(
            'its name may hold only small letters, digits, hyphens and underscores',
            'free-library',
        ),
        invalid_path: __('its path is not a full path', 'free-library'),
        root_unavailable: __('it does not exist or cannot be opened', 'free-library'),
        nextcloud_data_directory: __('it belongs to Nextcloud', 'free-library'),
    };
    return sprintf(
        /* translators: 1: name of a folder in wp-config.php, 2: the reason. */
        __('%1$s is left out: %2$s.', 'free-library'),
        alias,
        why[reason] ?? __('it overlaps another folder or a folder of the site', 'free-library'),
    );
}

export function errorSentence(error: unknown): string {
    const { code, message } = (error ?? {}) as Partial<SourcesError>;
    if (code === 'offline')
        return __('The site did not answer. Check the connection and try again.', 'free-library');
    return message || __('Something went wrong. Try again.', 'free-library');
}
