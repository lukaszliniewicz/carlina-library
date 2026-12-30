/** What the Files tab says about a file, a list and a look. */
import { __, _n, _x, sprintf } from '@wordpress/i18n';
import { count, inLocale, moment } from '../sources/sourceWords';
import type { FileList, FilesSummary, FileUse, Kept, Place, Sort, StoredFile } from './filesClient';

export const placeLabel = (place: Place): string =>
    ({
        server_public: __('On the server, open folder', 'free-library'),
        server_private: __('On the server, private folder', 'free-library'),
        google_drive: __('Google Drive', 'free-library'),
        bucket: __('S3 bucket', 'free-library'),
        nextcloud: __('Nextcloud', 'free-library'),
        media_library: __('Media library of the site', 'free-library'),
    })[place];

export const listLabel = (list: FileList): string =>
    ({
        all: __('All files', 'free-library'),
        used: _x('Used', 'files that something in the Library uses', 'free-library'),
        unused: _x('Not used', 'files that nothing in the Library uses', 'free-library'),
        trash: __('In the trash', 'free-library'),
        missing: _x('Missing', 'files that are no longer where they should be', 'free-library'),
        working: __('Working files', 'free-library'),
        aside: _x(
            'Off the list',
            'files that were taken off the list of unused files',
            'free-library',
        ),
        deleted: _x('Deleted', 'files', 'free-library'),
    })[list];

/** One sentence on what a list holds. The list of all files needs none. */
export const listSentence = (list: FileList): string =>
    ({
        all: '',
        used: __(
            'An item, an author or a course needs these files, or they are kept to go back to.',
            'free-library',
        ),
        unused: __(
            'Nothing in the Library uses these files. They stay until somebody deletes them.',
            'free-library',
        ),
        trash: __(
            'These files were removed from an item. When their time in the trash is over, they can be deleted here.',
            'free-library',
        ),
        missing: __(
            'Something in the Library uses these files, and they are no longer where they were.',
            'free-library',
        ),
        working: __(
            'The Library makes these files for its own use and clears them up by itself.',
            'free-library',
        ),
        aside: __(
            'Nothing in the Library uses these files in Google Drive, and somebody took them off the list. They stay where they are.',
            'free-library',
        ),
        deleted: __(
            'Files that were deleted here in the last 90 days. Those from Google Drive stay in the bin there for 30 days.',
            'free-library',
        ),
    })[list];

export const emptySentence = (list: FileList): string =>
    ({
        all: __('No files.', 'free-library'),
        used: __('No file is used.', 'free-library'),
        unused: __('Every file is used.', 'free-library'),
        trash: __('The trash is empty.', 'free-library'),
        missing: __('No file is missing.', 'free-library'),
        working: __('No working files.', 'free-library'),
        aside: __('No file was taken off the list.', 'free-library'),
        deleted: __('No file was deleted in the last 90 days.', 'free-library'),
    })[list];

export const sortLabel = (sort: Sort): string =>
    ({
        size: __('Largest first', 'free-library'),
        date: __('Newest first', 'free-library'),
        name: __('By name', 'free-library'),
    })[sort];

export const filesNumber = (files: number): string =>
    sprintf(
        /* translators: %s: number of files. */
        _n('%s file', '%s files', files, 'free-library'),
        count(files),
    );

export const day = (value: string): string => {
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return value;
    return inLocale((tag) => new Intl.DateTimeFormat(tag, { dateStyle: 'medium' }).format(date));
};

/** When the files were last looked through, or how far the look is. */
export function lookSentence({
    state,
    finished_at: finished,
    files,
}: FilesSummary['look']): string {
    if (state === 'looking')
        return files
            ? sprintf(
                  /* translators: %s: number of files. */
                  __('Looking through the files: %s so far.', 'free-library'),
                  count(files),
              )
            : __('Looking through the files…', 'free-library');
    if (state === 'never' || !finished)
        return __('The files have not been looked through yet.', 'free-library');
    return sprintf(
        /* translators: %s: date and time. */
        __('Looked through on %s. This happens every day.', 'free-library'),
        moment(finished),
    );
}

