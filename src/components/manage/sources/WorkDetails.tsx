/** What is known of a work besides its title and its main people, in one line. */
import { __, sprintf } from '@wordpress/i18n';

export interface Details {
    /** People besides those already named, such as "Translated by Jane Roe". */
    credits?: string[];
    isbn?: string | null;
    doi?: string | null;
    publisher?: string | null;
    place?: string | null;
    edition?: string | null;
    series?: string | null;
    series_index?: string | null;
    container?: string | null;
    volume?: string | null;
    issue?: string | null;
    pages?: string | null;
    tags?: string[];
}

const joined = (parts: (string | null | undefined)[], by = ', ') => parts.filter(Boolean).join(by);

/** Each detail as it is shown, without those that nothing is known of. */
export function detailParts(work: Details): string[] {
    const number = joined([work.volume, work.issue], '/');
    return [
        ...(work.credits ?? []),
        work.container
            ? sprintf(
                  /* translators: %s: a journal or a book, with volume and pages, such as "Nature 12/3, 45-67". */
                  __('In %s', 'free-library'),
                  joined([joined([work.container, number], ' '), work.pages]),
              )
            : work.pages
              ? sprintf(
                    /* translators: %s: pages of a book, such as "310" or "xii, 310". */
                    __('Pages: %s', 'free-library'),
                    work.pages,
                )
              : '',
        joined([work.series, work.series && work.series_index]),
        joined([work.publisher, work.place]),
        work.edition
            ? sprintf(
                  /* translators: %s: edition of a book, such as "2nd". */
                  __('Edition: %s', 'free-library'),
                  work.edition,
              )
            : '',
        work.isbn ? `ISBN ${work.isbn}` : '',
        work.doi ? `DOI ${work.doi}` : '',
        work.tags?.length
            ? sprintf(
                  /* translators: %s: tags, with commas between them. */
                  __('Tags: %s', 'free-library'),
                  work.tags.join(', '),
              )
            : '',
    ].filter(Boolean);
}

export function WorkDetails({ work }: { work: Details }) {
    const parts = detailParts(work);
    if (!parts.length) return null;
    return (
        <p className="m-0 mt-0.5 flex flex-wrap gap-x-4 break-words fl-text-muted">
            {parts.map((part, index) => (
                // Two parts may read the same: a series named after its publisher.
                <span key={`${index} ${part}`} dir="auto" className="min-w-0 break-words">
                    {part}
                </span>
            ))}
        </p>
    );
}
