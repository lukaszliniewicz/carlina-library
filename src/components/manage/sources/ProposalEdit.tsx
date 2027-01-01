/** Correcting what a file says about its work, in place of its row. */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { getItemLanguageLabel } from '../../item-view/languagePresentation';
import SelectField from '../../ui/SelectField';
import { primaryButtonClass, quietButtonClass, secondaryButtonClass } from '../../ui/buttonStyles';
import type { Proposal, ProposalEdits, ProposalFields, ProposalFile } from './proposalsClient';
import { filesLabels } from './proposalWords';
import { inLocale } from './sourceWords';

/** Offered by name; any other language a file names is added to its own row. */
const LANGUAGES =
    'ar bg bn ca cs da de el en es et fa fi fr he hi hr hu id is it ja ko la lt lv nl no pl pt ro ru sk sl sr sv th tr uk ur vi zh'.split(
        ' ',
    );

const inputClass =
    'mt-1 block w-full rounded-md border px-3 py-2 text-sm fl-border-control-border fl-bg-surface fl-text-text';
const labelClass = 'block text-sm font-bold fl-text-text';

interface Draft {
    title: string;
    authors: string;
    published: string;
    language: string;
    isbn: string;
    doi: string;
    item_type: string;
    publisher: string;
    series: string;
    series_index: string;
}

const draftOf = (row: Proposal): Draft => ({
    title: row.title,
    authors: row.authors.join('\n'),
    published: row.published ?? '',
    language: row.language ?? '',
    isbn: row.isbn ?? '',
    doi: row.doi ?? '',
    item_type: row.item_type ?? '',
    publisher: row.publisher ?? '',
    series: row.series ?? '',
    series_index: row.series_index ?? '',
});

const names = (lines: string): string[] =>
    lines
        .split('\n')
        .map((line) => line.trim())
        .filter(Boolean);

/** The details that are one line of text. */
const LINES = [
    'title',
    'published',
    'language',
    'isbn',
    'doi',
    'publisher',
    'series',
    'series_index',
] as const;

/** Only what the person changed, so that later scans can still improve the rest. */
function changes(row: Proposal, draft: Draft): ProposalEdits {
    const before = draftOf(row);
    const edits: ProposalEdits = {};
    for (const key of LINES) if (draft[key].trim() !== before[key]) edits[key] = draft[key].trim();
    if (draft.item_type !== before.item_type)
        edits.item_type = draft.item_type as ProposalFields['item_type'] | '';
    if (names(draft.authors).join('\n') !== before.authors) edits.authors = names(draft.authors);
    return edits;
}

interface Props {
    row: Proposal;
    saving: boolean;
    error: string;
    onSave: (row: Proposal, edits: ProposalEdits) => void;
    onClose: () => void;
    onDirty: (dirty: boolean) => void;
}

/** More names than this are shown when somebody asks for them. */
const FEW_FILES = 6;

function FileNames({ files }: { files: ProposalFile[] }) {
    if (!files.length) return null;
    const listed = files.map(({ name }) => (
        <span key={name} className="block" dir="auto">
            {name}
        </span>
    ));
    const className = 'm-0 text-sm break-words fl-text-muted sm:col-span-2';
    return files.length <= FEW_FILES ? (
        <p className={className}>{listed}</p>
    ) : (
        <details className={className}>
            <summary className="min-h-[44px] cursor-pointer content-center sm:min-h-0">
                {filesLabels(files).join(', ')}
            </summary>
            {listed}
        </details>
    );
}

