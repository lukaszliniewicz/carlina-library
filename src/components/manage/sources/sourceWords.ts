/** What the Sources tab says about a source, a folder and a refusal. */
import { __, _n, sprintf } from '@wordpress/i18n';
import type { Blocked, Source, SourcesError } from './sourcesClient';

const locale = () =>
    (typeof document === 'undefined' ? '' : document.documentElement.lang) || undefined;

function inLocale<T>(format: (tag: string | undefined) => T): T {
    try {
        return format(locale());
    } catch {
        // A page language may carry a subtag that Intl refuses.
        return format(undefined);
    }
}

export const count = (value: number): string =>
    inLocale((tag) => new Intl.NumberFormat(tag).format(value));

const moment = (value: string): string => {
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return value;
    return inLocale((tag) =>
        new Intl.DateTimeFormat(tag, { dateStyle: 'long', timeStyle: 'short' }).format(date),
    );
};

export const isBusy = (source: Source): boolean =>
    source.enabled &&
    (source.activity.state === 'scanning' || source.activity.state === 'analysing');

/** Where the files are, as the person who set the site up named it. */
export const placeName = (alias: string, folder: string | null): string =>
    folder ? `${alias}/${folder}` : alias;

/** The state of a source, as one or two sentences. */
export function stateSentence(source: Source): string {
    const { activity, files, last_scan: lastScan } = source;
    if (!source.reachable)
        return __(
            'The folder cannot be opened. Check that the disk is connected and that the web server may read it.',
            'free-library',
        );
    if (!source.enabled) return __('Paused. New files are not looked for.', 'free-library');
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
    if (activity.state === 'failed')
        return activity.reason === 'stalled'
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
                  'The last scan did not finish. Scan again, and if it stops once more, look in the error log of the site.',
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

/** Why a folder cannot be added. */
export function blockedSentence({ reason, label }: Blocked): string {
    if (reason === 'nextcloud_data')
        return __('Belongs to Nextcloud, which has to be asked for its files.', 'free-library');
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
