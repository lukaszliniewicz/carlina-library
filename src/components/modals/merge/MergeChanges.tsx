import { __, _n, sprintf } from '@wordpress/i18n';
import type { ReactNode } from 'react';
import { certaintyLabel, schemeLabel } from '../../../utils/authorCertainty';
import {
    inCourses,
    type Kept,
    type LookedAtItem,
    type LookedAtPerson,
    type MergeLook,
} from './mergeLook';

const partOf = (what: string): string =>
    ({
        bio: __('Biography', 'free-library'),
        photo: __('Photograph', 'free-library'),
        born: __('Year of birth', 'free-library'),
        died: __('Year of death', 'free-library'),
        account: __('Link to an account', 'free-library'),
        note: __('Note', 'free-library'),
        name: __('Name', 'free-library'),
    })[what] ?? what;

const objections = (): Record<string, string> => ({
    different_identifier: __(
        'They have different identifiers of one kind, for example two ORCID numbers. That speaks for two people.',
        'free-library',
    ),
    both_confirmed: __(
        'Both are marked as confirmed. Somebody has looked at each of them already.',
        'free-library',
    ),
    different_kind: __('One is a person, the other an organisation.', 'free-library'),
});

const Title = ({ item }: { item: LookedAtItem }) =>
    item.url || item.edit_url ? (
        <a
            href={item.url || item.edit_url || ''}
            target="_blank"
            rel="noopener noreferrer"
            className="fl-text-link"
        >
            {item.title}
        </a>
    ) : (
        <>{item.title}</>
    );

/** A few rows are shown, many are folded away. */
const Rows = ({ summary, children }: { summary: string; children: ReactNode[] }) =>
    children.length === 0 ? null : (
        <details open={children.length <= 5} className="mt-1 text-sm">
            <summary className="cursor-pointer fl-text-muted">{summary}</summary>
            <ul className="mb-0 mt-1 max-h-52 list-none space-y-1 overflow-y-auto p-0 [overflow-wrap:anywhere]">
                {children}
            </ul>
        </details>
    );

/** What it is called and what it says. An identifier arrives as "scheme: value". */
const kept = ({ what, value }: Kept): [string, string] => {
    if (what !== 'identifier') return [partOf(what), what === 'photo' ? '' : value];
    const [scheme = '', number = ''] = value.split(': ');
    return [
        schemeLabel(scheme),
        scheme === 'isni' ? number.replace(/(.{4})(?=.)/g, '$1 ') : number,
    ];
};

const KeptList = ({
    rows,
    people,
}: {
    rows: readonly Kept[];
    people: ReadonlyMap<number, string>;
}) => (
    <ul className="mb-0 mt-1 list-disc space-y-1 pl-5 text-sm [overflow-wrap:anywhere]">
        {rows.map((each) => {
            const [name, value] = kept(each);
            return (
                <li key={`${each.what}-${each.from}-${each.value}`}>
                    {name}
                    {/* With two records, it is clear from whom. */}
                    {people.size > 2 && ` (${people.get(each.from) ?? ''})`}
                    {value && <span className="fl-text-muted">: {value}</span>}
                </li>
            );
        })}
    </ul>
);

export const aboutPerson = (person: LookedAtPerson): string =>
    [
        person.works &&
            sprintf(
                /* translators: %d: number of works that credit a person. */
                _n('%d work', '%d works', person.works, 'free-library'),
                person.works,
            ),
        person.entries &&
            sprintf(
                /* translators: %d: number of papers and chapters. */
                _n('%d paper or chapter', '%d papers and chapters', person.entries, 'free-library'),
                person.entries,
            ),
        (person.born || person.died) && `${person.born || '?'}–${person.died}`,
        certaintyLabel(person.certainty),
        person.network && __('has an account here', 'free-library'),
        person.has_bio && __('has a biography', 'free-library'),
        ...Object.keys(person.identifiers).map(schemeLabel),
    ]
        .filter(Boolean)
        .join(' · ');