/** What a file is for, after the title of what uses it. An item's own file needs no word. */
export function roleLabel(role: FileUse['role']): string {
    switch (role) {
        case 'cover':
            return _x('cover', 'what a file is for', 'free-library');
        case 'photo':
            return _x('photo', 'what a file is for', 'free-library');
        case 'subtitle_archive':
            return _x('subtitles kept', 'what a file is for', 'free-library');
        case 'earlier_cover':
            return _x('earlier cover', 'what a file is for', 'free-library');
        case 'original':
            return _x('replaced by a converted file', 'what a file is for', 'free-library');
        case 'trash':
            return _x('in the trash', 'what a file is for', 'free-library');
        case 'leaving':
            return _x('removed', 'what a file is for', 'free-library');
        case 'upload':
            return _x('uploaded and never saved', 'what a file is for', 'free-library');
        case 'other':
            return _x('mentioned', 'what a file is for', 'free-library');
        default:
            return '';
    }
}

/** What uses a file, when it has no title to show. */
export const ownerLabel = (owner: FileUse['owner']): string =>
    ({
        item: __('An item without a title', 'free-library'),
        author: __('An author', 'free-library'),
        course: __('A course', 'free-library'),
        library: __('The Library', 'free-library'),
    })[owner];

/** Why a file is not simply there and used, or nothing. */
export function stateNote({ state, moving }: StoredFile): string {
    if (moving) return __('This file is being moved.', 'free-library');
    if (state === 'going' || state === 'leaving')
        return __('This file is being deleted.', 'free-library');
    if (state === 'missing') return __('This file is gone.', 'free-library');
    if (state === 'binned')
        return __('This file is in the bin of Google Drive, which empties itself.', 'free-library');
    return '';
}

/** What stands in the place of a file's uses when it has none. */
export function unusedNote({ standing, uses }: StoredFile): string {
    if (uses.length > 0) return '';
    if (standing === 'new') return __('Too new to say whether it is used.', 'free-library');
    return standing === 'unused' ? __('Nothing uses it.', 'free-library') : '';
}

/** When and by whom a file was deleted, or nothing. */
export function deletedNote({ deleted_at: at, deleted_by: by }: StoredFile): string {
    if (!at) return '';
    return by
        ? sprintf(
              /* translators: 1: date, 2: name of a person. */
              __('Deleted on %1$s by %2$s.', 'free-library'),
              day(at),
              by,
          )
        : sprintf(
              /* translators: %s: date. */
              __('Deleted on %s.', 'free-library'),
              day(at),
          );
}

/** How far a deletion is, or how it ended. */
export function deletionSentence({ state, files, deleted }: FilesSummary['deletion']): string {
    if (state === 'searching')
        return sprintf(
            /* translators: %s: number of files. */
            _n(
                'Looking whether anything uses the file: %s to delete.',
                'Looking whether anything uses the files: %s to delete.',
                files,
                'free-library',
            ),
            count(files),
        );
    if (state === 'deleting')
        return sprintf(
            /* translators: %s: number of files. */
            __('Deleting files, %s to go.', 'free-library'),
            count(files),
        );
    return deleted
        ? sprintf(
              /* translators: %s: number of files. */
              _n('%s file was deleted.', '%s files were deleted.', deleted, 'free-library'),
              count(deleted),
          )
        : '';
}

/** How far the moving of files is, or how it ended. */
export function movingSentence({ state, to, files, moved }: FilesSummary['moving']): string {
    if (state === 'moving') {
        const sentence = {
            /* translators: %s: number of files. */
            server: __('Moving files to this server, %s to go.', 'free-library'),
            /* translators: %s: number of files. */
            google_drive: __('Moving files to Google Drive, %s to go.', 'free-library'),
            /* translators: %s: number of files. */
            bucket: __('Moving files to the S3 bucket, %s to go.', 'free-library'),
            /* translators: %s: number of files. */
            nextcloud: __('Moving files to the Nextcloud, %s to go.', 'free-library'),
        }[to ?? 'server'];
        return sprintf(sentence, count(files));
    }
    return moved
        ? sprintf(
              /* translators: %s: number of files. */
              _n(
                  '%s file was moved. The original is under “Not used”.',
                  '%s files were moved. The originals are under “Not used”.',
                  moved,
                  'free-library',
              ),
              count(moved),
          )
        : '';
}

/** What was not deleted or moved, and why. */
export const keptSentences = (kept: Kept): string[] =>
    kept.map(({ reason, files }) =>
        sprintf(
            /* translators: 1: number of files, 2: a sentence that says why they were not deleted or moved. */
            _n('%1$s file stayed. %2$s', '%1$s files stayed. %2$s', files, 'free-library'),
            count(files),
            reason,
        ),
    );
