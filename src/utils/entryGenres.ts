import { _x } from '@wordpress/i18n';

/** What an entry of a contents list can be, in the order in which an editor meets them. */
export const ENTRY_GENRES = [
    'paper',
    'address',
    'sermon',
    'report',
    'article',
    'editorial',
    'review',
    'poem',
    'section',
    'other',
] as const;
export type EntryGenre = (typeof ENTRY_GENRES)[number];

export const isEntryGenre = (value: unknown): value is EntryGenre =>
    ENTRY_GENRES.some((genre) => genre === value);

export const entryGenreLabel = (genre: EntryGenre): string => {
    switch (genre) {
        case 'paper':
            return _x('Paper', 'kind of contents entry', 'free-library');
        case 'address':
            return _x('Address', 'kind of contents entry: a speech', 'free-library');
        case 'sermon':
            return _x('Sermon', 'kind of contents entry', 'free-library');
        case 'report':
            return _x('Report', 'kind of contents entry', 'free-library');
        case 'article':
            return _x('Article', 'kind of contents entry', 'free-library');
        case 'editorial':
            return _x('Editorial', 'kind of contents entry', 'free-library');
        case 'review':
            return _x('Review', 'kind of contents entry: of a book', 'free-library');
        case 'poem':
            return _x('Poem or hymn', 'kind of contents entry', 'free-library');
        case 'section':
            return _x('Section', 'kind of contents entry: a heading', 'free-library');
        case 'other':
            return _x('Something else', 'kind of contents entry', 'free-library');
    }
};

/** For readers: a heading or something else is not worth a word. */
export const readerGenreLabel = (genre: EntryGenre | ''): string =>
    genre === '' || genre === 'section' || genre === 'other' ? '' : entryGenreLabel(genre);
