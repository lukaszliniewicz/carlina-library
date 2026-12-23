/** What the import of a list of books calls the columns, encodings and separators of a file. */
import { __ } from '@wordpress/i18n';
import type { ImportField } from './sourcesClient';

export const fieldLabel = (field: ImportField): string =>
    ({
        title: __('Title', 'free-library'),
        subtitle: __('Subtitle', 'free-library'),
        authors: __('Author', 'free-library'),
        editors: __('Editor', 'free-library'),
        translators: __('Translator', 'free-library'),
        contributors: __('Another contributor', 'free-library'),
        published: __('Year or date', 'free-library'),
        publisher: __('Publisher', 'free-library'),
        place: __('Place of publication', 'free-library'),
        edition: __('Edition', 'free-library'),
        publication: __('Publisher, year and binding in one', 'free-library'),
        series: __('Series', 'free-library'),
        series_index: __('Number in the series', 'free-library'),
        container: __('Journal, or the book it is in', 'free-library'),
        volume: __('Volume', 'free-library'),
        issue: __('Issue', 'free-library'),
        pages: __('Pages', 'free-library'),
        language: __('Language', 'free-library'),
        isbn: __('ISBN', 'free-library'),
        doi: __('DOI', 'free-library'),
        type: __('Kind of work', 'free-library'),
        tags: __('Tags', 'free-library'),
        description: __('Description', 'free-library'),
        personal: __('Personal, not read', 'free-library'),
        nothing: __('Not used', 'free-library'),
    })[field];

export const DELIMITERS = [',', ';', '\t', '|'] as const;
export const delimiterLabel = (delimiter: string): string =>
    ({
        ',': __('Comma', 'free-library'),
        ';': __('Semicolon', 'free-library'),
        '\t': __('Tab', 'free-library'),
        '|': __('Vertical bar', 'free-library'),
    })[delimiter] ?? delimiter;

export const ENCODINGS = ['utf-8', 'windows-1252', 'windows-1250', 'utf-16le', 'utf-16be'] as const;
export const encodingLabel = (encoding: string): string =>
    ({
        'utf-8': 'Unicode (UTF-8)',
        'windows-1252': __('Western European (Windows-1252)', 'free-library'),
        'windows-1250': __('Central European (Windows-1250)', 'free-library'),
        'utf-16le': 'Unicode (UTF-16)',
        'utf-16be': 'Unicode (UTF-16 BE)',
    })[encoding] ?? encoding;