export function ProposalEdit({ row: given, saving, error, onSave, onClose, onDirty }: Props) {
    // The list may be read again meanwhile. What was typed answers the row as it was when it was opened.
    const [row] = useState(given);
    const [draft, setDraft] = useState<Draft>(() => draftOf(row));
    const title = useRef<HTMLInputElement>(null);
    const form = useRef<HTMLFormElement>(null);
    const edits = changes(row, draft);
    const dirty = Object.keys(edits).length > 0;
    const id = (field: string) => `fl-work-${row.id}-${field}`;

    useEffect(() => title.current?.focus(), []);
    useEffect(() => {
        const element = form.current;
        const onKey = (event: KeyboardEvent) => {
            if (event.key !== 'Escape') return;
            event.stopPropagation();
            onClose();
        };
        element?.addEventListener('keydown', onKey);
        return () => element?.removeEventListener('keydown', onKey);
    }, [onClose]);
    useEffect(() => {
        onDirty(dirty);
        return () => onDirty(false);
    }, [dirty, onDirty]);

    const set = (field: keyof Draft) => (event: { target: { value: string } }) =>
        setDraft((before) => ({ ...before, [field]: event.target.value }));
    const languages = inLocale((tag) => {
        const codes = draft.language && !LANGUAGES.includes(draft.language) ? [draft.language] : [];
        const collator = new Intl.Collator(tag);
        return [...LANGUAGES, ...codes]
            .map((code) => ({ code, name: getItemLanguageLabel(code) }))
            .sort((left, right) => collator.compare(left.name, right.name));
    });

    return (
        <form
            ref={form}
            className="grid max-w-3xl gap-4 sm:grid-cols-2"
            aria-label={__('Correct the details', 'free-library')}
            onSubmit={(event) => {
                event.preventDefault();
                if (!draft.title.trim()) return;
                if (dirty) onSave(row, edits);
                else onClose();
            }}
        >
            {/* What is typed after Save would be gone when the answer comes. */}
            <fieldset disabled={saving} className="contents">
                <div className="sm:col-span-2">
                    <label htmlFor={id('title')} className={labelClass}>
                        {__('Title', 'free-library')}
                    </label>
                    <input
                        ref={title}
                        id={id('title')}
                        type="text"
                        required
                        maxLength={500}
                        className={inputClass}
                        value={draft.title}
                        onChange={set('title')}
                    />
                    {!row.imported && row.file_title && row.file_title !== draft.title && (
                        <button
                            type="button"
                            className="mt-1 text-start text-sm font-bold fl-text-link"
                            onClick={() =>
                                setDraft((before) => ({ ...before, title: row.file_title }))
                            }
                        >
                            {__('Use the file name:', 'free-library')} {row.file_title}
                        </button>
                    )}
                </div>
                <div className="sm:col-span-2">
                    <label htmlFor={id('authors')} className={labelClass}>
                        {__('Authors, one on each line', 'free-library')}
                    </label>
                    <textarea
                        id={id('authors')}
                        rows={Math.min(6, Math.max(2, draft.authors.split('\n').length))}
                        className={inputClass}
                        value={draft.authors}
                        onChange={set('authors')}
                    />
                </div>
                {(
                    [
                        ['published', __('Year or date', 'free-library')],
                        ['publisher', __('Publisher', 'free-library')],
                        ['isbn', __('ISBN', 'free-library')],
                        ['doi', __('DOI', 'free-library')],
                        ['series', __('Series', 'free-library')],
                        ['series_index', __('Number in the series', 'free-library')],
                    ] as const
                ).map(([field, label]) => (
                    <div key={field}>
                        <label htmlFor={id(field)} className={labelClass}>
                            {label}
                        </label>
                        <input
                            id={id(field)}
                            type="text"
                            maxLength={field === 'series_index' ? 32 : 191}
                            className={inputClass}
                            value={draft[field]}
                            onChange={set(field)}
                        />
                    </div>
                ))}
                <div>
                    <label htmlFor={id('language')} className={labelClass}>
                        {__('Language', 'free-library')}
                    </label>
                    <SelectField
                        id={id('language')}
                        className={inputClass}
                        value={draft.language}
                        onChange={set('language')}
                    >
                        <option value="">{__('Not known', 'free-library')}</option>
                        {languages.map(({ code, name }) => (
                            <option key={code} value={code}>
                                {name}
                            </option>
                        ))}
                    </SelectField>
                </div>
                <div>
                    <label htmlFor={id('type')} className={labelClass}>
                        {__('Type', 'free-library')}
                    </label>
                    <SelectField
                        id={id('type')}
                        className={inputClass}
                        value={draft.item_type}
                        onChange={set('item_type')}
                    >
                        <option value="">{__('Not known', 'free-library')}</option>
                        <option value="book">{__('Book', 'free-library')}</option>
                        <option value="article">{__('Article', 'free-library')}</option>
                        <option value="audiobook">{__('Audiobook', 'free-library')}</option>
                    </SelectField>
                </div>
            </fieldset>
            <FileNames files={row.files} />
            {error && (
                <p role="alert" className="m-0 text-sm fl-text-danger sm:col-span-2">
                    {error}
                </p>
            )}
            <div className="flex flex-wrap gap-3 sm:col-span-2">
                <button type="submit" className={primaryButtonClass} disabled={saving}>
                    {saving ? __('Saving…', 'free-library') : __('Save', 'free-library')}
                </button>
                <button
                    type="button"
                    className={secondaryButtonClass}
                    disabled={saving}
                    onClick={onClose}
                >
                    {__('Cancel', 'free-library')}
                </button>
                {row.edited.length > 0 && (
                    <button
                        type="button"
                        className={quietButtonClass}
                        disabled={saving}
                        onClick={() =>
                            onSave(
                                row,
                                Object.fromEntries(row.edited.map((field) => [field, null])),
                            )
                        }
                    >
                        {row.imported
                            ? __('Go back to what the list says', 'free-library')
                            : __('Go back to what the files say', 'free-library')}
                    </button>
                )}
            </div>
        </form>
    );
}
