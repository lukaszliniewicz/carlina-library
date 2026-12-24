/** What the Files tab says about a file, a list and a look. */
import { __, _n, _x, sprintf } from '@wordpress/i18n';
import { count, inLocale, moment } from '../sources/sourceWords';
import type {
    FileList,
    FilesSummary,
    FileUse,
    Place,
    Sort,
    Storage,
    StoredFile,
} from './filesClient';

export const placeLabel = (place: Place): string =>
    ({
        server_public: __('On the server, open folder', 'free-library'),
        server_private: __('On the server, private folder', 'free-library'),
        google_drive: __('Google Drive', 'free-library'),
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
            'Nothing in the Library uses these files. The Library does not delete them by itself.',
            'free-library',
        ),
        trash: __(
            'These files were removed from an item. The Library keeps them and does not delete them by itself.',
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
    })[list];

export const emptySentence = (list: FileList): string =>
    ({
        all: __('No files.', 'free-library'),
        used: __('No file is used.', 'free-library'),
        unused: __('Every file is used.', 'free-library'),
        trash: __('The trash is empty.', 'free-library'),
        missing: __('No file is missing.', 'free-library'),
        working: __('No working files.', 'free-library'),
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

export const problemSentence = (storage: Storage): string =>
    ({
        server: __(
            'A folder on the server could not be read. Its files are shown as they were before; look in the error log of the site.',
            'free-library',
        ),
        google_drive: __(
            'Google Drive could not be read. Its files are shown as they were before; check the connection in the settings.',
            'free-library',
        ),
        media_library: __(
            'The media library of the site could not be read. Its files are shown as they were before.',
            'free-library',
        ),
    })[storage];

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
export function stateNote({ state, standing }: StoredFile): string {
    if (state === 'missing') return __('This file is gone.', 'free-library');
    if (state === 'binned')
        return __('This file is in the bin of Google Drive, which empties itself.', 'free-library');
    if (standing === 'new') return __('Too new to say whether it is used.', 'free-library');
    return '';
}
