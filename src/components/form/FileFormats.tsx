import { useId, useLayoutEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { Link } from 'react-router-dom';
import SmartFileUploader from './SmartFileUploader';
import LanguagePicker from './LanguagePicker';
import CoverSelectionModal from '../modals/CoverSelectionModal';
import { secondaryButtonClass } from '../ui/buttonStyles';
import { useSettings } from '../../contexts/SettingsContext';
import { useNotifications } from '../../contexts/NotificationsContext';
import {
    isCurrentEditorSession,
    readEditorSession,
    type EditorSession,
} from '../../utils/editorSession';
import { isLegacyTranslatedDocumentVersion } from '../../translation/resourceTranslation';
import type { EditionRecord } from '../../editions/edition';
import { EditionNote } from './EditionNote';
import { FileOriginNote } from './OriginNotes';
import type { Origin } from './origins';
import { useDraftRows } from '../../hooks/useDraftRows';
import { isWithdrawnFromReaders } from '../../utils/readerWithdrawal';
import { useCopyIntoLibrary } from './useCopyIntoLibrary';
import { useFileReaderOffer, type FileReaderOfferContext } from './useFileReaderOffer';

export interface FileFormat {
    id?: number | undefined;
    format: string; // e.g. 'pdf', 'epub'
    file_type?: string;
    // Edit history may contain unsupported values; controls only offer current choices.
    version_role?: string;
    source_type: string;
    source_value: string;
    /** The file of a linked version is no longer there, or its source was removed. */
    file_gone?: boolean;
    file_url?: string;
    file_name?: string | undefined;
    is_encrypted?: boolean | number;
    original_filename?: string | undefined;
    language_code?: string | null;
    variant_label?: string;
    is_primary?: boolean | number;
    timeline_group?: string;
    readiness_status?: string;
    playback_compatible?: boolean | number;
    provider_managed?: boolean | number;
    superseded_by?: number;
    source_metadata?: unknown;
    /** Where the saved file came from; the form only shows it. */
    origin?: Origin | null;
    /** Set for a saved file that a program made; the form only shows it. */
    edition?: EditionRecord;
}

interface FileFormatsProps {
    formats: FileFormat[];
    onChange: (formats: FileFormat[]) => void;
    onCoverSelect?: (cover: { id: string | number; url: string }) => void;
    videoVariantsOnly?: boolean;
    /**
     * Ordinary document authoring: new translated_document files are not
     * offered (new translations are separate related items with main
     * format versions). Legacy rows stay visible with a review label.
     * Video/audio derivative authoring leaves this true.
     */
    allowTranslatedDocumentRole?: boolean;
    /** Own item id, to link legacy rows at the translated-edition action. */
    translationSourceItemId?: number;
    /** Saved-item context for withdrawing files from readers; absent while adding an item. */
    readerOffer?: FileReaderOfferContext | undefined;
}

interface CoverPreview {
    row: FileFormat;
    images: { id: string; url: string }[];
    session: EditorSession;
    restUrl: string | undefined;
}

const FileFormats = ({
    formats,
    onChange,
    onCoverSelect,
    videoVariantsOnly = false,
    allowTranslatedDocumentRole = true,
    translationSourceItemId = 0,
    readerOffer,
}: FileFormatsProps) => {
    const idPrefix = useId();
    const draft = useDraftRows(formats, onChange);
    const offer = useFileReaderOffer(readerOffer);
    const { copyingId, canCopy, copy } = useCopyIntoLibrary(readerOffer);
    /** One change to a saved file at a time: each goes by the item revision it began with. */
    const changing = offer.pendingId !== null || copyingId !== null;
    const [coverPreview, setCoverPreview] = useState<CoverPreview | null>(null);
    const activePreview = useRef<CoverPreview | null>(null);

    const settings = useSettings();
    const { notify } = useNotifications();
    const { isLoggedIn, userId, nonce } = readEditorSession(settings);
    const restUrl = settings?.rest_url;
    useLayoutEffect(() => {
        activePreview.current = null;
        setCoverPreview(null);
        return () => {
            activePreview.current = null;
        };
    }, [isLoggedIn, userId, nonce, restUrl]);
    // Robust check for GDrive Only setting
    const gdriveOnlyValue = String(settings?.gdrive_only_uploads ?? '').toLowerCase();
    const gdriveOnly = gdriveOnlyValue === '1' || gdriveOnlyValue === 'true';

    // Hardcoded common formats for now
    const availableFormats = videoVariantsOnly
        ? [{ value: 'MP4', label: __('MP4 video', 'free-library') }]
        : [
              { value: 'pdf', label: 'PDF' },
              { value: 'epub', label: 'EPUB' },
              { value: 'mobi', label: 'MOBI' },
              { value: 'azw3', label: 'AZW3' },
              { value: 'djvu', label: 'DjVu' },
              { value: 'audio', label: __('Audio', 'free-library') },
              { value: 'video', label: __('Video', 'free-library') },
              { value: 'other', label: __('Other', 'free-library') },
          ];

    const addFormat = () => {
        // Determine default source based on settings
        const defaultSource = videoVariantsOnly
            ? 'youtube'
            : gdriveOnly && settings?.gdrive_enabled
              ? 'google_drive'
              : 'media_library_id';

        // Read global encryption setting
        const defaultEncrypt = !!settings?.encryption_enabled_globally;

        draft.append({
            format: videoVariantsOnly ? 'MP4' : 'pdf',
            source_type: defaultSource,
            source_value: '',
            is_encrypted: defaultEncrypt,
            version_role: videoVariantsOnly ? 'dub' : 'main',
            timeline_group: 'original',
            readiness_status: 'ready',
        });
    };

    const removeFormat = (row: FileFormat) => draft.remove(row);

    const updateFormat = <K extends keyof FileFormat>(
        row: FileFormat,
        field: K,
        value: FileFormat[K],
    ) => draft.update(row, { [field]: value });

    const updateSource = (row: FileFormat, value: string) => {
        if (
            value === 'file' ||
            value === 'local_file' ||
            value === 'media_library_id' ||
            value === 'google_drive' ||
            value === 'youtube' ||
            value === 'url'
        )
            // Another file or address: what is known of the one before says nothing about it.
            draft.update(row, { source_type: value, origin: null });
    };
    const updateRole = (row: FileFormat, value: string) => {
        if (
            value === 'main' ||
            value === 'dub' ||
            value === 'subtitle' ||
            value === 'transcript' ||
            value === 'translated_document'
        )
            updateFormat(row, 'version_role', value);
    };

    const updateFormatBatch = (row: FileFormat, updates: Partial<FileFormat>) =>
        draft.update(row, updates);

    const handleCoverSelection = async (selectedId: string | number | null) => {
        const preview = coverPreview;
        if (!preview || activePreview.current !== preview) return;
        // Retire synchronously, before a callback or cleanup can reenter the dialog.
        activePreview.current = null;
        setCoverPreview(null);
        const current = () => {
            const row = draft.current(preview.row);
            return (
                row !== undefined &&
                row.id === preview.row.id &&
                row.source_type === preview.row.source_type &&
                row.source_value === preview.row.source_value &&
                isCurrentEditorSession(preview.session) &&
                window.freeLibrarySettings?.rest_url === preview.restUrl
            );
        };
        if (!current()) return;
        const selected = preview.images.find((image) => image.id === selectedId);
        if (selectedId !== null && !selected) return;
        try {
            if (selected && onCoverSelect) onCoverSelect({ id: selected.id, url: selected.url });
        } catch {
            if (current())
                notify(
                    __(
                        'The cover could not be applied. Check this draft before choosing it again.',
                        'free-library',
                    ),
                    'error',
                );
            return;
        }

        if (!current() || activePreview.current !== null) return;
        try {
            await apiFetch({
                path: 'uploads/previews',
                method: 'DELETE',
                headers: { 'X-WP-Nonce': preview.session.nonce },
                data: {
                    all_ids: preview.images.map((image) => image.id),
                    selected_id: selectedId || 0,
                },
            });
        } catch {
            if (current() && activePreview.current === null)
                notify(__('Preview cleanup could not be confirmed.', 'free-library'), 'error');
        }
    };

    return (
        <div className="space-y-4">
            <h3 className="text-lg font-medium">
                {videoVariantsOnly
                    ? __('Dubbed video variants', 'free-library')
                    : __('Files', 'free-library')}
            </h3>
            <p className="text-sm fl-text-muted">
                {videoVariantsOnly
                    ? __(
                          'Add a complete YouTube upload or MP4 for each dubbed language. Keep the original timeline unless the dub is a different edit.',
                          'free-library',
                      )
                    : __(
                          'Add one or more files for this item. For example, you can upload both a PDF and an EPUB version of the same book.',
                          'free-library',
                      )}
            </p>

            {formats.map((format, index) => (
                <div
                    key={draft.key(format)}
                    className="p-4 border fl-border-border rounded fl-bg-sunken relative"
                >
                    <div className="flex justify-between items-start mb-4">
                        <h4 className="font-medium">
                            {__('File', 'free-library')} {index + 1}
                        </h4>
                        <div className="flex items-center gap-4">
                            {offer.canWithdraw(format) && (
                                <button
                                    type="button"
                                    className="text-sm font-medium fl-text-link hover:fl-text-link-hover disabled:opacity-50"
                                    disabled={changing}
                                    onClick={() => void offer.run(format, 'withdraw')}
                                >
                                    {__(
                                        /* translators: Readers are the people who read Library items, not reading collections. */
                                        'Withdraw from readers',
                                        'free-library',
                                    )}
                                </button>
                            )}
                            <button
                                type="button"
                                className="fl-text-danger hover:text-red-800"
                                onClick={() => removeFormat(format)}
                            >
                                &times; {__('Remove', 'free-library')}
                            </button>
                        </div>
                    </div>

                    {isWithdrawnFromReaders(format) && (
                        <div className="mb-4 rounded-lg border fl-border-border fl-bg-surface p-3 text-sm">
                            <strong className="block">
                                {__(
                                    /* translators: Readers are the people who read Library items, not reading collections. */
                                    'Withdrawn from readers',
                                    'free-library',
                                )}
                            </strong>
                            <span className="mt-1 block text-xs fl-text-muted">
                                {__(
                                    'Item pages, the catalogue and new course links do not offer this file. Courses that already use it still open it.',
                                    'free-library',
                                )}
                            </span>
                            {offer.canReinstate(format) && (
                                <button
                                    type="button"
                                    className="mt-1 text-xs font-bold fl-text-link underline disabled:opacity-50"
                                    disabled={changing}
                                    onClick={() => void offer.run(format, 'reinstate')}
                                >
                                    {__(
                                        /* translators: Readers are the people who read Library items, not reading collections. */
                                        'Offer to readers again',
                                        'free-library',
                                    )}
                                </button>
                            )}
                        </div>
                    )}

                    {format.edition && (
                        <EditionNote
                            edition={format.edition}
                            waiting={format.readiness_status === 'waiting'}
                            versionId={Number(format.id)}
                            sourceName={
                                formats.find(
                                    ({ id }) => Number(id) === format.edition?.source_version_id,
                                )?.original_filename ?? ''
                            }
                            context={readerOffer}
                            disabled={changing}
                        />
                    )}

                    {!allowTranslatedDocumentRole && isLegacyTranslatedDocumentVersion(format) && (
                        <div className="mb-4 rounded-lg border fl-border-border fl-bg-warning-surface p-3 text-sm fl-text-warning">
                            <strong className="block">
                                {__('Translated document (legacy file)', 'free-library')}
                            </strong>
                            <span className="mt-1 block text-xs">
                                {__(
                                    'Kept for reading and source review; its role is locked. New translations are separate records.',
                                    'free-library',
                                )}
                            </span>
                            {translationSourceItemId > 0 ? (
                                <Link
                                    to={`/add-item?translation_of=${translationSourceItemId}`}
                                    className="mt-1 inline-block text-xs font-bold fl-text-link underline"
                                >
                                    {__('Create translated edition', 'free-library')}
                                </Link>
                            ) : (
                                <span className="mt-1 block text-xs">
                                    {__(
                                        'Use Create translated edition once this record is saved.',
                                        'free-library',
                                    )}
                                </span>
                            )}
                        </div>
                    )}

                    <div className="mb-4">
                        <label
                            htmlFor={`${idPrefix}-format-${index}`}
                            className="block text-sm font-medium mb-1"
                        >
                            {__('Format', 'free-library')}
                        </label>
                        <select
                            id={`${idPrefix}-format-${index}`}
                            value={format.format}
                            onChange={(e) => updateFormat(format, 'format', e.target.value)}
                            className="w-full p-2 border fl-border-control-border rounded"
                        >
                            {availableFormats.map((f) => (
                                <option key={f.value} value={f.value}>
                                    {f.label}
                                </option>
                            ))}
                        </select>
                    </div>

                    {/* A linked file's source is fixed: it is removed, never switched. */}
                    {format.source_type !== 'source_object' && (
                        <div className="mb-4">
                            <label
                                htmlFor={`${idPrefix}-source-type-${index}`}
                                className="block text-sm font-medium mb-1"
                            >
                                {__('Source Type', 'free-library')}
                            </label>
                            <select
                                id={`${idPrefix}-source-type-${index}`}
                                value={
                                    format.source_type === 'file'
                                        ? 'local_file'
                                        : format.source_type
                                }
                                onChange={(e) => updateSource(format, e.target.value)}
                                className="w-full p-2 border fl-border-control-border rounded"
                            >
                                {!gdriveOnly && (
                                    <option value="media_library_id">
                                        {__('Media Library', 'free-library')}
                                    </option>
                                )}
                                <option value="local_file">
                                    {__('File upload', 'free-library')}
                                </option>
                                {settings?.gdrive_enabled && (
                                    <option value="google_drive">
                                        {__('Google Drive', 'free-library')}
                                    </option>
                                )}
                                {videoVariantsOnly && (
                                    <option value="youtube">{__('YouTube', 'free-library')}</option>
                                )}
                                <option value="url">{__('URL', 'free-library')}</option>
                            </select>
                        </div>
                    )}
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                        <div>
                            <LanguagePicker
                                label={__('Language', 'free-library')}
                                includeMultilingual={
                                    !videoVariantsOnly && !allowTranslatedDocumentRole
                                }
                                value={format.language_code || ''}
                                onChange={(code) => updateFormat(format, 'language_code', code)}
                                className="text-sm"
                            />
                            <p className="text-[10px] fl-text-muted mt-1">
                                {format.language_code === 'mul'
                                    ? __(
                                          'List the languages actually present in this file under Document details. Keep separate translations as separate Library items.',
                                          'free-library',
                                      )
                                    : __('Leave empty if same as main item.', 'free-library')}
                            </p>
                        </div>
                        <div>
                            <label
                                htmlFor={`${idPrefix}-variant-${index}`}
                                className="block text-xs font-bold fl-text-muted uppercase mb-1"
                            >
                                {__('Label / Variant', 'free-library')}
                            </label>
                            <input
                                id={`${idPrefix}-variant-${index}`}
                                type="text"
                                value={format.variant_label || ''}
                                onChange={(e) =>
                                    updateFormat(format, 'variant_label', e.target.value)
                                }
                                className="w-full p-2 border fl-border-control-border rounded text-sm"
                                placeholder={__("e.g. Director's Cut", 'free-library')}
                            />
                        </div>
                    </div>

                    {(settings?.features?.variant_player || videoVariantsOnly) && (
                        <div className="mb-4 grid grid-cols-1 gap-4 rounded border fl-border-border fl-bg-selection p-3 md:grid-cols-2">
                            {!allowTranslatedDocumentRole &&
                            isLegacyTranslatedDocumentVersion(format) ? (
                                <div>
                                    <span className="mb-1 block text-xs font-bold uppercase fl-text-muted">
                                        {__('Media role', 'free-library')}
                                    </span>
                                    <p className="w-full rounded border fl-border-border fl-bg-sunken p-2 text-sm fl-text-muted">
                                        {__('Translated document (legacy)', 'free-library')}
                                    </p>
                                </div>
                            ) : (
                                <div>
                                    <label
                                        htmlFor={`${idPrefix}-media-role-${index}`}
                                        className="mb-1 block text-xs font-bold uppercase fl-text-muted"
                                    >
                                        {__('Media role', 'free-library')}
                                    </label>
                                    <select
                                        id={`${idPrefix}-media-role-${index}`}
                                        value={
                                            format.version_role ||
                                            (videoVariantsOnly ? 'dub' : 'main')
                                        }
                                        onChange={(event) => updateRole(format, event.target.value)}
                                        disabled={videoVariantsOnly}
                                        className="w-full rounded border fl-border-control-border fl-bg-surface p-2 text-sm disabled:fl-bg-sunken"
                                    >
                                        <option value="main">{__('Main', 'free-library')}</option>
                                        <option value="dub">
                                            {__('Dubbed video', 'free-library')}
                                        </option>
                                        <option value="subtitle">
                                            {__('Subtitles', 'free-library')}
                                        </option>
                                        <option value="transcript">
                                            {__('Transcript', 'free-library')}
                                        </option>
                                        {allowTranslatedDocumentRole && (
                                            <option value="translated_document">
                                                {__('Translated document', 'free-library')}
                                            </option>
                                        )}
                                    </select>
                                </div>
                            )}
                            <div>
                                <label
                                    htmlFor={`${idPrefix}-timeline-${index}`}
                                    className="mb-1 block text-xs font-bold uppercase fl-text-muted"
                                >
                                    {__('Timeline group', 'free-library')}
                                </label>
                                <input
                                    id={`${idPrefix}-timeline-${index}`}
                                    value={format.timeline_group || 'original'}
                                    onChange={(event) =>
                                        updateFormat(format, 'timeline_group', event.target.value)
                                    }
                                    className="w-full rounded border fl-border-control-border fl-bg-surface p-2 text-sm"
                                    placeholder="original"
                                />
                            </div>
                            {['main', 'dub'].includes(
                                format.version_role || (videoVariantsOnly ? 'dub' : 'main'),
                            ) && (
                                <label
                                    htmlFor={`${idPrefix}-different-edit-${index}`}
                                    className="flex items-center gap-2 text-sm fl-text-text md:col-span-2"
                                >
                                    <input
                                        id={`${idPrefix}-different-edit-${index}`}
                                        type="checkbox"
                                        checked={Boolean(
                                            (format.timeline_group || 'original') !== 'original',
                                        )}
                                        onChange={(event) =>
                                            updateFormat(
                                                format,
                                                'timeline_group',
                                                event.target.checked
                                                    ? `recut-${format.language_code || 'und'}-${format.id || index + 1}`
                                                    : 'original',
                                            )
                                        }
                                    />
                                    <span>
                                        <strong>
                                            {__('Different edit/timing', 'free-library')}
                                        </strong>{' '}
                                        — {__('requires its own subtitles', 'free-library')}
                                    </span>
                                </label>
                            )}
                        </div>
                    )}

                    <div>
                        <div className="flex justify-between items-center mb-1">
                            {['url', 'youtube'].includes(format.source_type) ? (
                                <label
                                    htmlFor={`${idPrefix}-source-value-${index}`}
                                    className="block text-sm font-medium"
                                >
                                    {__('File', 'free-library')}
                                </label>
                            ) : (
                                <span className="block text-sm font-medium">
                                    {__('File', 'free-library')}
                                </span>
                            )}
                        </div>

                        {format.source_type === 'source_object' ? (
                            <>
                                {format.original_filename && (
                                    <p className="m-0 text-sm break-words">
                                        {format.original_filename}
                                    </p>
                                )}
                                <p role="status" className="m-0 text-sm fl-text-muted">
                                    {copyingId !== null && copyingId === format.id
                                        ? __(
                                              'Copying the file into the Library. Leave this page open; a large file takes some minutes.',
                                              'free-library',
                                          )
                                        : format.file_gone
                                          ? __(
                                                'The file is gone. Add another one, then remove this one.',
                                                'free-library',
                                            )
                                          : __(
                                                'The Library reads this file from a source.',
                                                'free-library',
                                            )}
                                </p>
                                {canCopy(format) && copyingId !== format.id && (
                                    <button
                                        type="button"
                                        className={`${secondaryButtonClass} mt-3`}
                                        disabled={changing}
                                        onClick={() => void copy(format)}
                                    >
                                        {__('Copy into the Library', 'free-library')}
                                    </button>
                                )}
                            </>
                        ) : ['url', 'youtube'].includes(format.source_type) ? (
                            <input
                                id={`${idPrefix}-source-value-${index}`}
                                type="text"
                                value={format.source_value}
                                onChange={(e) =>
                                    updateFormatBatch(format, {
                                        source_value: e.target.value,
                                        origin: null,
                                    })
                                }
                                className="w-full p-2 border fl-border-control-border rounded"
                                placeholder={
                                    format.source_type === 'youtube'
                                        ? __('YouTube ID or URL', 'free-library')
                                        : 'https://'
                                }
                            />
                        ) : (
                            <SmartFileUploader
                                key={JSON.stringify([
                                    format.id,
                                    format.source_type,
                                    format.source_value,
                                ])}
                                currentFilename={format.original_filename}
                                onUploadComplete={(res) => {
                                    const applied = updateFormatBatch(format, {
                                        id: res.file_id,
                                        original_filename: res.original_filename,
                                        source_type: 'file', // The backend resolves generic upload storage.
                                        origin: null,
                                    });
                                    const row = draft.current(format);
                                    if (!applied || !row) return;
                                    if (res.previews && res.previews.length > 0) {
                                        const preview: CoverPreview = {
                                            row,
                                            images: res.previews,
                                            session: { isLoggedIn, userId, nonce },
                                            restUrl,
                                        };
                                        activePreview.current = preview;
                                        setCoverPreview(preview);
                                    } else if (res.thumbnail_path && onCoverSelect) {
                                        onCoverSelect({
                                            id: res.thumbnail_path,
                                            url: res.thumbnail_url || '',
                                        });
                                    }
                                }}
                                onRemove={() =>
                                    updateFormatBatch(format, {
                                        id: undefined,
                                        original_filename: '',
                                        origin: null,
                                    })
                                }
                            />
                        )}
                        <FileOriginNote origin={format.origin} />
                    </div>
                </div>
            ))}

            <button type="button" className="button" onClick={addFormat}>
                {videoVariantsOnly
                    ? __('Add dubbed video', 'free-library')
                    : __('Add File', 'free-library')}
            </button>

            <CoverSelectionModal
                isOpen={coverPreview !== null}
                onClose={() => handleCoverSelection(null)}
                previews={coverPreview?.images ?? []}
                onSelect={(id) => handleCoverSelection(id)}
            />
        </div>
    );
};

export default FileFormats;
