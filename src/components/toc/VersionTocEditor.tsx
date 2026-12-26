import {
    memo,
    useCallback,
    useId,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
} from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import Icon from '../Icon';
import AuthorPickerModal from '../modals/AuthorPickerModal';
import {
    countTocEntries,
    TocContributorRole,
    TocEntry,
    TocSourceKind,
    TocVersionLike,
    TocWarning,
    VersionTocEditState,
} from './types';

import { readEditorTocReferences, type EditorTocReference } from './editorToc';
import EntryKinds from './contributions/EntryKinds';
import { useTocEditorState } from './useTocEditorState';

interface VersionTocEditorProps {
    versions: TocVersionLike[];
}

type EntryPath = number[];

const contributorRoles: Array<{ value: TocContributorRole; label: string }> = [
    { value: 'author', label: __('Author', 'free-library') },
    { value: 'editor', label: __('Editor', 'free-library') },
    { value: 'translator', label: __('Translator', 'free-library') },
    { value: 'compiler', label: __('Compiler', 'free-library') },
    { value: 'contributor', label: __('Contributor', 'free-library') },
    { value: 'corporate_author', label: __('Corporate author', 'free-library') },
];

const sourceKindLabel = (sourceKind?: TocSourceKind) => {
    switch (sourceKind) {
        case 'epub3_nav':
            return __('Extracted from EPUB 3 navigation', 'free-library');
        case 'epub2_ncx':
            return __('Extracted from EPUB 2 navigation', 'free-library');
        case 'pdf_agent':
            return __('Prepared by an assistant', 'free-library');
        case 'pdf_outline':
            return __('Extracted from the PDF outline', 'free-library');
        case 'manual':
            return __('Manually edited', 'free-library');
        default:
            return __('No source yet', 'free-library');
    }
};

const stateLabel = (state?: VersionTocEditState['state']) => {
    switch (state) {
        case 'draft':
            return __('Draft', 'free-library');
        case 'published':
            return __('Published', 'free-library');
        case 'published_with_draft':
            return __('Published with newer draft', 'free-library');
        default:
            return __('Empty', 'free-library');
    }
};

const createTocId = () => {
    if (typeof crypto !== 'undefined' && typeof crypto.getRandomValues === 'function') {
        const bytes = crypto.getRandomValues(new Uint8Array(12));
        return `toc_${Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('')}`;
    }

    const seed = `${Date.now()}-${Math.random()}-${Math.random()}`;
    let hex = '';
    for (let index = 0; index < seed.length && hex.length < 24; index += 1) {
        hex += seed.charCodeAt(index).toString(16);
    }
    return `toc_${hex.padEnd(24, '0').slice(0, 24)}`;
};

const newEntry = (format: 'pdf' | 'epub'): TocEntry => ({
    id: createTocId(),
    label: '',
    contributors: [],
    target: format === 'pdf' ? { type: 'pdf', page: 1 } : null,
    children: [],
});

const cloneEntries = (entries: TocEntry[]): TocEntry[] =>
    entries.map((entry) => ({
        id: entry.id,
        label: entry.label,
        ...(entry.kind === 'part' ? { kind: 'part' as const } : {}),
        contributors: Array.isArray(entry.contributors)
            ? entry.contributors.map((contributor) => ({ ...contributor }))
            : [],
        target: entry.target ? { ...entry.target } : null,
        children: cloneEntries(entry.children),
    }));

const updateEntryAtPath = (
    entries: TocEntry[],
    path: EntryPath,
    update: (entry: TocEntry) => TocEntry,
): TocEntry[] => {
    const [index, ...rest] = path;
    return entries.map((entry, entryIndex) => {
        if (entryIndex !== index) return entry;
        if (rest.length === 0) return update(entry);
        return {
            ...entry,
            children: updateEntryAtPath(entry.children, rest, update),
        };
    });
};

const updateSiblingsAtPath = (
    entries: TocEntry[],
    parentPath: EntryPath,
    update: (siblings: TocEntry[]) => TocEntry[],
): TocEntry[] => {
    if (parentPath.length === 0) return update(entries);
    return updateEntryAtPath(entries, parentPath, (entry) => ({
        ...entry,
        children: update(entry.children),
    }));
};

const entryAtPath = (entries: TocEntry[], path: EntryPath): TocEntry | undefined => {
    let found: TocEntry | undefined;
    let siblings: TocEntry[] | undefined = entries;
    for (const index of path) {
        found = siblings?.[index];
        if (!found) return undefined;
        siblings = found.children;
    }
    return found;
};

interface TocEntryEditorProps {
    entry: TocEntry;
    path: EntryPath;
    index: number;
    siblingCount: number;
    depth: number;
    parentLabel?: string;
    format: 'pdf' | 'epub';
    disabled: boolean;
    canAddEntry: boolean;
    onUpdate: (path: EntryPath, update: (entry: TocEntry) => TocEntry) => void;
    onRemove: (path: EntryPath) => void;
    onMove: (path: EntryPath, direction: -1 | 1) => void;
    onAddChild: (path: EntryPath) => void;
    onLinkAuthor: (path: EntryPath, contributorIndex: number) => void;
}

