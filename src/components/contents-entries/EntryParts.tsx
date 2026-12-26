import { __, sprintf } from '@wordpress/i18n';
import { Link } from 'react-router-dom';
import { contributorRoleLabel } from '../../utils/contributorRoles';
import { itemPath, slugSegment } from '../../utils/itemPath';
import { HighlightedText } from '../../utils/searchText';
import { getItemLanguageLabel } from '../item-view/languagePresentation';
import type { ContentsEntry, EntryCredit, EntryItem } from './records';

const linkClass =
    'rounded-sm underline-offset-2 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500';

/** The title opens the reader at the entry, or the volume for those who cannot read it here. */
export const EntryTitle = ({ entry, terms = [] }: { entry: ContentsEntry; terms?: string[] }) => {
    const to = entry.readerPath || itemPath(entry.item.slug);
    const label = <HighlightedText text={entry.label} terms={terms} />;
    return to ? (
        <Link to={to} className={`${linkClass} font-semibold fl-text-link`}>
            {label}
        </Link>
    ) : (
        <span className="font-semibold fl-text-text">{label}</span>
    );
};

export const VolumeTitle = ({ item, terms = [] }: { item: EntryItem; terms?: string[] }) => {
    const to = itemPath(item.slug);
    const title = <HighlightedText text={item.title} terms={terms} />;
    return to ? (
        <Link to={to} className={`${linkClass} fl-text-text`}>
            {title}
        </Link>
    ) : (
        <span className="fl-text-text">{title}</span>
    );
};

export const EntryPage = ({ page }: { page: string }) =>
    page ? (
        <span className="shrink-0 whitespace-nowrap text-sm tabular-nums fl-text-muted">
            {sprintf(
                /* translators: %s: page number or printed page label, abbreviated as in a book's contents. */
                __('p. %s', 'free-library'),
                page,
            )}
        </span>
    ) : null;

/** The same work in other volumes. A language is only said where it is another one. */
export const AlsoIn = ({ entry }: { entry: ContentsEntry }) =>
    entry.alsoIn.length > 0 ? (
        <p className="m-0 mt-1 text-sm fl-text-muted">
            {__('Also in:', 'free-library')}{' '}
            {entry.alsoIn.map((place, index) => {
                const to = place.readerPath || itemPath(place.item.slug);
                const { language, date } = place.item;
                const facts = [
                    date,
                    language && language !== entry.item.language && getItemLanguageLabel(language),
                ].filter(Boolean);
                return (
                    <span key={place.key}>
                        {index > 0 && '; '}
                        {to ? (
                            <Link to={to} className={`${linkClass} fl-text-text`}>
                                {place.item.title}
                            </Link>
                        ) : (
                            place.item.title
                        )}
                        {facts.length > 0 && ` (${facts.join(', ')})`}
                    </span>
                );
            })}
        </p>
    ) : null;

/** Asking again would be refused again: only a reload helps. */
export const SignInChanged = () => (
    <p role="alert" className="mb-0 mt-3 text-sm fl-text-muted">
        {__('Your sign-in changed. Reload this page to load results.', 'free-library')}
    </p>
);

export const Credits = ({
    credits,
    terms = [],
    plain = false,
}: {
    credits: readonly EntryCredit[];
    terms?: string[];
    /** Names without links, where following one would lose what somebody is doing. */
    plain?: boolean;
}) => (
    <>
        {credits.map((credit, index) => {
            const name = <HighlightedText text={credit.name} terms={terms} />;
            return (
                <span key={`${credit.personId}-${credit.name}-${credit.role}`}>
                    {index > 0 && '; '}
                    {credit.personSlug && !plain ? (
                        <Link
                            to={`/author/${slugSegment(credit.personSlug)}`}
                            className={`${linkClass} fl-text-text`}
                        >
                            {name}
                        </Link>
                    ) : (
                        name
                    )}
                    {credit.role &&
                        credit.role !== 'author' &&
                        ` (${contributorRoleLabel(credit.role)})`}
                </span>
            );
        })}
    </>
);
