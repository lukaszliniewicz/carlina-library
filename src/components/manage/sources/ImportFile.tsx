/**
 * Import a list of books: choose the file, see what the Library makes of it, correct the
 * guesses, and send its works to the review.
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import SelectField from '../../ui/SelectField';
import { LoadingStatus } from '../../ui/LoadingStatus';
import { primaryButtonClass, secondaryButtonClass } from '../../ui/buttonStyles';
import {
    type ImportChoices,
    type ImportedWork,
    type ImportField,
    type Owner,
    type Reading,
    type Source,
    type SourcesClient,
} from './sourcesClient';
import { fieldClass, ImportColumns } from './ImportColumns';
import { DELIMITERS, delimiterLabel, ENCODINGS, encodingLabel } from './importWords';
import { creditLine, otherCredits } from './proposalWords';
import { count, errorSentence, leftOutSentence, moment } from './sourceWords';
import { WhoseBooks } from './WhoseBooks';
import { WorkDetails } from './WorkDetails';

/** Whatever is not said is guessed again: other separators make other columns. */
const choicesOf = ({ encoding, layout }: Reading): ImportChoices => ({
    encoding,
    ...(layout && {
        delimiter: layout.delimiter,
        has_heading: layout.has_heading,
        fields: layout.columns.map(({ field }) => field),
    }),
});

const nameOf = (file: string) => file.replace(/\.[^.]+$/, '');

/** One of the first works, as it would stand in the review. */
function Example({ work }: { work: ImportedWork }) {
    const people = {
        authors: (work.authors ?? []).map(({ name }) => name),
        contributors: work.contributors ?? [],
    };
    const credit = creditLine({
        ...people,
        published: work.published ?? null,
        language: work.language ?? null,
    });
    return (
        <li className="py-3 text-sm">
            <p className="m-0 font-bold break-words fl-text-text" dir="auto">
                {work.title}
            </p>
            {credit ? (
                <p className="m-0 mt-0.5 break-words fl-text-text" dir="auto">
                    {credit}
                </p>
            ) : null}
            <WorkDetails
                work={{ ...work, isbn: work.isbn?.[0] ?? null, credits: otherCredits(people) }}
            />
        </li>
    );
}

interface Props {
    client: SourcesClient;
    /** Who can own the works, if anybody. */
    owners: Owner[];
    onCancel: () => void;
    onImported: (source: Source) => void;
}