const TocEntryEditorBase = ({
    entry,
    path,
    index,
    siblingCount,
    depth,
    parentLabel,
    format,
    disabled,
    canAddEntry,
    onUpdate,
    onRemove,
    onMove,
    onAddChild,
    onLinkAuthor,
}: TocEntryEditorProps) => {
    const fieldIdPrefix = useId();
    // A linked author's name stands in for an empty typed name only until the
    // editor touches the field, so the name can also be cleared to nothing.
    const editedNameIndexes = useRef(new Set<number>());
    const entryIdRef = useRef(entry.id);
    if (entryIdRef.current !== entry.id) {
        entryIdRef.current = entry.id;
        editedNameIndexes.current.clear();
    }
    const headingId = `${fieldIdPrefix}-heading`;
    const targetEnabledId = `${fieldIdPrefix}-target-enabled`;
    const pdfPageId = `${fieldIdPrefix}-pdf-page`;
    const pdfPageLabelId = `${fieldIdPrefix}-pdf-page-label`;
    const epubHrefId = `${fieldIdPrefix}-epub-href`;
    const targetEnabled = Boolean(entry.target);
    const entryNumber = index + 1;
    const entryLegend = sprintf(
        /* translators: %s: entry number within its current table-of-contents level. */
        __('Contents entry %s', 'free-library'),
        String(entryNumber),
    );
    const setTargetEnabled = (enabled: boolean) => {
        onUpdate(path, (current) => ({
            ...current,
            target: enabled
                ? format === 'pdf'
                    ? { type: 'pdf', page: 1 }
                    : { type: 'epub', href: '' }
                : null,
        }));
    };

    return (
        <li className="list-none">
            <fieldset
                className="m-0 min-w-0 rounded-lg border fl-border-border fl-bg-surface p-3 shadow-sm"
                disabled={disabled}
            >
                <legend className="sr-only">{entryLegend}</legend>
                {depth > 0 && (
                    <p className="mb-3 break-words text-xs fl-text-muted sm:hidden">
                        {sprintf(
                            /* translators: %s: title of this subsection's parent heading. */
                            __('Subsection of %s', 'free-library'),
                            parentLabel || __('Untitled heading', 'free-library'),
                        )}
                    </p>
                )}
                <div className="flex flex-wrap items-start gap-2">
                    <div className="min-w-0 flex-1 basis-48">
                        <label
                            htmlFor={headingId}
                            className="block text-xs font-semibold fl-text-muted"
                        >
                            {__('Heading', 'free-library')}
                            <input
                                id={headingId}
                                type="text"
                                value={entry.label}
                                maxLength={500}
                                onChange={(event) =>
                                    onUpdate(path, (current) => ({
                                        ...current,
                                        label: event.target.value,
                                    }))
                                }
                                className="mt-1 w-full rounded-md border fl-border-control-border px-3 py-2 text-sm fl-text-text"
                                placeholder={__(
                                    'Chapter, article, or section title',
                                    'free-library',
                                )}
                            />
                        </label>
                        <label
                            htmlFor={`${fieldIdPrefix}-part`}
                            className="mt-2 flex items-start gap-2 text-xs leading-relaxed fl-text-muted"
                        >
                            <input
                                id={`${fieldIdPrefix}-part`}
                                type="checkbox"
                                checked={entry.kind === 'part'}
                                onChange={(event) =>
                                    onUpdate(path, (current) => {
                                        const next = { ...current };
                                        if (event.target.checked) next.kind = 'part';
                                        else delete next.kind;
                                        return next;
                                    })
                                }
                                className="mt-0.5 shrink-0"
                            />
                            {__('Published part (volume or booklet)', 'free-library')}
                        </label>
                    </div>
                    <div className="flex items-center gap-1 pt-5">
                        <button
                            type="button"
                            onClick={() => onMove(path, -1)}
                            disabled={disabled || index === 0}
                            className="inline-flex h-9 w-9 items-center justify-center rounded border fl-border-border fl-text-muted hover:fl-bg-sunken disabled:opacity-35"
                            title={__('Move up', 'free-library')}
                            aria-label={__('Move entry up', 'free-library')}
                        >
                            <Icon name="arrow-up-alt2" />
                        </button>
                        <button
                            type="button"
                            onClick={() => onMove(path, 1)}
                            disabled={disabled || index >= siblingCount - 1}
                            className="inline-flex h-9 w-9 items-center justify-center rounded border fl-border-border fl-text-muted hover:fl-bg-sunken disabled:opacity-35"
                            title={__('Move down', 'free-library')}
                            aria-label={__('Move entry down', 'free-library')}
                        >
                            <Icon name="arrow-down-alt2" />
                        </button>
                        <button
                            type="button"
                            onClick={() => onRemove(path)}
                            disabled={disabled}
                            className="inline-flex h-9 w-9 items-center justify-center rounded border fl-border-danger fl-text-danger hover:fl-bg-danger-surface disabled:opacity-35"
                            title={__('Remove entry', 'free-library')}
                            aria-label={__('Remove contents entry', 'free-library')}
                        >
                            <Icon name="trash" />
                        </button>
                    </div>
                </div>

                <div className="mt-3 rounded-md fl-bg-sunken p-3">
                    <label
                        htmlFor={targetEnabledId}
                        className="flex items-center gap-2 text-sm font-medium fl-text-text"
                    >
                        <input
                            id={targetEnabledId}
                            type="checkbox"
                            checked={targetEnabled}
                            onChange={(event) => setTargetEnabled(event.target.checked)}
                        />
                        {__('Open this heading at a reader location', 'free-library')}
                    </label>
                    {entry.target?.type === 'pdf' && (
                        <div className="mt-3 grid gap-3 sm:grid-cols-2">
                            <label
                                htmlFor={pdfPageId}
                                className="text-xs font-semibold fl-text-muted"
                            >
                                {__('PDF page', 'free-library')}
                                <input
                                    id={pdfPageId}
                                    type="number"
                                    min={1}
                                    step={1}
                                    value={entry.target.page || ''}
                                    onChange={(event) =>
                                        onUpdate(path, (current) => ({
                                            ...current,
                                            target: {
                                                type: 'pdf',
                                                page: Number.parseInt(event.target.value, 10) || 0,
                                                ...(current.target?.type === 'pdf' &&
                                                current.target.page_label !== undefined
                                                    ? { page_label: current.target.page_label }
                                                    : {}),
                                            },
                                        }))
                                    }
                                    className="mt-1 w-full rounded-md border fl-border-control-border px-3 py-2 text-sm"
                                />
                            </label>
                            <label
                                htmlFor={pdfPageLabelId}
                                className="text-xs font-semibold fl-text-muted"
                            >
                                {__('Printed page label (optional)', 'free-library')}
                                <input
                                    id={pdfPageLabelId}
                                    type="text"
                                    maxLength={100}
                                    value={entry.target.page_label || ''}
                                    onChange={(event) =>
                                        onUpdate(path, (current) => {
                                            if (current.target?.type !== 'pdf') return current;
                                            const target = { ...current.target };
                                            if (event.target.value.trim())
                                                target.page_label = event.target.value;
                                            else delete target.page_label;
                                            return { ...current, target };
                                        })
                                    }
                                    className="mt-1 w-full rounded-md border fl-border-control-border px-3 py-2 text-sm"
                                    placeholder={__('e.g. iii or 27', 'free-library')}
                                />
                            </label>
                        </div>
                    )}
                    {entry.target?.type === 'epub' && (
                        <label
                            htmlFor={epubHrefId}
                            className="mt-3 block text-xs font-semibold fl-text-muted"
                        >
                            {__('EPUB document link', 'free-library')}
                            <input
                                id={epubHrefId}
                                type="text"
                                maxLength={2048}
                                value={entry.target.href}
                                onChange={(event) =>
                                    onUpdate(path, (current) => ({
                                        ...current,
                                        target: { type: 'epub', href: event.target.value },
                                    }))
                                }
                                className="mt-1 w-full rounded-md border fl-border-control-border px-3 py-2 font-mono text-sm"
                                placeholder="Text/chapter-1.xhtml#opening"
                            />
                        </label>
                    )}
                </div>

                <div className="mt-3">
                    <div className="flex items-center justify-between gap-3">
                        <span className="text-xs font-bold uppercase tracking-wide fl-text-muted">
                            {__('Entry credits', 'free-library')}
                        </span>
                        <button
                            type="button"
                            onClick={() =>
                                onUpdate(path, (current) => ({
                                    ...current,
                                    contributors: [
                                        ...(current.contributors || []),
                                        { name: '', role: 'author' },
                                    ],
                                }))
                            }
                            disabled={(entry.contributors || []).length >= 20}
                            className="text-xs font-semibold fl-text-link hover:text-blue-900 disabled:cursor-not-allowed disabled:opacity-40"
                        >
                            {__('Add person or organization', 'free-library')}
                        </button>
                    </div>
                    {(entry.contributors || []).map((contributor, contributorIndex) => (
                        <div
                            key={`${entry.id}-contributor-${contributorIndex}`}
                            className="mt-2 space-y-2 rounded-md border fl-border-border p-2"
                        >
                            <div className="grid gap-2 sm:grid-cols-[10rem_minmax(0,1fr)_auto]">
                                <select
                                    value={contributor.role}
                                    onChange={(event) =>
                                        onUpdate(path, (current) => ({
                                            ...current,
                                            contributors: (current.contributors || []).map(
                                                (value, valueIndex) =>
                                                    valueIndex === contributorIndex
                                                        ? {
                                                              ...value,
                                                              role: event.target
                                                                  .value as TocContributorRole,
                                                          }
                                                        : value,
                                            ),
                                        }))
                                    }
                                    className="rounded-md border fl-border-control-border px-2 py-2 text-sm"
                                    aria-label={__('Contributor role', 'free-library')}
                                >
                                    {contributorRoles.map((role) => (
                                        <option key={role.value} value={role.value}>
                                            {role.label}
                                        </option>
                                    ))}
                                </select>
                                <input
                                    type="text"
                                    maxLength={300}
                                    value={
                                        contributor.name ||
                                        (editedNameIndexes.current.has(contributorIndex)
                                            ? ''
                                            : contributor.author_name || '')
                                    }
                                    onChange={(event) => {
                                        editedNameIndexes.current.add(contributorIndex);
                                        onUpdate(path, (current) => ({
                                            ...current,
                                            contributors: (current.contributors || []).map(
                                                (value, valueIndex) =>
                                                    valueIndex === contributorIndex
                                                        ? { ...value, name: event.target.value }
                                                        : value,
                                            ),
                                        }));
                                    }}
                                    className="rounded-md border fl-border-control-border px-3 py-2 text-sm"
                                    placeholder={__('Name', 'free-library')}
                                    aria-label={__('Contributor name', 'free-library')}
                                />
                                <button
                                    type="button"
                                    onClick={() =>
                                        onUpdate(path, (current) => ({
                                            ...current,
                                            contributors: (current.contributors || []).filter(
                                                (_, valueIndex) => valueIndex !== contributorIndex,
                                            ),
                                        }))
                                    }
                                    className="inline-flex h-10 w-10 items-center justify-center rounded border fl-border-border fl-text-muted hover:border-red-200 hover:fl-bg-danger-surface hover:text-red-600"
                                    aria-label={__('Remove contributor credit', 'free-library')}
                                    title={__('Remove credit', 'free-library')}
                                >
                                    <Icon name="no-alt" />
                                </button>
                            </div>
                            <div className="grid gap-2 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto_auto]">
                                <input
                                    type="text"
                                    maxLength={300}
                                    value={contributor.display_name || ''}
                                    onChange={(event) =>
                                        onUpdate(path, (current) => ({
                                            ...current,
                                            contributors: (current.contributors || []).map(
                                                (value, valueIndex) => {
                                                    if (valueIndex !== contributorIndex)
                                                        return value;
                                                    const updated = { ...value };
                                                    if (event.target.value)
                                                        updated.display_name = event.target.value;
                                                    else delete updated.display_name;
                                                    return updated;
                                                },
                                            ),
                                        }))
                                    }
                                    className="rounded-md border fl-border-control-border px-3 py-2 text-sm"
                                    placeholder={__('Display name (optional)', 'free-library')}
                                    aria-label={__('Contributor display name', 'free-library')}
                                />
                                <input
                                    type="number"
                                    min={1}
                                    value={contributor.author_id || ''}
                                    onChange={(event) =>
                                        onUpdate(path, (current) => ({
                                            ...current,
                                            contributors: (current.contributors || []).map(
                                                (value, valueIndex) => {
                                                    if (valueIndex !== contributorIndex)
                                                        return value;
                                                    const updated = { ...value };
                                                    if (event.target.value)
                                                        updated.author_id = Number(
                                                            event.target.value,
                                                        );
                                                    else delete updated.author_id;
                                                    return updated;
                                                },
                                            ),
                                        }))
                                    }
                                    className="rounded-md border fl-border-control-border px-3 py-2 text-sm"
                                    placeholder={__('Author ID (optional)', 'free-library')}
                                    aria-label={__('Linked Library author ID', 'free-library')}
                                />
                                {contributor.author_id ? (
                                    <button
                                        type="button"
                                        onClick={() =>
                                            onUpdate(path, (current) => ({
                                                ...current,
                                                contributors: (current.contributors || []).map(
                                                    (value, valueIndex) => {
                                                        if (valueIndex !== contributorIndex)
                                                            return value;
                                                        const updated = { ...value };
                                                        delete updated.author_id;
                                                        return updated;
                                                    },
                                                ),
                                            }))
                                        }
                                        className="rounded-md border fl-border-control-border px-3 py-2 text-xs font-semibold fl-text-muted hover:fl-bg-sunken"
                                    >
                                        {__('Unlink', 'free-library')}
                                    </button>
                                ) : (
                                    <button
                                        type="button"
                                        onClick={() => onLinkAuthor(path, contributorIndex)}
                                        className="rounded-md border fl-border-control-border px-3 py-2 text-xs font-semibold fl-text-link hover:fl-bg-selection"
                                    >
                                        {__('Link author', 'free-library')}
                                    </button>
                                )}
                                {contributor.author_url && (
                                    <a
                                        href={contributor.author_url}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="inline-flex items-center rounded-md px-2 py-2 text-xs font-semibold fl-text-link underline"
                                    >
                                        {__('View', 'free-library')}
                                    </a>
                                )}
                            </div>
                        </div>
                    ))}
                </div>

                {depth < 7 && (
                    <button
                        type="button"
                        onClick={() => onAddChild(path)}
                        disabled={!canAddEntry}
                        className="mt-3 inline-flex items-center gap-1 text-xs font-semibold fl-text-link hover:text-blue-900 disabled:cursor-not-allowed disabled:opacity-40"
                    >
                        <Icon name="plus-alt2" />
                        {__('Add subsection', 'free-library')}
                    </button>
                )}
            </fieldset>

            {entry.children.length > 0 && (
                // eslint-disable-next-line jsx-a11y/no-redundant-roles -- Preserve list semantics in Safari when CSS hides markers.
                <ol
                    role="list"
                    className="fl-toc-list m-0 mt-3 space-y-3 p-0 sm:ml-6 sm:border-l-2 sm:border-blue-100 sm:pl-4"
                >
                    {entry.children.map((child, childIndex) => (
                        <TocEntryEditor
                            key={child.id}
                            entry={child}
                            path={[...path, childIndex]}
                            index={childIndex}
                            siblingCount={entry.children.length}
                            depth={depth + 1}
                            parentLabel={entry.label}
                            format={format}
                            disabled={disabled}
                            canAddEntry={canAddEntry}
                            onUpdate={onUpdate}
                            onRemove={onRemove}
                            onMove={onMove}
                            onAddChild={onAddChild}
                            onLinkAuthor={onLinkAuthor}
                        />
                    ))}
                </ol>
            )}
        </li>
    );
};

