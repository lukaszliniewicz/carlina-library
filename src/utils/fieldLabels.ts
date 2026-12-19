import { __, _x } from '@wordpress/i18n';

/**
 * Reader-facing labels for the seeded item-type fields and structure headings.
 *
 * These labels are site data stored in each type term's `type_config`, seeded
 * in English by the migration. The reader maps a stored label that still
 * matches its exact seed to a translated literal; a label an editor renamed is
 * shown exactly as the editor wrote it. Editing screens never use this map.
 */
const seededLabels: Record<string, () => string> = {
    ISBN: () =>
        /* translators: Item detail label: International Standard Book Number. */
        __('ISBN', 'free-library'),
    Publisher: () =>
        /* translators: Item detail label: publisher. */
        __('Publisher', 'free-library'),
    'Publication Date': () =>
        /* translators: Item detail label: publication date. */
        __('Publication Date', 'free-library'),
    Pages: () =>
        /* translators: Item detail label: number of pages. */
        __('Pages', 'free-library'),
    Edition: () =>
        /* translators: Item detail label: edition. */
        __('Edition', 'free-library'),
    'Place of Publication': () =>
        /* translators: Item detail label: place of publication. */
        __('Place of Publication', 'free-library'),
    'Journal Name': () =>
        /* translators: Item detail label: journal name. */
        __('Journal Name', 'free-library'),
    DOI: () =>
        /* translators: Item detail label: digital object identifier. */
        __('DOI', 'free-library'),
    Volume: () =>
        /* translators: Item detail label: volume. */
        __('Volume', 'free-library'),
    Issue: () =>
        /* translators: Item detail and section label: issue. */
        __('Issue', 'free-library'),
    'Page Range': () =>
        /* translators: Item detail label: page range. */
        __('Page Range', 'free-library'),
    Date: () =>
        /* translators: Item detail label: date. */
        __('Date', 'free-library'),
    'Start Date': () =>
        /* translators: Item detail label: course start date. */
        __('Start Date', 'free-library'),
    'End Date': () =>
        /* translators: Item detail label: course end date. */
        __('End Date', 'free-library'),
    'Session Date': () =>
        /* translators: Item detail label: session date. */
        __('Session Date', 'free-library'),
    ISSN: () =>
        /* translators: Item detail label: International Standard Serial Number. */
        __('ISSN', 'free-library'),
    'Vol.': () =>
        /* translators: Item detail label: abbreviated volume. */
        __('Vol.', 'free-library'),
    'No.': () =>
        /* translators: Item detail label: abbreviated issue number. */
        __('No.', 'free-library'),
    'Production Company': () =>
        /* translators: Item detail label: production company. */
        __('Production Company', 'free-library'),
    'Release Date': () =>
        /* translators: Item detail label: release date. */
        __('Release Date', 'free-library'),
    Duration: () =>
        /* translators: Item detail label: duration. */
        __('Duration', 'free-library'),
    'Organizer/Host': () =>
        /* translators: Item detail label: event organizer or host. */
        __('Organizer/Host', 'free-library'),
    'Event Date': () =>
        /* translators: Item detail label: event date. */
        __('Event Date', 'free-library'),
    'Conference Name': () =>
        /* translators: Item detail label: conference name. */
        __('Conference Name', 'free-library'),
    Location: () =>
        /* translators: Item detail label: where an event or course takes place. */
        _x('Location', 'venue of an event or course', 'free-library'),
    Session: () =>
        /* translators: Section label: session group. */
        __('Session', 'free-library'),
    Curriculum: () =>
        /* translators: Section label: course curriculum. */
        __('Curriculum', 'free-library'),
    'Course Materials': () =>
        /* translators: Section label: course materials. */
        __('Course Materials', 'free-library'),
    Recordings: () =>
        /* translators: Section label: session recordings. */
        __('Recordings', 'free-library'),
    Archives: () =>
        /* translators: Section label: periodical archives. */
        __('Archives', 'free-library'),
};

/**
 * One stored field or structure label in the reader's language.
 *
 * The stored label must match a seed exactly, after trimming only surrounding
 * whitespace; anything else is returned untouched.
 */
export function fieldLabel(stored: string): string {
    const key = stored.trim();
    const label = Object.hasOwn(seededLabels, key) ? seededLabels[key] : undefined;
    return label ? label() : stored;
}
