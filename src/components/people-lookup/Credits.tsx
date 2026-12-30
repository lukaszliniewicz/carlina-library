/** Who made a photograph, who wrote a text, and under which licence. Both licences ask for these lines (ADR-0228). */
import { createInterpolateElement } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { BioCredit, PhotoCredit } from './people';

const Out = ({ to, children }: { to: string; children?: string }) =>
    to ? (
        <a href={to} target="_blank" rel="noopener noreferrer" className="fl-text-link underline">
            {children}
        </a>
    ) : (
        <>{children}</>
    );

const photoSentence = (credit: PhotoCredit): string =>
    sprintf(
        /* translators: 1: who made the photograph, 2: name of a licence, such as "CC BY-SA 4.0". Keep the tags. */
        __('Photograph: <page>%1$s</page>, <licence>%2$s</licence>', 'free-library'),
        plain(credit.by || 'Wikimedia Commons'),
        plain(credit.licence),
    );

/** The same without links, for a small picture that leads to the page with the links. */
export const photoCreditWords = (credit: PhotoCredit): string =>
    photoSentence(credit).replace(/<\/?(?:page|licence)>/g, '');

export const PhotoCreditLine = ({ credit }: { credit: PhotoCredit }) => (
    <p className="mb-0 mt-2 break-words text-xs fl-text-muted">
        {createInterpolateElement(photoSentence(credit), {
            page: <Out to={credit.page} />,
            licence: <Out to={credit.licence_url} />,
        })}
    </p>
);

export const BioCreditLine = ({ credit }: { credit: BioCredit }) => {
    const title = plain(credit.title);
    const licence = plain(credit.licence);
    return (
        <p className="mb-0 mt-3 text-xs fl-text-muted">
            {createInterpolateElement(
                credit.changed
                    ? sprintf(
                          /* translators: 1: title of an article, 2: name of a licence. Keep the tags. */
                          __(
                              'Based on the article <page>%1$s</page> in Wikipedia, <licence>%2$s</licence>',
                              'free-library',
                          ),
                          title,
                          licence,
                      )
                    : sprintf(
                          /* translators: 1: title of an article, 2: name of a licence. Keep the tags. */
                          __(
                              'From the article <page>%1$s</page> in Wikipedia, <licence>%2$s</licence>',
                              'free-library',
                          ),
                          title,
                          licence,
                      ),
                { page: <Out to={credit.page} />, licence: <Out to={credit.licence_url} /> },
            )}
        </p>
    );
};

/** Names go into a sentence with tags of its own, so they bring none. */
function plain(value: string): string {
    return value.replace(/[<>]/g, '');
}
