import type { ReactNode } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { formatDate } from '../../utils/date';
import { detailName, listNames } from '../manage/sources/proposalWords';
import { size } from '../manage/sources/sourceWords';
import type { Origin } from './origins';

/** Who brought a file, how and when. */
export function arrival({ route, place, name, by, at, foundLater }: Origin): string {
    const day = formatDate(at);
    if (foundLater)
        return sprintf(
            /* translators: %s: date. */
            __(
                'Nothing was noted when this file arrived. What follows was found on %s.',
                'free-library',
            ),
            day,
        );
    switch (route) {
        case 'agent':
            return by
                ? /* translators: 1: person, 2: date. */
                  sprintf(__('Uploaded by an agent for %1$s on %2$s.', 'free-library'), by, day)
                : /* translators: %s: date. */
                  sprintf(__('Uploaded by an agent on %s.', 'free-library'), day);
        case 'drive':
            return by
                ? /* translators: 1: person, 2: date. */
                  sprintf(__('Chosen in Google Drive by %1$s on %2$s.', 'free-library'), by, day)
                : /* translators: %s: date. */
                  sprintf(__('Chosen in Google Drive on %s.', 'free-library'), day);
        case 'source':
            return by
                ? sprintf(
                      /* translators: 1: name of a source of files, 2: person, 3: date. */
                      __('Taken from the source “%1$s” by %2$s on %3$s.', 'free-library'),
                      place,
                      by,
                      day,
                  )
                : /* translators: 1: name of a source of files, 2: date. */
                  sprintf(__('Taken from the source “%1$s” on %2$s.', 'free-library'), place, day);
        case 'list':
            return by
                ? sprintf(
                      /* translators: 1: file name of a list of books, 2: person, 3: date. */
                      __('Taken from the list “%1$s” by %2$s on %3$s.', 'free-library'),
                      name,
                      by,
                      day,
                  )
                : /* translators: 1: file name of a list of books, 2: date. */
                  sprintf(__('Taken from the list “%1$s” on %2$s.', 'free-library'), name, day);
        default:
            return by
                ? /* translators: 1: person, 2: date. */
                  sprintf(__('Uploaded by %1$s on %2$s.', 'free-library'), by, day)
                : /* translators: %s: date. */
                  sprintf(__('Uploaded on %s.', 'free-library'), day);
    }
}

const METHODS: Record<string, string> = { sha256: 'SHA-256', xxh128: 'XXH128' };

/** The facts of a file that have a value, each with its name. */
function fileFacts({ name, foundLater, inDriveSince, folder, size: bytes, hash }: Origin) {
    const [method = '', value = ''] = hash.split(':');
    const facts: [string, ReactNode][] = [
        [
            foundLater
                ? __('Name at the upload to Google Drive', 'free-library')
                : __('Name it came with', 'free-library'),
            name,
        ],
        [
            __('Uploaded to Google Drive', 'free-library'),
            foundLater ? formatDate(inDriveSince) : '',
        ],
        [__('Folder', 'free-library'), folder],
        [__('Size', 'free-library'), bytes === null ? '' : size(bytes)],
        [
            /* translators: %s: name of the method, such as SHA-256. */
            sprintf(__('Fingerprint (%s)', 'free-library'), METHODS[method] ?? method),
            value && <code className="break-all text-xs">{value}</code>,
        ],
    ];
    return facts.filter(([, fact]) => fact !== '');
}

/** What a detail was read from. */
export const wellspring = (origin: string): string =>
    ({
        file_name: __('The name of the file', 'free-library'),
        epub: __('The e-book itself', 'free-library'),
        pdf_info: __('The properties of the PDF', 'free-library'),
        pdf_text: __('The first pages of the PDF', 'free-library'),
        opf: __('The description beside the file (OPF)', 'free-library'),
        catalogue: __('The list', 'free-library'),
        lookup: __('A library catalogue on the web', 'free-library'),
        entered: __('Entered by hand', 'free-library'),
        agent: __('An agent, from the first pages', 'free-library'),
        pdf_page: __('The first page of the PDF', 'free-library'),
        beside: __('A picture beside the file', 'free-library'),
    })[origin] ?? origin;

/** The details of an item, together with the others from the same place. */
function detailFacts({ fields, lookups }: Origin): [string, ReactNode][] {
    const groups = new Map<string, string[]>();
    for (const [field, origin] of Object.entries(fields))
        groups.set(origin, [...(groups.get(origin) ?? []), detailName(field)]);
    return [...groups].map(([origin, names]) => [
        wellspring(origin),
        origin === 'lookup' && lookups.length
            ? sprintf(
                  /* translators: 1: details such as "title and authors", 2: catalogues with the day they were asked. */
                  __('%1$s (%2$s)', 'free-library'),
                  listNames(names),
                  lookups.map(({ provider, at }) => `${provider}, ${formatDate(at)}`).join('; '),
              )
            : listNames(names),
    ]);
}

function Note({
    title,
    origin,
    facts,
}: {
    title: string;
    origin: Origin;
    facts: [string, ReactNode][];
}) {
    return (
        <details className="mt-3 text-sm">
            <summary className="w-fit cursor-pointer fl-text-link">{title}</summary>
            <p className="mt-2 mb-0">{arrival(origin)}</p>
            <dl className="mt-2 mb-0 grid gap-x-4 gap-y-1 sm:grid-cols-[max-content_1fr]">
                {facts.map(([label, value]) => (
                    <div key={label} className="contents">
                        <dt className="fl-text-muted">{label}</dt>
                        <dd className="m-0 mb-1 break-words sm:mb-0">{value}</dd>
                    </div>
                ))}
            </dl>
        </details>
    );
}

export const FileOriginNote = ({ origin }: { origin: Origin | null | undefined }) =>
    origin ? (
        <Note
            title={__('Where this file came from', 'free-library')}
            origin={origin}
            facts={fileFacts(origin)}
        />
    ) : null;

export const DetailsOriginNote = ({ origin }: { origin: Origin | null }) =>
    origin ? (
        <Note
            title={__('Where these details came from', 'free-library')}
            origin={origin}
            facts={detailFacts(origin)}
        />
    ) : null;