export function ImportFile({ client, owners, onCancel, onImported }: Props) {
    const [reading, setReading] = useState<Reading | null>(null);
    const [busy, setBusy] = useState<'file' | 'columns' | 'again' | 'import' | null>(null);
    const [error, setError] = useState('');
    const [label, setLabel] = useState('');
    const [owner, setOwner] = useState(0);
    const heading = useRef<HTMLHeadingElement>(null);
    const latest = useRef(0);
    /** What the works on the screen were read with. */
    const confirmed = useRef<Reading | null>(null);
    const upload = reading?.upload;

    useEffect(() => heading.current?.focus(), [upload]);
    useEffect(
        () => () => {
            latest.current += 1;
        },
        [],
    );

    const read = async (kind: 'file' | 'columns' | 'again', ask: () => Promise<Reading>) => {
        const turn = ++latest.current;
        setBusy(kind);
        setError('');
        try {
            const next = await ask();
            if (turn !== latest.current) return;
            confirmed.current = next;
            setReading(next);
            if (kind === 'file') setLabel(nameOf(next.name));
        } catch (reason) {
            if (turn !== latest.current) return;
            // A choice that could not be tried is taken back: nothing is sent that was not seen.
            setReading(confirmed.current);
            setError(errorSentence(reason));
        } finally {
            if (turn === latest.current) setBusy(null);
        }
    };
    const again = (choices: ImportChoices, kind: 'columns' | 'again' = 'again') => {
        if (reading) void read(kind, () => client.readAgain(reading.upload, choices));
    };
    const setField = (index: number, field: ImportField) => {
        if (!reading?.layout) return;
        const columns = reading.layout.columns.map((column, at) =>
            at === index ? { ...column, field } : column,
        );
        const changed = { ...reading, layout: { ...reading.layout, columns } };
        // The choice shows at once; the works follow when the file has been read again.
        setReading(changed);
        again(choicesOf(changed), 'columns');
    };
    const leave = () => {
        // Forgotten after a day in any case.
        if (reading) client.forgetFile(reading.upload).catch(() => undefined);
        onCancel();
    };
    const submit = async () => {
        if (!reading || busy || !label.trim()) return;
        setBusy('import');
        setError('');
        try {
            onImported(
                await client.importFile(reading.upload, label.trim(), choicesOf(reading), owner),
            );
        } catch (reason) {
            setError(errorSentence(reason));
            setBusy(null);
        }
    };

    const alert = error && (
        <p role="alert" className="m-0 mt-4 text-sm fl-text-danger">
            {error}
        </p>
    );

    if (!reading)
        return (
            <section aria-labelledby="fl-import" className="max-w-2xl">
                <h2
                    id="fl-import"
                    ref={heading}
                    tabIndex={-1}
                    className="m-0 text-xl font-bold fl-text-text"
                >
                    {__('Import a list of books', 'free-library')}
                </h2>
                <p className="m-0 mt-2 text-sm fl-text-muted">
                    {__(
                        'Choose a CSV file from a spreadsheet, LibraryThing, Goodreads, StoryGraph or Calibre, or a RIS or BibTeX file from Zotero, EndNote, Mendeley or JabRef. You see what the Library makes of it before anything is added.',
                        'free-library',
                    )}
                </p>
                <label
                    htmlFor="fl-import-file"
                    className="mt-6 block text-sm font-bold fl-text-text"
                >
                    {__('File', 'free-library')}
                </label>
                <input
                    id="fl-import-file"
                    type="file"
                    accept=".csv,.tsv,.txt,.ris,.bib,text/csv,text/tab-separated-values"
                    aria-describedby="fl-import-hint"
                    disabled={busy !== null}
                    className={`${fieldClass} mt-1 block w-full max-w-md`}
                    onChange={(event) => {
                        const file = event.target.files?.[0];
                        // The same file can be chosen again after it was corrected.
                        event.target.value = '';
                        if (file) void read('file', () => client.readFile(file));
                    }}
                />
                <p id="fl-import-hint" className="m-0 mt-2 text-sm fl-text-muted">
                    {__(
                        'A spreadsheet has to be saved as CSV first, in its “Save as” or “Download” menu.',
                        'free-library',
                    )}
                </p>
                {busy === 'file' && (
                    <LoadingStatus label={__('Reading the file…', 'free-library')} />
                )}
                {alert}
                <button type="button" className={`${secondaryButtonClass} mt-6`} onClick={onCancel}>
                    {__('Cancel', 'free-library')}
                </button>
            </section>
        );

    const { layout, before, records, left_out: leftOut, examples } = reading;
    const isReadingAgain = busy === 'columns' || busy === 'again';
    const personal = layout?.columns.some(({ field }) => field === 'personal');
    return (
        <section aria-labelledby="fl-import">
            <h2
                id="fl-import"
                ref={heading}
                tabIndex={-1}
                className="m-0 text-xl font-bold break-words fl-text-text"
            >
                {reading.name}
            </h2>
            <p role="status" className="m-0 mt-2 max-w-2xl text-sm fl-text-text">
                {records
                    ? sprintf(
                          /* translators: %s: number of works. */
                          _n(
                              '%s work in this file.',
                              '%s works in this file.',
                              records,
                              'free-library',
                          ),
                          count(records),
                      )
                    : layout
                      ? __(
                            'No work found. Choose the column that holds the titles.',
                            'free-library',
                        )
                      : __('No work found: no entry has a title.', 'free-library')}{' '}
                {records > 0 && leftOut > 0 && leftOutSentence(leftOut)}
            </p>
            {before && (
                <p className="m-0 mt-2 max-w-2xl text-sm fl-text-text">
                    {sprintf(
                        /* translators: 1: name of an earlier import, 2: date and time. */
                        __(
                            'You imported this file before, as %1$s on %2$s. Works that are in the Library by now are marked in the review.',
                            'free-library',
                        ),
                        before.label,
                        moment(before.added_at),
                    )}
                </p>
            )}

            <div className="mt-6 flex flex-wrap items-start gap-x-12 gap-y-8">
                {layout && (
                    <div className="min-w-0 flex-1 basis-96">
                        <h3 className="m-0 text-base font-bold fl-text-text">
                            {__('What each column holds', 'free-library')}
                        </h3>
                        {personal && (
                            <p className="m-0 mt-1 text-sm fl-text-muted">
                                {__(
                                    'Ratings, reading dates, reviews and private notes are not read.',
                                    'free-library',
                                )}
                            </p>
                        )}
                        <ImportColumns
                            key={`${upload} ${layout.delimiter} ${layout.has_heading}`}
                            columns={layout.columns}
                            disabled={busy === 'again' || busy === 'import'}
                            onChange={setField}
                        />
                    </div>
                )}

                <div className="min-w-0 flex-1 basis-80 lg:sticky lg:top-6">
                    <h3 className="m-0 text-base font-bold fl-text-text">
                        {__('The first works will look like this', 'free-library')}
                    </h3>
                    <ul
                        aria-busy={isReadingAgain}
                        className={`m-0 mt-3 list-none divide-y divide-fl-border-border border-y p-0 fl-border-border ${isReadingAgain ? 'opacity-60' : ''}`}
                    >
                        {examples.map((work, index) => (
                            <Example key={`${index} ${work.title}`} work={work} />
                        ))}
                        {!examples.length && (
                            <li className="py-3 text-sm fl-text-muted">
                                {__('Nothing yet.', 'free-library')}
                            </li>
                        )}
                    </ul>

                    <details className="mt-4 text-sm">
                        <summary className="cursor-pointer font-bold fl-text-link">
                            {layout
                                ? __('Letters or columns look wrong?', 'free-library')
                                : __('Letters look wrong?', 'free-library')}
                        </summary>
                        <div className="mt-3 flex flex-wrap gap-4">
                            <div className="flex-1 basis-56">
                                <label
                                    htmlFor="fl-import-encoding"
                                    className="mb-1 block fl-text-text"
                                >
                                    {__('Letters are saved as', 'free-library')}
                                </label>
                                <SelectField
                                    id="fl-import-encoding"
                                    className={fieldClass}
                                    value={reading.encoding}
                                    disabled={busy !== null}
                                    onChange={(event) =>
                                        again({
                                            ...choicesOf(reading),
                                            encoding: event.target.value,
                                        })
                                    }
                                >
                                    {ENCODINGS.map((encoding) => (
                                        <option key={encoding} value={encoding}>
                                            {encodingLabel(encoding)}
                                        </option>
                                    ))}
                                </SelectField>
                            </div>
                            {layout && (
                                <div className="flex-1 basis-40">
                                    <label
                                        htmlFor="fl-import-delimiter"
                                        className="mb-1 block fl-text-text"
                                    >
                                        {__('Between the columns', 'free-library')}
                                    </label>
                                    <SelectField
                                        id="fl-import-delimiter"
                                        className={fieldClass}
                                        value={layout.delimiter}
                                        disabled={busy !== null}
                                        onChange={(event) =>
                                            again({
                                                encoding: reading.encoding,
                                                delimiter: event.target.value,
                                            })
                                        }
                                    >
                                        {DELIMITERS.map((delimiter) => (
                                            <option key={delimiter} value={delimiter}>
                                                {delimiterLabel(delimiter)}
                                            </option>
                                        ))}
                                    </SelectField>
                                </div>
                            )}
                        </div>
                        {layout && (
                            <label
                                htmlFor="fl-import-heading"
                                className="mt-4 flex cursor-pointer items-center gap-3 fl-text-text"
                            >
                                <input
                                    id="fl-import-heading"
                                    type="checkbox"
                                    checked={layout.has_heading}
                                    disabled={busy !== null}
                                    onChange={(event) =>
                                        again({
                                            encoding: reading.encoding,
                                            delimiter: layout.delimiter,
                                            has_heading: event.target.checked,
                                        })
                                    }
                                />
                                {__('The first row names the columns', 'free-library')}
                            </label>
                        )}
                    </details>
                </div>
            </div>

            {alert}
            <form
                className="mt-8"
                onSubmit={(event) => {
                    event.preventDefault();
                    void submit();
                }}
            >
                <label htmlFor="fl-import-name" className="block text-sm font-bold fl-text-text">
                    {__('Name of this import', 'free-library')}
                </label>
                <input
                    id="fl-import-name"
                    type="text"
                    maxLength={191}
                    value={label}
                    disabled={busy === 'import'}
                    onChange={(event) => setLabel(event.target.value)}
                    className={`${fieldClass} mt-1 block w-full max-w-md`}
                />
                <WhoseBooks
                    id="fl-import-owner"
                    owners={owners}
                    value={owner}
                    disabled={busy === 'import'}
                    onChange={setOwner}
                />
                <div className="mt-5 flex flex-wrap gap-3">
                    <button
                        type="submit"
                        className={primaryButtonClass}
                        disabled={busy !== null || !records || !label.trim()}
                    >
                        {busy === 'import'
                            ? __('Starting…', 'free-library')
                            : sprintf(
                                  /* translators: %s: number of works. */
                                  _n(
                                      'Send %s work to the review',
                                      'Send %s works to the review',
                                      records,
                                      'free-library',
                                  ),
                                  count(records),
                              )}
                    </button>
                    <button
                        type="button"
                        className={secondaryButtonClass}
                        disabled={busy === 'import'}
                        onClick={leave}
                    >
                        {__('Cancel', 'free-library')}
                    </button>
                </div>
            </form>
        </section>
    );
}