const samePath = (left: EntryPath, right: EntryPath) =>
    left.length === right.length && left.every((value, index) => value === right[index]);

/** Sibling entries keep their identity, so only the edited branch re-renders. */
const TocEntryEditor = memo(
    TocEntryEditorBase,
    (previous, next) =>
        previous.entry === next.entry &&
        previous.index === next.index &&
        previous.siblingCount === next.siblingCount &&
        previous.depth === next.depth &&
        previous.parentLabel === next.parentLabel &&
        previous.format === next.format &&
        previous.disabled === next.disabled &&
        previous.canAddEntry === next.canAddEntry &&
        previous.onUpdate === next.onUpdate &&
        previous.onRemove === next.onRemove &&
        previous.onMove === next.onMove &&
        previous.onAddChild === next.onAddChild &&
        previous.onLinkAuthor === next.onLinkAuthor &&
        samePath(previous.path, next.path),
);

const VersionTocEditor = ({ versions }: VersionTocEditorProps) => {
    const versionSelectId = useId();
    const titleId = useId();
    const references = useMemo(() => {
        try {
            return { valid: true, values: readEditorTocReferences(versions) };
        } catch {
            return { valid: false, values: Object.freeze([]) };
        }
    }, [versions]);
    const eligibleVersions = references.values;
    const [choice, setChoice] = useState(
        () => (eligibleVersions.find((version) => version.primary) || eligibleVersions[0])?.id || 0,
    );
    const selectedCandidate =
        eligibleVersions.find((version) => version.id === choice) ||
        eligibleVersions.find((version) => version.primary) ||
        eligibleVersions[0] ||
        null;
    const selectedVersionId = selectedCandidate?.id || 0;
    useLayoutEffect(() => {
        if (choice !== selectedVersionId) setChoice(selectedVersionId);
    }, [choice, selectedVersionId]);
    const selectedFormat = selectedCandidate?.format || '';
    const selectedLabel = selectedCandidate?.label || '';
    const selectedPrimary = selectedCandidate?.primary || false;
    const sourceIdentity = selectedCandidate?.sourceIdentity;
    const selectedVersion = useMemo<EditorTocReference | null>(
        () =>
            sourceIdentity && selectedVersionId && selectedFormat
                ? Object.freeze({
                      id: selectedVersionId,
                      format: selectedFormat,
                      label: selectedLabel,
                      primary: selectedPrimary,
                      sourceIdentity,
                  })
                : null,
        [sourceIdentity, selectedVersionId, selectedFormat, selectedLabel, selectedPrimary],
    );
    const read = useTocEditorState(selectedVersion, references.valid);
    const tocState = read.model;
    const [local, setLocal] = useState<{
        model: VersionTocEditState;
        entries: TocEntry[];
        warnings: TocWarning[];
    } | null>(null);
    const [discarded, setDiscarded] = useState<VersionTocEditState | null>(null);
    const sourceEntries = useMemo(
        () => cloneEntries((tocState?.draft || tocState?.published)?.entries || []),
        [tocState],
    );
    const sourceWarnings = useMemo(
        () => (tocState?.draft?.warnings || []).map((warning) => ({ ...warning })),
        [tocState],
    );
    const isDirty = tocState !== null && local?.model === tocState;
    const entries = isDirty ? local.entries : sourceEntries;
    const warnings = isDirty ? local.warnings : sourceWarnings;
    const isLoading = read.status === 'loading';
    const isSaving = read.pending === 'save';
    const isPublishing = read.pending === 'publish';
    const busy =
        isLoading || isSaving || isPublishing || read.requiresReview || read.status === 'session';
    const notice = isDirty
        ? ''
        : discarded !== null && discarded === tocState
          ? __('Unsaved changes discarded.', 'free-library')
          : read.completion === 'saved'
            ? __('Draft saved. The published contents have not changed.', 'free-library')
            : read.completion === 'cleared'
              ? __('Draft cleared. Any published contents remain unchanged.', 'free-library')
              : read.completion === 'published'
                ? __('Table of contents published.', 'free-library')
                : '';
    const error = read.validation;

    const changeEntries = (nextEntries: TocEntry[]) => {
        if (!tocState || busy || !read.isCurrentModel(tocState)) return;
        setLocal({ model: tocState, entries: nextEntries, warnings });
        setDiscarded(null);
        read.clearValidation();
    };
    // Handlers passed down must keep their identity for the memoised entries,
    // so they read the latest render through this ref.
    const latest = useRef({ entries, selectedFormat, changeEntries });
    latest.current = { entries, selectedFormat, changeEntries };
    const updateEntry = useCallback((path: EntryPath, update: (entry: TocEntry) => TocEntry) => {
        const current = latest.current;
        current.changeEntries(updateEntryAtPath(current.entries, path, update));
    }, []);
    const removeEntry = useCallback((path: EntryPath) => {
        const current = latest.current;
        const index = path[path.length - 1];
        if (index === undefined) return;
        current.changeEntries(
            updateSiblingsAtPath(current.entries, path.slice(0, -1), (siblings) =>
                siblings.filter((_, siblingIndex) => siblingIndex !== index),
            ),
        );
    }, []);
    const moveEntry = useCallback((path: EntryPath, direction: -1 | 1) => {
        const current = latest.current;
        const index = path[path.length - 1];
        if (index === undefined) return;
        current.changeEntries(
            updateSiblingsAtPath(current.entries, path.slice(0, -1), (siblings) => {
                const destination = index + direction;
                if (destination < 0 || destination >= siblings.length) return siblings;
                const source = siblings[index];
                const target = siblings[destination];
                if (!source || !target) return siblings;
                const next = [...siblings];
                next[index] = target;
                next[destination] = source;
                return next;
            }),
        );
    }, []);
    const addChild = useCallback((path: EntryPath) => {
        const current = latest.current;
        const format = current.selectedFormat;
        if (format !== 'pdf' && format !== 'epub') return;
        current.changeEntries(
            updateEntryAtPath(current.entries, path, (entry) => ({
                ...entry,
                children: [...entry.children, newEntry(format)],
            })),
        );
    }, []);
    const [linkRequest, setLinkRequest] = useState<{
        path: EntryPath;
        contributorIndex: number;
        versionId: number;
        revision: number;
    } | null>(null);
    const linkAuthor = useCallback(
        (path: EntryPath, contributorIndex: number) => {
            setLinkRequest({
                path,
                contributorIndex,
                versionId: selectedVersionId,
                revision: tocState?.content_revision ?? 0,
            });
        },
        [selectedVersionId, tocState?.content_revision],
    );
    // A picker opened for one version closes when another version replaces it.
    const activeLinkRequest =
        linkRequest &&
        linkRequest.versionId === selectedVersionId &&
        linkRequest.revision === (tocState?.content_revision ?? 0)
            ? linkRequest
            : null;
    const discardChanges = () => {
        if (!tocState || busy || !read.isCurrentModel(tocState)) return;
        setLocal(null);
        setDiscarded(tocState);
        read.clearValidation();
    };

    if (references.valid && eligibleVersions.length === 0) return null;

    const linkEntry = activeLinkRequest ? entryAtPath(entries, activeLinkRequest.path) : undefined;
    const linkContributor =
        linkEntry && activeLinkRequest
            ? linkEntry.contributors?.[activeLinkRequest.contributorIndex]
            : undefined;

    const saveDraft = () => {
        if (tocState && isDirty && !busy) void read.command('save', tocState, entries, warnings);
    };
    const publishDraft = () => {
        if (tocState && !isDirty && !busy)
            void read.command('publish', tocState, entries, warnings);
    };

    const canAddEntry = countTocEntries(entries) < 512;
    const activeSnapshot = tocState?.draft || tocState?.published;
    const revisionLabel = tocState
        ? sprintf(
              /* translators: %s: table-of-contents revision number. */
              __('Revision %s', 'free-library'),
              String(tocState.content_revision),
          )
        : '';
    const warningSummary = sprintf(
        /* translators: %s: number of EPUB table-of-contents extraction warnings. */
        _n('%s extraction warning', '%s extraction warnings', warnings.length, 'free-library'),
        String(warnings.length),
    );

    return (
        <section
            className="mt-6 rounded-lg border fl-border-border fl-bg-info-surface p-2 sm:p-4"
            aria-labelledby={titleId}
        >
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h4 id={titleId} className="flex items-center gap-2 font-bold fl-text-text">
                        <Icon name="list-view" className="fl-text-link" />
                        {__('Table of contents', 'free-library')}
                    </h4>
                    <p className="mt-1 max-w-2xl text-sm fl-text-muted">
                        {__(
                            'Review extracted headings or build a navigation tree. Saving changes updates the draft; publishing is a separate step.',
                            'free-library',
                        )}
                    </p>
                </div>
                {tocState && (
                    <span className="rounded-full border fl-border-border fl-bg-surface px-3 py-1 text-xs font-semibold fl-text-link">
                        {stateLabel(tocState.state)}
                    </span>
                )}
            </div>

            <p className="mt-2 max-w-2xl text-sm fl-text-muted">
                {__(
                    'Keep chapter and part numbers printed in the source. Do not add list numbering; leave unnumbered headings unnumbered.',
                    'free-library',
                )}
            </p>

            <label
                htmlFor={versionSelectId}
                className="mt-4 block text-xs font-bold uppercase tracking-wide fl-text-muted"
            >
                {__('Document version', 'free-library')}
                <select
                    id={versionSelectId}
                    value={selectedVersionId}
                    onChange={(event) => {
                        const id = Number(event.target.value);
                        if (
                            !busy &&
                            !isDirty &&
                            eligibleVersions.some((version) => version.id === id)
                        )
                            setChoice(id);
                    }}
                    disabled={busy || isDirty}
                    className="mt-1 block w-full rounded-md border fl-border-control-border fl-bg-surface px-3 py-2 text-sm font-medium normal-case fl-text-text"
                >
                    {eligibleVersions.map((version) => (
                        <option key={version.id} value={version.id}>
                            {version.label}
                        </option>
                    ))}
                </select>
            </label>

            {isLoading && (
                <div className="mt-4 flex items-center gap-2 text-sm fl-text-muted" role="status">
                    <Icon name="update" className="animate-spin" />
                    {__('Loading the table of contents…', 'free-library')}
                </div>
            )}

            {!isLoading && tocState && (
                <>
                    <div className="mt-4 flex flex-wrap gap-2 text-xs fl-text-muted">
                        <span className="rounded fl-bg-surface px-2 py-1">
                            {sourceKindLabel(activeSnapshot?.source_kind)}
                        </span>
                        <span className="rounded fl-bg-surface px-2 py-1">{revisionLabel}</span>
                    </div>

                    {(tocState.draft_stale || tocState.published_stale) && (
                        <div
                            className="mt-4 rounded border fl-border-border fl-bg-warning-surface p-3 text-sm fl-text-warning"
                            role="alert"
                        >
                            <strong>{__('The document changed.', 'free-library')}</strong>{' '}
                            {__(
                                'Review its locations again before publishing. A stale published table is hidden from readers.',
                                'free-library',
                            )}
                        </div>
                    )}

                    {warnings.length > 0 && (
                        <details className="mt-4 rounded border fl-border-border fl-bg-warning-surface p-3">
                            <summary className="cursor-pointer text-sm font-semibold fl-text-warning">
                                {warningSummary}
                            </summary>
                            <ul className="mt-2 list-disc space-y-1 pl-5 text-sm fl-text-warning">
                                {warnings.map((warning, index) => (
                                    <li key={`${warning.code || 'warning'}-${index}`}>
                                        {warning.message}
                                    </li>
                                ))}
                            </ul>
                        </details>
                    )}

                    <EntryKinds
                        key={selectedVersionId}
                        versionId={selectedVersionId}
                        revision={tocState.content_revision}
                        entries={activeSnapshot?.entries ?? []}
                    />

                    {entries.length > 0 ? (
                        // eslint-disable-next-line jsx-a11y/no-redundant-roles -- Preserve list semantics in Safari when CSS hides markers.
                        <ol role="list" className="fl-toc-list m-0 mt-4 space-y-3 p-0">
                            {entries.map((entry, index) => (
                                <TocEntryEditor
                                    key={`${selectedVersionId}:${tocState.content_revision}:${entry.id}`}
                                    entry={entry}
                                    path={[index]}
                                    index={index}
                                    siblingCount={entries.length}
                                    depth={0}
                                    format={selectedFormat || 'pdf'}
                                    disabled={busy}
                                    canAddEntry={canAddEntry}
                                    onUpdate={updateEntry}
                                    onRemove={removeEntry}
                                    onMove={moveEntry}
                                    onAddChild={addChild}
                                    onLinkAuthor={linkAuthor}
                                />
                            ))}
                        </ol>
                    ) : (
                        <div className="mt-4 rounded-lg border border-dashed fl-border-control-border fl-bg-surface p-5 text-center text-sm fl-text-muted">
                            <p>
                                {__(
                                    'No headings have been extracted or added yet.',
                                    'free-library',
                                )}
                            </p>
                        </div>
                    )}

                    {activeLinkRequest && (
                        <AuthorPickerModal
                            selectionScope={JSON.stringify([
                                linkEntry?.id,
                                activeLinkRequest.path,
                                activeLinkRequest.contributorIndex,
                                linkContributor,
                            ])}
                            isOpen={!busy}
                            onClose={() => setLinkRequest(null)}
                            initialSearchTerm=""
                            onSelect={(author) => {
                                const selectedIndex = activeLinkRequest.contributorIndex;
                                updateEntry(activeLinkRequest.path, (current) => ({
                                    ...current,
                                    contributors: (current.contributors || []).map(
                                        (value, valueIndex) => {
                                            if (valueIndex !== selectedIndex) return value;
                                            const updated = {
                                                ...value,
                                                name: value.name || author.name,
                                            };
                                            const authorId = Number(author?.id);
                                            if (authorId) updated.author_id = authorId;
                                            else delete updated.author_id;
                                            return updated;
                                        },
                                    ),
                                }));
                                setLinkRequest(null);
                            }}
                        />
                    )}

                    <div className="mt-4 flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            onClick={() =>
                                selectedFormat &&
                                changeEntries([...entries, newEntry(selectedFormat)])
                            }
                            disabled={busy || !canAddEntry}
                            className="button inline-flex items-center gap-1 fl-bg-surface fl-text-link"
                        >
                            <Icon name="plus-alt2" />
                            {__('Add top-level entry', 'free-library')}
                        </button>
                        <button
                            type="button"
                            onClick={saveDraft}
                            disabled={busy || !isDirty}
                            className="button button-primary inline-flex items-center gap-1 disabled:opacity-50"
                        >
                            <Icon
                                name={isSaving ? 'update' : 'yes'}
                                className={isSaving ? 'animate-spin' : ''}
                            />
                            {isSaving
                                ? __('Saving…', 'free-library')
                                : __('Save draft', 'free-library')}
                        </button>
                        {isDirty && (
                            <button
                                type="button"
                                onClick={discardChanges}
                                disabled={busy}
                                className="button inline-flex items-center gap-1 fl-bg-surface fl-text-text disabled:opacity-50"
                            >
                                <Icon name="no-alt" />
                                {__('Discard changes', 'free-library')}
                            </button>
                        )}
                        <button
                            type="button"
                            onClick={publishDraft}
                            disabled={
                                busy ||
                                isDirty ||
                                !tocState.draft ||
                                !tocState.can_publish ||
                                tocState.content_revision < 1 ||
                                tocState.draft_stale
                            }
                            className="button inline-flex items-center gap-1 bg-emerald-600 text-white hover:bg-emerald-700 disabled:opacity-50"
                        >
                            <Icon
                                name={isPublishing ? 'update' : 'visibility'}
                                className={isPublishing ? 'animate-spin' : ''}
                            />
                            {isPublishing
                                ? __('Publishing…', 'free-library')
                                : __('Publish draft', 'free-library')}
                        </button>
                    </div>

                    {isDirty && (
                        <p className="mt-2 text-xs font-medium fl-text-warning">
                            {__(
                                'Save or discard these changes before switching document versions or publishing.',
                                'free-library',
                            )}
                        </p>
                    )}
                </>
            )}

            {(read.status === 'error' || read.status === 'session' || read.requiresReview) && (
                <div
                    className="mt-4 rounded border fl-border-danger fl-bg-danger-surface p-3 text-sm fl-text-danger"
                    role="alert"
                >
                    <p>
                        {read.status === 'session'
                            ? __(
                                  'Your editing session changed. Reload the page before editing these contents.',
                                  'free-library',
                              )
                            : read.requiresReview
                              ? __(
                                    'The update could not be confirmed. Your edits are retained here. Reload the stored contents and review them before another update; reloading replaces these unsaved edits.',
                                    'free-library',
                                )
                              : __(
                                    'The contents could not be loaded safely. Editing is unavailable until they can be reloaded.',
                                    'free-library',
                                )}
                    </p>
                    <button
                        type="button"
                        onClick={
                            read.status === 'session' ? () => window.location.reload() : read.reload
                        }
                        className="button mt-2 fl-bg-surface fl-text-text"
                    >
                        {read.status === 'session'
                            ? __('Reload page', 'free-library')
                            : __('Reload stored contents', 'free-library')}
                    </button>
                </div>
            )}
            {error && (
                <div
                    className="mt-4 rounded border fl-border-danger fl-bg-danger-surface p-3 text-sm fl-text-danger"
                    role="alert"
                >
                    {error}
                </div>
            )}
            {notice && (
                <div
                    className="mt-4 rounded border fl-border-border fl-bg-success-surface p-3 text-sm fl-text-success"
                    role="status"
                >
                    {notice}
                </div>
            )}
        </section>
    );
};

export default VersionTocEditor;