/** What readers and editors will find changed, in the order of what matters to them. */
export default function MergeChanges({ look }: { look: MergeLook }) {
    const people = new Map(look.people.map(({ id, name }) => [id, name]));
    const stays = look.people[0]?.name ?? '';
    const courses = inCourses(look.elsewhere);
    const hidden = look.works.hidden + look.contents.hidden;
    const said = objections();
    return (
        <div className="space-y-4">
            {look.refused && (
                <p role="alert" className="m-0 rounded border p-3 fl-border-border fl-text-danger">
                    {look.refused.message}
                </p>
            )}
            {look.against.length > 0 && (
                <div className="rounded border p-3 text-sm fl-border-border fl-bg-warning-surface fl-text-warning">
                    <ul className="m-0 list-none space-y-1 p-0">
                        {look.against.map((each) => (
                            <li key={each} className="m-0">
                                {said[each] ?? each}
                            </li>
                        ))}
                    </ul>
                </div>
            )}
            <section>
                <h4 className="m-0 font-bold fl-text-text">{__('Works', 'free-library')}</h4>
                <p className="m-0 text-sm">
                    {look.works.total === 0
                        ? __('No work changes.', 'free-library')
                        : sprintf(
                              /* translators: 1: Number of works. 2: Name of a person. */
                              _n(
                                  '%1$d work is then credited to %2$s.',
                                  '%1$d works are then credited to %2$s.',
                                  look.works.total,
                                  'free-library',
                              ),
                              look.works.total,
                              stays,
                          )}
                </p>
                <Rows summary={__('How the name is printed', 'free-library')}>
                    {look.works.rows.map((row, at) => (
                        <li key={`${row.item.id}-${at}`} className="m-0">
                            <Title item={row.item} />
                            {': '}
                            {row.before === row.after
                                ? row.after
                                : sprintf(
                                      /* translators: 1: Printed name today. 2: Printed name after the merge. */
                                      __('%1$s becomes %2$s', 'free-library'),
                                      row.before,
                                      row.after,
                                  )}
                        </li>
                    ))}
                </Rows>
                {look.together.length > 0 && (
                    <p className="mb-0 mt-1 text-sm fl-text-warning">
                        {sprintf(
                            /* translators: %s: Titles of works. */
                            __(
                                'Both are named in the same role here, one of the two goes: %s',
                                'free-library',
                            ),
                            look.together.map(({ item }) => item.title).join(', '),
                        )}
                    </p>
                )}
            </section>
            {look.contents.total > 0 && (
                <section>
                    <h4 className="m-0 font-bold fl-text-text">
                        {__('Papers and chapters', 'free-library')}
                    </h4>
                    <p className="m-0 text-sm">
                        {sprintf(
                            /* translators: %d: number of papers and chapters. */
                            _n(
                                '%d paper or chapter leads to the remaining person. The printed name stays.',
                                '%d papers and chapters lead to the remaining person. The printed names stay.',
                                look.contents.total,
                                'free-library',
                            ),
                            look.contents.total,
                        )}
                    </p>
                    <Rows summary={__('Which they are', 'free-library')}>
                        {look.contents.rows.map((row, at) => (
                            <li key={`${row.item.id}-${at}`} className="m-0">
                                {row.label}
                                <span className="fl-text-muted">
                                    {' '}
                                    ({row.printed}), <Title item={row.item} />
                                    {row.draft && <> ({__('Draft', 'free-library')})</>}
                                </span>
                            </li>
                        ))}
                    </Rows>
                </section>
            )}
            {courses > 0 && (
                <p className="m-0 text-sm">
                    {sprintf(
                        /* translators: %d: number of places in courses. */
                        _n(
                            'Courses name them in %d place. That changes too.',
                            'Courses name them in %d places. That changes too.',
                            courses,
                            'free-library',
                        ),
                        courses,
                    )}
                </p>
            )}
            {hidden > 0 && (
                <p className="m-0 text-sm fl-text-muted">
                    {sprintf(
                        /* translators: %d: number of works and entries that are not listed. */
                        _n(
                            '%d of these is in a private item of somebody else and is not listed.',
                            '%d of these are in private items of other people and are not listed.',
                            hidden,
                            'free-library',
                        ),
                        hidden,
                    )}
                </p>
            )}
            {look.taken.length > 0 && (
                <section>
                    <h4 className="m-0 font-bold fl-text-text">
                        {__('Taken over', 'free-library')}
                    </h4>
                    <KeptList rows={look.taken} people={people} />
                </section>
            )}
            {look.lost.length > 0 && (
                <section>
                    <h4 className="m-0 font-bold fl-text-danger">
                        {__('Gone afterwards', 'free-library')}
                    </h4>
                    <KeptList rows={look.lost} people={people} />
                </section>
            )}
        </div>
    );
}
