/** One finding: the item or the people, what was found, and the way to where it is put right. */
import { __, sprintf } from '@wordpress/i18n';
import { Link } from 'react-router-dom';
import type { Check, ItemRow, PeopleRow } from './doctorClient';
import { findingNote, sameReason, sharedName, worksOf } from './doctorWords';

const NewTab = () => <span className="sr-only"> {__('(opens in a new tab)', 'free-library')}</span>;
const linkClass = 'font-bold fl-text-link';

/** Opened beside this page, so that the list stays while a person works through it. */
const Beside = ({
    to,
    className,
    children,
}: {
    to: string;
    className: string;
    children: string;
}) => (
    <a href={to} target="_blank" rel="noreferrer" className={className}>
        {children}
        <NewTab />
    </a>
);

export function ItemFinding({
    row,
    check,
    parentAddress,
}: {
    row: ItemRow;
    check: Check;
    /** The findings of one periodical only; null where that is what is shown. */
    parentAddress: ((id: number) => string) | null;
}) {
    const { item } = row;
    const title = item.title || __('Untitled', 'free-library');
    const note = findingNote(check, row);
    return (
        <li className="m-0 flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1 border-b py-3 fl-border-border">
            <div className="min-w-0 flex-1 basis-72 [overflow-wrap:anywhere]">
                {item.edit_url ? (
                    <Beside to={item.edit_url} className={linkClass}>
                        {title}
                    </Beside>
                ) : (
                    <span className="font-bold fl-text-text">{title}</span>
                )}
                <p className="m-0 mt-0.5 text-sm fl-text-muted">
                    {item.type_label}
                    {item.status !== 'publish' && (
                        <>
                            {item.type_label && ' · '}
                            {__('Draft', 'free-library')}
                        </>
                    )}
                    {item.parent && (
                        <>
                            {(item.type_label || item.status !== 'publish') && ' · '}
                            {parentAddress ? (
                                <Link
                                    to={parentAddress(item.parent.id)}
                                    className="fl-text-muted underline"
                                    title={sprintf(
                                        /* translators: %s: title of a periodical or another item with parts. */
                                        __('Look only at “%s”', 'free-library'),
                                        item.parent.title,
                                    )}
                                >
                                    {item.parent.title}
                                </Link>
                            ) : (
                                item.parent.title
                            )}
                        </>
                    )}
                </p>
                {note && <p className="m-0 mt-1 text-sm fl-text-text">{note}</p>}
            </div>
            {item.url && (
                <Beside to={item.url} className="text-sm fl-text-link">
                    {__('See it as readers do', 'free-library')}
                </Beside>
            )}
        </li>
    );
}

export function PeopleFinding({
    row,
    authorsAddress,
}: {
    row: PeopleRow;
    authorsAddress: (place: { q: string; merge?: string }) => string;
}) {
    const reason = sameReason(row);
    const several = row.people.length > 1;
    return (
        <li className="m-0 flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1 border-b py-3 fl-border-border">
            <div className="min-w-0 flex-1 basis-72 [overflow-wrap:anywhere]">
                <ul className="m-0 list-none p-0">
                    {row.people.map((person) => {
                        const works = worksOf(person);
                        return (
                            <li key={person.id} className="m-0">
                                <span className="font-bold fl-text-text">{person.name}</span>
                                {works && (
                                    <span className="text-sm fl-text-muted">
                                        {several && ' · '}
                                        {!several && ' '}
                                        {works}
                                    </span>
                                )}
                            </li>
                        );
                    })}
                </ul>
                {reason && <p className="m-0 mt-1 text-sm fl-text-muted">{reason}</p>}
            </div>
            <Beside
                to={authorsAddress({
                    q: sharedName(row.people),
                    ...(several ? { merge: row.people.map(({ id }) => id).join(',') } : {}),
                })}
                className="text-sm fl-text-link"
            >
                {several
                    ? __('Compare them', 'free-library')
                    : __('Open under Authors', 'free-library')}
            </Beside>
        </li>
    );
}
