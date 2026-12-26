import {
    useCallback,
    useEffect,
    useId,
    useLayoutEffect,
    useRef,
    useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useSettings } from '../../contexts/SettingsContext';
import { libraryReadRequest, isLibraryReadSessionError } from '../../utils/libraryReadRequest';
import { libraryRestTransport } from '../../utils/libraryRestTransport';
import {
    bibliographyPayload,
    readBibliography,
    readBibliographyLanguages,
    type BibliographyLanguage,
} from '../../translation/bibliographyRecords';
import { useBibliographyOwner } from './useBibliographyOwner';
import SourceVersionSelect from './SourceVersionSelect';
import { Link, useNavigate } from 'react-router-dom';
import Icon from '../Icon';
import { primaryButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import ItemAutocomplete from '../form/ItemAutocomplete';
import { useNotifications } from '../../contexts/NotificationsContext';
import { RightsChoice } from '../editions/RightsChoice';
import { isStated, noRights, type RightsDraft, sameRights } from '../../editions/rights';
import {
    BibliographicRelationKind,
    BibliographyRelation,
    BibliographySavedMerge,
    MAX_LANGUAGE_CODES,
    MAX_PROVENANCE_FIELD_LENGTH,
    MAX_RELATIONS,
    MAX_REVIEW_SCOPE_LENGTH,
    MAX_SCOPE_NOTE_LENGTH,
    MAX_SOURCE_CITATION_LENGTH,
    MAX_TOC_CITATION_LENGTH,
    TranslationProvenance,
    TranslationSourceScope,
    emptyProvenance,
    emptyRelation,
    isTranslationBibliographyApplicable,
    languageLabel,
    missingSourceCitation,
    normalizeLanguageCodeInput,
    normalizeLanguageCodeList,
    relationTupleKey,
} from '../../translation/resourceTranslation';

interface TranslationBibliographyPanelProps {
    /** Existing item ID in edit mode; omitted when creating a new item. */
    itemId?: number | string;
    /** `translation_of` query value when creating via LMS/Library link. */
    translationOfId?: string | null;
    /** Current type media capability; the panel stays quiet for non-documents. */
    mediaType?: string;
    /** Display name of the source already loaded by the enclosing wizard. */
    sourceTitle?: string;
    /** Current type graph role; containers (courses, periodicals) are excluded. */
    logicalArchetype?: string;
    /**
     * Fired after a successful bibliography save with the advanced revision
     * and submitted previous revision plus stored provenance/languages. The parent
     * advances only if it still holds that previous revision, so the enclosing
     * editor can refresh its revision and preserve those values on later
     * full-form saves without discarding its own unsaved text.
     */
    onSaved?: (saved: BibliographySavedMerge) => void;
}

const RELATION_TYPES: Array<{ value: BibliographicRelationKind; label: string }> = [
    { value: 'translation_of', label: __('Translation of', 'free-library') },
    { value: 'edition_of', label: __('Edition of', 'free-library') },
    { value: 'revision_of', label: __('Revision of', 'free-library') },
    { value: 'excerpt_of', label: __('Excerpt of', 'free-library') },
    { value: 'adaptation_of', label: __('Adaptation of', 'free-library') },
];

const SCOPES: Array<{ value: TranslationSourceScope; label: string }> = [
    { value: 'full', label: __('Whole work', 'free-library') },
    { value: 'partial', label: __('Part of the work', 'free-library') },
    { value: 'unknown', label: __('Unknown', 'free-library') },
];

type RelationDraft = BibliographyRelation & { draftKey: number };

/**
 * Bibliography and translation panel for the item editor. It records the
 * actual content languages, directed relations to a source or peer item
 * (with an optional pinned source version chosen from that source's real
 * file list), plus source scope and provenance. Sources are picked through
 * Library search; a source id of 0 means unknown or external and then
 * requires an explicit citation. Translator credits always live on the
 * item's canonical contributor relations, never here, and identifiers such
 * as ISBN are never copied automatically.
 */
const BibliographyEditor = ({
    itemId,
    translationOfId,
    mediaType,
    sourceTitle,
    logicalArchetype,
    onSaved,
    restUrl,
}: TranslationBibliographyPanelProps & { restUrl: string }) => {
    const idPrefix = useId();
    const navigate = useNavigate();
    const { owner, expired } = useBibliographyOwner(itemId, restUrl);
    const loadOperation = useRef<AbortController | null>(null);
    const saveOperation = useRef<AbortController | null>(null);
    const nextDraftKey = useRef(0);
    const draftRelation = (relation: BibliographyRelation): RelationDraft => ({
        ...relation,
        draftKey: ++nextDraftKey.current,
    });
    const [saveUncertain, setSaveUncertain] = useState(false);
    const { notify } = useNotifications();
    const [open, setOpen] = useState(false);
    const [loading, setLoading] = useState(
        itemId !== undefined && itemId !== null && String(itemId) !== '',
    );
    const [saving, setSaving] = useState(false);
    const [loadError, setLoadError] = useState('');
    const [expectedRevision, setExpectedRevision] = useState(0);
    const [languageCodes, setLanguageCodes] = useState<string[]>([]);
    const [customCode, setCustomCode] = useState('');
    const [siteLanguages, setSiteLanguages] = useState<BibliographyLanguage[]>([]);
    const [relations, setRelations] = useState<RelationDraft[]>(() => {
        const seeded = emptyRelation();
        const sourceId = Number(translationOfId);
        if (Number.isSafeInteger(sourceId) && sourceId > 0) {
            return [draftRelation({ ...seeded, source_item_id: sourceId })];
        }
        return [];
    });
    const [provenance, setProvenance] = useState<TranslationProvenance>(emptyProvenance());
    const [rights, setRights] = useState<RightsDraft>(noRights());
    const [savedRights, setSavedRights] = useState<RightsDraft>(noRights());
    const [sourceTitles, setSourceTitles] = useState<Record<number, string>>({});
    const currentRelations = useRef<readonly RelationDraft[]>([]);
    useLayoutEffect(() => {
        currentRelations.current = relations;
        return () => {
            currentRelations.current = [];
        };
    }, [relations]);

    const canEditBibliography = itemId !== undefined && itemId !== null && String(itemId) !== '';
    const ownItemId = owner.itemId;
    const applicable = isTranslationBibliographyApplicable({
        mediaType,
        logicalArchetype,
    });

    const load = useCallback(async () => {
        if (!canEditBibliography || !applicable) {
            setLoading(false);
            return;
        }
        if (!owner.itemId) {
            setLoading(false);
            setLoadError(__('Could not load the translation bibliography.', 'free-library'));
            return;
        }
        const request = owner.request();
        if (!request) return;
        loadOperation.current?.abort();
        loadOperation.current = request;
        const active = () =>
            owner.current() && loadOperation.current === request && !request.signal.aborted;
        setLoading(true);
        setLoadError('');
        try {
            const options = {
                restUrl: owner.restUrl,
                headers: { 'X-WP-Nonce': owner.nonce },
                signal: request.signal,
            };
            const [rawState, rawLanguages] = await Promise.all([
                libraryReadRequest({
                    ...options,
                    path: `items/${owner.itemId}/bibliography?context=edit`,
                }),
                libraryReadRequest({ ...options, path: 'languages' }),
            ]);
            if (!active()) return;
            const state = readBibliography(rawState, owner.itemId);
            const languages = readBibliographyLanguages(rawLanguages);
            if (!active()) return;
            setExpectedRevision(state.expected_revision);
            setLanguageCodes(state.language_codes);
            const seededSourceId =
                typeof translationOfId === 'string' && /^[1-9]\d*$/.test(translationOfId)
                    ? Number(translationOfId)
                    : 0;
            const loadedRelations =
                state.relations.length === 0 &&
                Number.isSafeInteger(seededSourceId) &&
                seededSourceId > 0
                    ? [{ ...emptyRelation(), source_item_id: seededSourceId }]
                    : state.relations;
            setRelations(
                loadedRelations.map((relation) => ({
                    ...relation,
                    draftKey: ++nextDraftKey.current,
                })),
            );
            setProvenance(state.provenance);
            setRights(state.rights);
            setSavedRights(state.rights);
            setSiteLanguages(languages);
            setSourceTitles({});
        } catch (error: unknown) {
            if (!active()) return;
            if (isLibraryReadSessionError(error)) owner.refuse();
            else setLoadError(__('Could not load the translation bibliography.', 'free-library'));
        } finally {
            if (owner.owns() && loadOperation.current === request) setLoading(false);
            if (loadOperation.current === request) loadOperation.current = null;
            owner.release(request);
        }
    }, [canEditBibliography, applicable, owner, translationOfId]);

    useEffect(() => {
        void load();
        return () => {
            loadOperation.current?.abort();
        };
    }, [load]);

    if (!applicable) return null;

    if (!canEditBibliography) {
        return Number(translationOfId) > 0 ? (
            <aside className="mb-6 rounded-xl border fl-border-border fl-bg-info-surface p-4">
                <div className="flex items-start gap-3">
                    <Icon name="translation" className="mt-1 text-xl fl-text-info" />
                    <div className="min-w-0">
                        <h3 className="font-bold fl-text-text">
                            {__('New translated edition', 'free-library')}
                        </h3>
                        <p className="mt-1 text-sm fl-text-text">
                            {__('Translation of', 'free-library')}:{' '}
                            {sourceTitle || `#${translationOfId}`}
                        </p>
                        <p className="mt-2 text-sm fl-text-muted">
                            {__(
                                'Enter the translated title, choose the document’s language and credit its translator in Details. Upload its own files in Content.',
                                'free-library',
                            )}
                        </p>
                        <p className="mt-1 text-xs fl-text-muted">
                            {__(
                                'The source link is saved with the new item. You can add edition and provenance details after saving.',
                                'free-library',
                            )}
                        </p>
                    </div>
                </div>
            </aside>
        ) : null;
    }

    if (expired)
        return (
            <section role="alert" className="mb-6 rounded-xl border fl-border-border p-4">
                <p>
                    {__('Your sign-in changed. Reopen the editor before saving.', 'free-library')}
                </p>
                <button
                    type="button"
                    className={`${secondaryButtonClass} mt-3`}
                    onClick={() => navigate(0)}
                >
                    {__('Reopen editor', 'free-library')}
                </button>
            </section>
        );

    const canChange = () =>
        owner.current() &&
        !loadOperation.current &&
        !saveOperation.current &&
        !loading &&
        !loadError &&
        !saveUncertain;
    const updateRelation = (draftKey: number, patch: Partial<BibliographyRelation>) => {
        if (
            !canChange() ||
            !currentRelations.current.some((relation) => relation.draftKey === draftKey)
        )
            return;
        setRelations((previous) =>
            previous.map((relation) =>
                relation.draftKey === draftKey ? { ...relation, ...patch } : relation,
            ),
        );
    };
    const addRelation = () => {
        if (!canChange()) return;
        if (relations.length >= MAX_RELATIONS) {
            notify(__('At most 50 relations are supported.', 'free-library'), 'error');
            return;
        }
        const row = draftRelation(emptyRelation());
        setRelations((previous) => [...previous, row]);
    };
    const removeRelation = (draftKey: number) => {
        if (!canChange()) return;
        setRelations((previous) => previous.filter((relation) => relation.draftKey !== draftKey));
    };

    const toggleLanguageCode = (code: string) => {
        const normalized = normalizeLanguageCodeInput(code);
        if (!normalized) return;
        setLanguageCodes((previous) => {
            if (previous.some((entry) => entry.toLowerCase() === normalized.toLowerCase())) {
                return previous.filter((entry) => entry.toLowerCase() !== normalized.toLowerCase());
            }
            return normalizeLanguageCodeList([...previous, normalized]);
        });
    };

    const addCustomCode = () => {
        const normalized = normalizeLanguageCodeInput(customCode);
        if (!normalized) {
            notify(
                __('Enter a valid language tag, e.g. en, fr, zh-Hant.', 'free-library'),
                'error',
            );
            return;
        }
        setLanguageCodes((previous) => normalizeLanguageCodeList([...previous, normalized]));
        setCustomCode('');
    };

    const refreshRevisionAfterConflict = async (): Promise<boolean> => {
        const request = owner.request();
        if (!request) return false;
        try {
            const raw = await libraryReadRequest({
                path: `items/${owner.itemId}/bibliography?context=edit`,
                restUrl: owner.restUrl,
                headers: { 'X-WP-Nonce': owner.nonce },
                signal: request.signal,
            });
            if (!owner.current() || request.signal.aborted) return false;
            const fresh = readBibliography(raw, owner.itemId);
            if (fresh.expected_revision <= expectedRevision)
                throw new Error('Uncertain bibliography revision.');
            setExpectedRevision(fresh.expected_revision);
            notify(
                __(
                    'This bibliography changed elsewhere. Your edits were kept and the revision was refreshed; review and save again.',
                    'free-library',
                ),
                'error',
            );
            return true;
        } catch (error: unknown) {
            if (!owner.current() || request.signal.aborted) return false;
            if (isLibraryReadSessionError(error)) owner.refuse();
            else {
                setSaveUncertain(true);
                notify(
                    __(
                        'This bibliography changed elsewhere. Reload the editor and compare before saving.',
                        'free-library',
                    ),
                    'error',
                );
            }
            return false;
        } finally {
            owner.release(request);
        }
    };

    const save = async () => {
        if (!canChange()) return;
        if (!canEditBibliography) {
            notify(
                __('Save the item first, then record its translation source.', 'free-library'),
                'error',
            );
            return;
        }
        const seen = new Set<string>();
        for (const relation of relations) {
            if (missingSourceCitation(relation)) {
                notify(
                    __(
                        'An unknown or external source needs an explicit source citation.',
                        'free-library',
                    ),
                    'error',
                );
                return;
            }
            if (relation.source_item_id === 0 && relation.source_version_id !== 0) {
                notify(
                    __('An unknown or external source cannot pin a file version.', 'free-library'),
                    'error',
                );
                return;
            }
            if (
                relation.source_citation.length > MAX_SOURCE_CITATION_LENGTH ||
                relation.scope_note.length > MAX_SCOPE_NOTE_LENGTH ||
                relation.toc_citation.length > MAX_TOC_CITATION_LENGTH
            ) {
                notify(
                    __('One of the citation fields exceeds its maximum length.', 'free-library'),
                    'error',
                );
                return;
            }
            if (ownItemId > 0 && Number(relation.source_item_id) === ownItemId) {
                notify(__('A relation cannot point at the item itself.', 'free-library'), 'error');
                return;
            }
            const key = relationTupleKey(relation);
            if (seen.has(key)) {
                notify(__('Duplicate relations are not allowed.', 'free-library'), 'error');
                return;
            }
            seen.add(key);
        }
        if (
            provenance.prepared_by.length > MAX_PROVENANCE_FIELD_LENGTH ||
            provenance.supplied_by.length > MAX_PROVENANCE_FIELD_LENGTH ||
            provenance.authorisation.basis.length > MAX_PROVENANCE_FIELD_LENGTH ||
            provenance.authorisation.issuer.length > MAX_PROVENANCE_FIELD_LENGTH ||
            provenance.authorisation.evidence.length > MAX_PROVENANCE_FIELD_LENGTH ||
            provenance.review_scope.length > MAX_REVIEW_SCOPE_LENGTH
        ) {
            notify(__('A provenance field exceeds its maximum length.', 'free-library'), 'error');
            return;
        }
        if (rights.basis !== '' && !isStated(rights)) {
            notify(__('Say who gave the permission.', 'free-library'), 'error');
            return;
        }
        if (expectedRevision <= 0 || !Number.isSafeInteger(expectedRevision + 1)) {
            notify(
                __(
                    'The bibliography revision could not be loaded. Reload the editor before saving.',
                    'free-library',
                ),
                'error',
            );
            return;
        }
        const request = owner.request();
        if (!request) return;
        const submittedKeys = new Map(
            relations.map((relation) => [relationTupleKey(relation), relation.draftKey]),
        );
        saveOperation.current = request;
        const active = () =>
            owner.current() && saveOperation.current === request && !request.signal.aborted;
        setSaving(true);
        try {
            const response = await libraryRestTransport({
                path: `items/${owner.itemId}/bibliography?context=edit`,
                method: 'PATCH',
                restUrl: owner.restUrl,
                signal: request.signal,
                headers: { 'X-WP-Nonce': owner.nonce },
                data: bibliographyPayload({
                    relations,
                    provenance,
                    rights: sameRights(rights, savedRights) ? null : rights,
                    language_codes: languageCodes,
                    expected_revision: expectedRevision,
                }),
            });
            if (!active()) return;
            if (!response.ok) {
                const error = response.data;
                if (isLibraryReadSessionError(error)) {
                    owner.refuse();
                    return;
                }
                const code =
                    error && typeof error === 'object' && 'code' in error ? error.code : null;
                const errorStatus =
                    error &&
                    typeof error === 'object' &&
                    'data' in error &&
                    error.data &&
                    typeof error.data === 'object' &&
                    'status' in error.data
                        ? error.data.status
                        : null;
                if (
                    response.status === 409 &&
                    errorStatus === 409 &&
                    (code === 'bibliography_revision_conflict' || code === 'item_revision_conflict')
                ) {
                    await refreshRevisionAfterConflict();
                    return;
                }
                if (
                    response.status >= 400 &&
                    response.status < 500 &&
                    errorStatus === response.status &&
                    typeof code === 'string' &&
                    code !== ''
                ) {
                    const message =
                        error && typeof error === 'object' && 'message' in error
                            ? error.message
                            : null;
                    notify(
                        typeof message === 'string' && message.trim()
                            ? message
                            : __(
                                  'The bibliography changes were refused. Review the draft and try again.',
                                  'free-library',
                              ),
                        'error',
                    );
                    return;
                }
                throw new Error('Uncertain bibliography save.');
            }
            if (response.status !== 200) throw new Error('Unexpected bibliography response.');
            const result = readBibliography(response.data, owner.itemId);
            if (result.expected_revision !== expectedRevision + 1)
                throw new Error('Uncertain bibliography postimage.');
            const resultKeys = new Set(result.relations.map(relationTupleKey));
            if (resultKeys.size !== result.relations.length)
                throw new Error('Ambiguous bibliography postimage.');
            if (!active()) return;
            setExpectedRevision(result.expected_revision);
            setLanguageCodes(result.language_codes);
            setRelations(
                result.relations.map((relation) => ({
                    ...relation,
                    draftKey:
                        submittedKeys.get(relationTupleKey(relation)) ?? ++nextDraftKey.current,
                })),
            );
            setProvenance(result.provenance);
            setRights(result.rights);
            setSavedRights(result.rights);
            notify(__('These details are saved.', 'free-library'), 'success');
            onSaved?.({
                previousRevision: expectedRevision,
                expectedRevision: result.expected_revision,
                provenance: result.provenance,
                languageCodes: result.language_codes,
            });
        } catch {
            if (!active()) return;
            setSaveUncertain(true);
            notify(
                __(
                    'The bibliography save could not be confirmed. Reopen the item before saving again.',
                    'free-library',
                ),
                'error',
            );
        } finally {
            if (owner.owns() && saveOperation.current === request) setSaving(false);
            if (saveOperation.current === request) saveOperation.current = null;
            owner.release(request);
        }
    };

    return (
        <section
            aria-label={__('Translations, editions and rights', 'free-library')}
            className="mb-6 overflow-hidden rounded-xl border fl-border-border fl-bg-info-surface"
        >
            <button
                type="button"
                aria-expanded={open}
                aria-controls={`${idPrefix}-edition-details`}
                onClick={() => setOpen((value) => !value)}
                className="flex w-full items-center gap-3 p-4 text-left"
            >
                <Icon name="translation" className="text-xl fl-text-info" />
                <span className="flex-1">
                    <strong className="block fl-text-info">
                        {__('Translations, editions and rights', 'free-library')}
                    </strong>
                    <span className="text-xs fl-text-info">
                        {__(
                            'Link a translation to its original, record another edition of the same work, or say why the Library may publish it.',
                            'free-library',
                        )}
                    </span>
                </span>
                <Icon name={open ? 'arrow-up-alt2' : 'arrow-down-alt2'} className="fl-text-muted" />
            </button>
            {itemId && (
                <div className="border-t fl-border-border px-4 py-3 flex flex-wrap items-center justify-between gap-3">
                    <p className="text-sm fl-text-muted">
                        {__(
                            'Adding a translation of this work? Create an item with its own files and translator credits.',
                            'free-library',
                        )}
                    </p>
                    <Link
                        to={`/add-item?translation_of=${encodeURIComponent(String(itemId))}`}
                        className={`${secondaryButtonClass} fl-secondary-control`}
                    >
                        {__('Create translated edition', 'free-library')}
                    </Link>
                </div>
            )}
            {open && (
                <div
                    id={`${idPrefix}-edition-details`}
                    className="border-t fl-border-border fl-bg-surface p-4"
                >
                    {loading ? <div className="h-24 animate-pulse rounded fl-bg-sunken" /> : null}
                    {!loading && loadError && (
                        <p
                            role="alert"
                            className="mb-4 rounded-lg border fl-border-danger fl-bg-danger-surface p-3 text-sm fl-text-danger"
                        >
                            {loadError}
                            <button
                                type="button"
                                onClick={() => void load()}
                                className={`${secondaryButtonClass} mt-2`}
                            >
                                {__('Try again', 'free-library')}
                            </button>
                        </p>
                    )}
                    {saveUncertain && (
                        <div role="alert" className="mb-4 rounded border fl-border-border p-3">
                            <p>
                                {__(
                                    'The bibliography save could not be confirmed. Reopen the item before saving again.',
                                    'free-library',
                                )}
                            </p>
                            <p className="mt-2 text-sm">
                                {__(
                                    'Your draft is kept here. Open the latest version in a new tab to compare it before reopening this editor.',
                                    'free-library',
                                )}
                            </p>
                            <a
                                href={window.location.href}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="mt-2 inline-block text-sm font-semibold underline"
                            >
                                {__('Open latest version in a new tab', 'free-library')}
                            </a>
                            <button
                                type="button"
                                className={`${secondaryButtonClass} mt-3`}
                                onClick={() => navigate(0)}
                            >
                                {__('Reopen item', 'free-library')}
                            </button>
                        </div>
                    )}
                    <fieldset
                        disabled={loading || Boolean(loadError) || saving || saveUncertain}
                        hidden={loading || Boolean(loadError)}
                        className="min-w-0 border-0 p-0"
                    >
                        <fieldset className="mb-4 rounded-lg border fl-border-border p-3">
                            <legend className="px-1 text-xs font-bold uppercase fl-text-muted">
                                {__('Actual content languages', 'free-library')}
                            </legend>
                            <p className="mb-2 text-xs fl-text-muted">
                                {__(
                                    'Select the languages used in the document itself. Leave empty if unknown.',
                                    'free-library',
                                )}
                            </p>
                            {siteLanguages.length > 0 && (
                                <label
                                    className="block max-w-sm text-sm font-semibold"
                                    htmlFor={`${idPrefix}-add-language`}
                                >
                                    {__('Add content language', 'free-library')}
                                    <select
                                        id={`${idPrefix}-add-language`}
                                        value=""
                                        disabled={languageCodes.length >= MAX_LANGUAGE_CODES}
                                        onChange={(event) => toggleLanguageCode(event.target.value)}
                                        className="mt-1 block w-full rounded border fl-border-control-border fl-bg-surface p-2 font-normal"
                                    >
                                        <option value="">
                                            {__('Choose a language…', 'free-library')}
                                        </option>
                                        {siteLanguages.map((language) => {
                                            const code = language.code;
                                            if (!code) return null;
                                            return (
                                                <option
                                                    key={code}
                                                    value={code}
                                                    disabled={languageCodes.some(
                                                        (entry) =>
                                                            entry.toLowerCase() ===
                                                            String(code).toLowerCase(),
                                                    )}
                                                >
                                                    {language.label}
                                                </option>
                                            );
                                        })}
                                    </select>
                                </label>
                            )}
                            <details className="mt-3">
                                <summary className="cursor-pointer text-xs font-semibold fl-text-link">
                                    {__('Other language or regional variant', 'free-library')}
                                </summary>
                                <div className="mt-2 flex flex-wrap items-center gap-2">
                                    <label htmlFor={`${idPrefix}-custom-code`} className="sr-only">
                                        {__('Add a language tag', 'free-library')}
                                    </label>
                                    <input
                                        id={`${idPrefix}-custom-code`}
                                        value={customCode}
                                        onChange={(event) => setCustomCode(event.target.value)}
                                        onKeyDown={(event) => {
                                            if (event.key === 'Enter') {
                                                event.preventDefault();
                                                addCustomCode();
                                            }
                                        }}
                                        placeholder={__(
                                            'Add a tag, e.g. en, fr, zh-Hant',
                                            'free-library',
                                        )}
                                        className="w-56 rounded border fl-border-control-border p-2 text-sm"
                                    />
                                    <button
                                        type="button"
                                        onClick={addCustomCode}
                                        className={secondaryButtonClass}
                                    >
                                        {__('Add', 'free-library')}
                                    </button>
                                    {languageCodes.length > 0 && (
                                        <button
                                            type="button"
                                            onClick={() => setLanguageCodes([])}
                                            className="text-xs font-bold fl-text-muted underline"
                                        >
                                            {__('Mark language as unknown', 'free-library')}
                                        </button>
                                    )}
                                </div>
                            </details>
                            {languageCodes.length > 0 && (
                                <ul className="mt-2 flex flex-wrap gap-2">
                                    {languageCodes.map((code) => (
                                        <li
                                            key={code}
                                            className="inline-flex items-center gap-1 rounded-full border fl-border-border fl-bg-info-surface px-2 py-0.5 text-xs font-bold fl-text-info"
                                        >
                                            {siteLanguages.find(
                                                (language) =>
                                                    language.code.toLowerCase() ===
                                                    code.toLowerCase(),
                                            )?.label || languageLabel(code, code)}
                                            <button
                                                type="button"
                                                onClick={() => toggleLanguageCode(code)}
                                                aria-label={`${__('Remove', 'free-library')} ${code}`}
                                                className="font-bold underline"
                                            >
                                                ×
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            )}
                            {languageCodes.length >= MAX_LANGUAGE_CODES && (
                                <p className="mt-1 text-xs fl-text-warning">
                                    {__('At most 20 language codes are supported.', 'free-library')}
                                </p>
                            )}
                        </fieldset>
                        <h3 className="mb-1 text-sm font-bold fl-text-text">
                            {__('Related works', 'free-library')}
                        </h3>
                        <p className="mb-3 text-xs fl-text-muted">
                            {__(
                                'Add a source when this item is a translation, revision or adaptation. Ordinary works can leave this empty.',
                                'free-library',
                            )}
                        </p>
                        {relations.map((relation, index) => {
                            return (
                                <fieldset
                                    key={relation.draftKey}
                                    className="mb-4 rounded-lg border fl-border-border p-3"
                                >
                                    <legend className="px-1 text-xs font-bold uppercase fl-text-muted">
                                        {__('Related work', 'free-library')}{' '}
                                        {relations.length > 1 ? `#${index + 1}` : ''}
                                    </legend>
                                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                        <label
                                            className="block text-sm font-bold"
                                            htmlFor={`${idPrefix}-kind-${index}`}
                                        >
                                            {__('This item is a…', 'free-library')}
                                            <select
                                                id={`${idPrefix}-kind-${index}`}
                                                value={relation.relation_type}
                                                onChange={(event) =>
                                                    updateRelation(relation.draftKey, {
                                                        relation_type: event.target
                                                            .value as BibliographicRelationKind,
                                                    })
                                                }
                                                className="mt-1 w-full rounded border fl-border-control-border p-2 font-normal"
                                            >
                                                {RELATION_TYPES.map((kind) => (
                                                    <option key={kind.value} value={kind.value}>
                                                        {kind.label}
                                                    </option>
                                                ))}
                                            </select>
                                        </label>
                                        <div className="block text-sm font-bold">
                                            <span id={`${idPrefix}-source-${index}`}>
                                                {__('Original or source work', 'free-library')}
                                            </span>
                                            <div className="mt-1 font-normal">
                                                {relation.source_item_id > 0 ? (
                                                    <p className="flex flex-wrap items-center gap-2 rounded border fl-border-border fl-bg-sunken p-2 text-sm">
                                                        <span>
                                                            #{relation.source_item_id}
                                                            {sourceTitles[relation.source_item_id]
                                                                ? ` · ${sourceTitles[relation.source_item_id]}`
                                                                : ''}
                                                        </span>
                                                        <button
                                                            type="button"
                                                            className="font-bold fl-text-link underline"
                                                            onClick={() =>
                                                                updateRelation(relation.draftKey, {
                                                                    source_item_id: 0,
                                                                    source_version_id: 0,
                                                                })
                                                            }
                                                        >
                                                            {__('Change', 'free-library')}
                                                        </button>
                                                    </p>
                                                ) : (
                                                    <ItemAutocomplete
                                                        targetKey={relation.draftKey}
                                                        ariaLabel={__(
                                                            'Search source library items',
                                                            'free-library',
                                                        )}
                                                        placeholder={__(
                                                            'Search source title… (3+ characters)',
                                                            'free-library',
                                                        )}
                                                        excludeIds={
                                                            canEditBibliography
                                                                ? [Number(itemId)]
                                                                : []
                                                        }
                                                        onSelect={(selected) => {
                                                            if (
                                                                !canChange() ||
                                                                !currentRelations.current.some(
                                                                    (row) =>
                                                                        row.draftKey ===
                                                                            relation.draftKey &&
                                                                        row.source_item_id === 0,
                                                                )
                                                            )
                                                                return;
                                                            updateRelation(relation.draftKey, {
                                                                source_item_id: selected.id,
                                                                source_version_id: 0,
                                                            });
                                                            setSourceTitles((previous) => ({
                                                                ...previous,
                                                                [selected.id]: selected.title,
                                                            }));
                                                        }}
                                                    />
                                                )}
                                                {relation.source_item_id === 0 && (
                                                    <p className="mt-1 text-xs font-normal fl-text-muted">
                                                        {__(
                                                            'Search for a work in this library, or describe an external source in the citation below.',
                                                            'free-library',
                                                        )}
                                                    </p>
                                                )}
                                            </div>
                                        </div>
                                    </div>
                                    <div className="mt-3 grid grid-cols-1 gap-3">
                                        <label
                                            className="block text-sm font-bold"
                                            htmlFor={`${idPrefix}-citation-${index}`}
                                        >
                                            {relation.source_item_id === 0
                                                ? __(
                                                      'Source citation (required for unknown or external sources)',
                                                      'free-library',
                                                  )
                                                : __('Source citation (optional)', 'free-library')}
                                            <textarea
                                                id={`${idPrefix}-citation-${index}`}
                                                value={relation.source_citation}
                                                onChange={(event) =>
                                                    updateRelation(relation.draftKey, {
                                                        source_citation: event.target.value,
                                                    })
                                                }
                                                rows={2}
                                                maxLength={MAX_SOURCE_CITATION_LENGTH}
                                                className="mt-1 w-full rounded border fl-border-control-border p-2 font-normal"
                                                placeholder={__(
                                                    'Cite the source actually used, e.g. edition, printing, or shelfmark.',
                                                    'free-library',
                                                )}
                                            />
                                        </label>
                                    </div>
                                    <details className="mt-3">
                                        <summary className="cursor-pointer text-sm font-semibold fl-text-link">
                                            {__(
                                                'Edition, scope & citation details',
                                                'free-library',
                                            )}
                                        </summary>
                                        {relation.source_item_id > 0 && (
                                            <SourceVersionSelect
                                                key={relation.source_item_id}
                                                id={`${idPrefix}-version-${index}`}
                                                sourceId={relation.source_item_id}
                                                value={relation.source_version_id}
                                                owner={owner}
                                                onChange={(versionId) =>
                                                    updateRelation(relation.draftKey, {
                                                        source_version_id: versionId,
                                                    })
                                                }
                                            />
                                        )}
                                        <fieldset className="mt-3">
                                            <legend className="text-sm font-bold">
                                                {__('Source scope', 'free-library')}
                                            </legend>
                                            <div className="mt-1 flex flex-wrap gap-4 text-sm">
                                                {SCOPES.map((scope) => (
                                                    <label
                                                        key={scope.value}
                                                        htmlFor={`${idPrefix}-scope-${index}-${scope.value}`}
                                                        className="inline-flex items-center gap-1 font-normal"
                                                    >
                                                        <input
                                                            type="radio"
                                                            id={`${idPrefix}-scope-${index}-${scope.value}`}
                                                            name={`${idPrefix}-scope-${index}`}
                                                            checked={
                                                                relation.source_scope ===
                                                                scope.value
                                                            }
                                                            onChange={() =>
                                                                updateRelation(relation.draftKey, {
                                                                    source_scope: scope.value,
                                                                })
                                                            }
                                                        />
                                                        {scope.label}
                                                    </label>
                                                ))}
                                            </div>
                                        </fieldset>
                                        <div className="mt-3 grid grid-cols-1 gap-3">
                                            <label
                                                className="block text-sm font-bold"
                                                htmlFor={`${idPrefix}-scope-note-${index}`}
                                            >
                                                {__('Scope note (optional)', 'free-library')}
                                                <textarea
                                                    id={`${idPrefix}-scope-note-${index}`}
                                                    value={relation.scope_note}
                                                    onChange={(event) =>
                                                        updateRelation(relation.draftKey, {
                                                            scope_note: event.target.value,
                                                        })
                                                    }
                                                    rows={2}
                                                    maxLength={MAX_SCOPE_NOTE_LENGTH}
                                                    className="mt-1 w-full rounded border fl-border-control-border p-2 font-normal"
                                                    placeholder={__(
                                                        'What part of the source this record covers.',
                                                        'free-library',
                                                    )}
                                                />
                                            </label>
                                            <label
                                                className="block text-sm font-bold"
                                                htmlFor={`${idPrefix}-toc-${index}`}
                                            >
                                                {__(
                                                    'Table-of-contents citation (optional)',
                                                    'free-library',
                                                )}
                                                <textarea
                                                    id={`${idPrefix}-toc-${index}`}
                                                    value={relation.toc_citation}
                                                    onChange={(event) =>
                                                        updateRelation(relation.draftKey, {
                                                            toc_citation: event.target.value,
                                                        })
                                                    }
                                                    rows={2}
                                                    maxLength={MAX_TOC_CITATION_LENGTH}
                                                    className="mt-1 w-full rounded border fl-border-control-border p-2 font-normal"
                                                />
                                            </label>
                                        </div>
                                    </details>
                                    {canEditBibliography && (
                                        <button
                                            type="button"
                                            onClick={() => removeRelation(relation.draftKey)}
                                            className="mt-3 text-sm font-bold fl-text-danger underline"
                                        >
                                            {__('Remove related work', 'free-library')}
                                        </button>
                                    )}
                                </fieldset>
                            );
                        })}
                        {canEditBibliography && relations.length < MAX_RELATIONS && (
                            <button
                                type="button"
                                onClick={addRelation}
                                className="mb-4 text-sm font-bold fl-text-link underline"
                            >
                                {relations.length
                                    ? __('Add another related work', 'free-library')
                                    : __('Add related work', 'free-library')}
                            </button>
                        )}
                        {canEditBibliography && (
                            <div className="mb-4 max-w-xl">
                                <RightsChoice
                                    legend={__('Rights', 'free-library')}
                                    value={rights}
                                    onChange={setRights}
                                >
                                    <label
                                        htmlFor={`${idPrefix}-rights-unstated`}
                                        className="flex min-h-[44px] items-center gap-2.5 text-sm fl-text-text"
                                    >
                                        <input
                                            id={`${idPrefix}-rights-unstated`}
                                            type="radio"
                                            checked={rights.basis === ''}
                                            onChange={() => setRights(noRights())}
                                        />
                                        {__('Not stated', 'free-library')}
                                    </label>
                                </RightsChoice>
                            </div>
                        )}
                        <details className="mb-4 rounded-lg border fl-border-border p-3">
                            <summary className="cursor-pointer text-sm font-semibold fl-text-link">
                                {__('Provenance & permissions (optional)', 'free-library')}
                            </summary>
                            <div className="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <p className="text-xs fl-text-muted sm:col-span-2">
                                    {__(
                                        'These provenance details are shown publicly on the record. Keep them factual and never enter confidential notes.',
                                        'free-library',
                                    )}
                                </p>
                                <label
                                    className="block text-sm font-bold"
                                    htmlFor={`${idPrefix}-supplied-by`}
                                >
                                    {__('Supplied by', 'free-library')}
                                    <input
                                        id={`${idPrefix}-supplied-by`}
                                        value={provenance.supplied_by}
                                        onChange={(event) =>
                                            setProvenance((previous) => ({
                                                ...previous,
                                                supplied_by: event.target.value,
                                            }))
                                        }
                                        maxLength={MAX_PROVENANCE_FIELD_LENGTH}
                                        className="mt-1 w-full rounded border fl-border-control-border p-2 font-normal"
                                    />
                                </label>
                                <label
                                    className="block text-sm font-bold"
                                    htmlFor={`${idPrefix}-prepared-by`}
                                >
                                    {__('Prepared by', 'free-library')}
                                    <input
                                        id={`${idPrefix}-prepared-by`}
                                        value={provenance.prepared_by}
                                        onChange={(event) =>
                                            setProvenance((previous) => ({
                                                ...previous,
                                                prepared_by: event.target.value,
                                            }))
                                        }
                                        maxLength={MAX_PROVENANCE_FIELD_LENGTH}
                                        className="mt-1 w-full rounded border fl-border-control-border p-2 font-normal"
                                    />
                                </label>
                                <label
                                    className="block text-sm font-bold"
                                    htmlFor={`${idPrefix}-auth-basis`}
                                >
                                    {__('Authorisation basis', 'free-library')}
                                    <input
                                        id={`${idPrefix}-auth-basis`}
                                        value={provenance.authorisation.basis}
                                        onChange={(event) =>
                                            setProvenance((previous) => ({
                                                ...previous,
                                                authorisation: {
                                                    ...previous.authorisation,
                                                    basis: event.target.value,
                                                },
                                            }))
                                        }
                                        maxLength={MAX_PROVENANCE_FIELD_LENGTH}
                                        className="mt-1 w-full rounded border fl-border-control-border p-2 font-normal"
                                        placeholder={__(
                                            'e.g. licence, public domain.',
                                            'free-library',
                                        )}
                                    />
                                </label>
                                <label
                                    className="block text-sm font-bold"
                                    htmlFor={`${idPrefix}-auth-issuer`}
                                >
                                    {__('Authorisation issuer', 'free-library')}
                                    <input
                                        id={`${idPrefix}-auth-issuer`}
                                        value={provenance.authorisation.issuer}
                                        onChange={(event) =>
                                            setProvenance((previous) => ({
                                                ...previous,
                                                authorisation: {
                                                    ...previous.authorisation,
                                                    issuer: event.target.value,
                                                },
                                            }))
                                        }
                                        maxLength={MAX_PROVENANCE_FIELD_LENGTH}
                                        className="mt-1 w-full rounded border fl-border-control-border p-2 font-normal"
                                    />
                                </label>
                                <label
                                    className="block text-sm font-bold"
                                    htmlFor={`${idPrefix}-auth-evidence`}
                                >
                                    {__('Authorisation evidence (shown publicly)', 'free-library')}
                                    <input
                                        id={`${idPrefix}-auth-evidence`}
                                        value={provenance.authorisation.evidence}
                                        onChange={(event) =>
                                            setProvenance((previous) => ({
                                                ...previous,
                                                authorisation: {
                                                    ...previous.authorisation,
                                                    evidence: event.target.value,
                                                },
                                            }))
                                        }
                                        maxLength={MAX_PROVENANCE_FIELD_LENGTH}
                                        className="mt-1 w-full rounded border fl-border-control-border p-2 font-normal"
                                        placeholder={__(
                                            'e.g. licence reference — never private contact details.',
                                            'free-library',
                                        )}
                                    />
                                </label>
                                <label
                                    className="block text-sm font-bold"
                                    htmlFor={`${idPrefix}-review-scope`}
                                >
                                    {__('Review scope (shown publicly)', 'free-library')}
                                    <textarea
                                        id={`${idPrefix}-review-scope`}
                                        value={provenance.review_scope}
                                        onChange={(event) =>
                                            setProvenance((previous) => ({
                                                ...previous,
                                                review_scope: event.target.value,
                                            }))
                                        }
                                        rows={2}
                                        maxLength={MAX_REVIEW_SCOPE_LENGTH}
                                        className="mt-1 w-full rounded border fl-border-control-border p-2 font-normal"
                                        placeholder={__(
                                            'e.g. full text checked against source — no confidential notes.',
                                            'free-library',
                                        )}
                                    />
                                </label>
                            </div>
                        </details>
                        <p className="mb-3 text-xs fl-text-muted">
                            {__(
                                'These changes are saved separately from the item details. Add translators in Authors & Contributors; keep PDF and EPUB files of the same edition together in Content.',
                                'free-library',
                            )}
                        </p>
                        {canEditBibliography && (
                            <button
                                type="button"
                                onClick={save}
                                disabled={saving || loading || Boolean(loadError) || saveUncertain}
                                className={primaryButtonClass}
                            >
                                {saving
                                    ? __('Saving…', 'free-library')
                                    : __('Save these details', 'free-library')}
                            </button>
                        )}
                    </fieldset>
                </div>
            )}
        </section>
    );
};

const TranslationBibliographyPanel = (props: TranslationBibliographyPanelProps) => {
    const settings = useSettings();
    const restUrl = settings.rest_url;
    const scope = JSON.stringify([
        props.itemId ?? null,
        props.translationOfId ?? null,
        props.mediaType ?? null,
        props.logicalArchetype ?? null,
        restUrl,
    ]);
    return <BibliographyEditor key={scope} {...props} restUrl={restUrl} />;
};

export default TranslationBibliographyPanel;
