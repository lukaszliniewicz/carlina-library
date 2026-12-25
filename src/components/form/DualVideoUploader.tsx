import { useId, useState, useRef, useLayoutEffect } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { useResumableUpload } from '../../hooks/useResumableUpload';
import { useSmartUpload } from '../../hooks/useSmartUpload';
import {
    isSilentUploadStop,
    uploadCommandError,
    useUploadCommand,
    type UploadRun,
} from '../../hooks/useUploadCommand';
import SmartFileUploader from './SmartFileUploader';
import LanguagePicker from './LanguagePicker';
import { useSettings } from '../../contexts/SettingsContext';
import { useNotifications } from '../../contexts/NotificationsContext';
import Icon from '../Icon';
import { FileOriginNote } from './OriginNotes';
import type { Origin } from './origins';
import type { EditorTextTrack, VideoMediaChanges } from '../../utils/editorMedia';
import { useDraftRows } from '../../hooks/useDraftRows';

interface DualVideoUploaderProps {
    title: string;
    description?: string;
    onIdsChange: (ids: VideoMediaChanges) => void;
    subtitles: EditorTextTrack[];
    onSubtitlesChange: (subs: EditorTextTrack[]) => void;
    transcripts?: EditorTextTrack[];
    onTranscriptsChange?: (trans: EditorTextTrack[]) => void;
    currentYoutubeId?: string | undefined;
    currentFileId?: number | undefined; // Replaces currentGdriveId / currentMediaId
    currentFileName?: string | undefined;
    currentFileOrigin?: Origin | null | undefined;
    visibility?: 'public' | 'private';
}

const DualVideoUploader = ({
    title,
    description,
    onIdsChange,
    subtitles,
    onSubtitlesChange,
    transcripts = [],
    onTranscriptsChange = () => {},
    currentYoutubeId,
    currentFileId,
    currentFileName,
    currentFileOrigin = null,
    visibility = 'public',
}: DualVideoUploaderProps) => {
    const idPrefix = useId();
    const subtitleRows = useDraftRows(subtitles, onSubtitlesChange);
    const transcriptRows = useDraftRows(transcripts, onTranscriptsChange);

    const fileInputRef = useRef<HTMLInputElement>(null);
    const [file, setFile] = useState<File | null>(null);
    const selectedFile = useRef<File | null>(null);
    const completedLegs = useRef({ youtube: false, file: false });
    const command = useUploadCommand();
    const latest = useRef({ onIdsChange, currentYoutubeId, currentFileId, currentFileName });
    useLayoutEffect(() => {
        latest.current = { onIdsChange, currentYoutubeId, currentFileId, currentFileName };
    }, [onIdsChange, currentYoutubeId, currentFileId, currentFileName]);
    const [activeTab, setActiveTab] = useState<'subtitles' | 'transcripts'>('subtitles');

    // Upload Hooks
    const {
        upload: ytUpload,
        isUploading: isYtUploading,
        progress: ytProgress,
        cancel: cancelYoutube,
    } = useResumableUpload();
    const {
        upload: smartUpload,
        isUploading: isSmartUploading,
        progress: smartProgress,
        cancel: cancelSmart,
    } = useSmartUpload();

    const settings = useSettings();
    const { notify } = useNotifications();
    const streamProvider = settings?.video_stream_provider || 'youtube';
    // The stored setting may name a provider this install cannot use; offer
    // only what is available, and say which one that is on the card.
    const youtubeAvailable = streamProvider === 'youtube' && Boolean(settings?.youtube_enabled);
    const configuredArchiveProvider = settings?.video_archive_provider || 'google_drive';
    const archiveProvider =
        configuredArchiveProvider === 'google_drive' && !settings?.gdrive_enabled
            ? 'local'
            : configuredArchiveProvider;

    const [doYoutube, setDoYoutube] = useState(youtubeAvailable);
    const [doSourceFile, setDoSourceFile] = useState(true);

    const busy = command.isUploading || isYtUploading || isSmartUploading;
    const cancelUpload = () => {
        command.cancel();
        cancelYoutube();
        cancelSmart();
        selectedFile.current = null;
        completedLegs.current = { youtube: false, file: false };
        setFile(null);
    };
    const handleFileSelect = (e: React.ChangeEvent<HTMLInputElement>) => {
        const selected = e.target.files?.[0];
        if (!selected || busy || !command.current()) return;
        selectedFile.current = selected;
        completedLegs.current = { youtube: false, file: false };
        setFile(selected);
    };

    const startUpload = async () => {
        if (!file || selectedFile.current !== file) return;
        let run: UploadRun;
        try {
            run = command.begin();
        } catch {
            return;
        }
        const previous = latest.current;
        const uploads: Array<
            { leg: 'youtube'; result: Promise<string> } | { leg: 'file'; result: Promise<number> }
        > = [];
        try {
            if (doYoutube && youtubeAvailable && !completedLegs.current.youtube) {
                uploads.push({
                    leg: 'youtube',
                    result: ytUpload(file, 'youtube', {
                        title,
                        ...(description === undefined ? {} : { description }),
                        privacy_status: 'unlisted',
                    }).then((res) => res.id),
                });
            }
            if (doSourceFile && !completedLegs.current.file) {
                uploads.push({
                    leg: 'file',
                    result: smartUpload(file, {
                        storageProvider: archiveProvider,
                        visibility,
                    }).then((res) => res.file_id),
                });
            }
            if (uploads.length === 0) {
                if (completedLegs.current.youtube || completedLegs.current.file) {
                    selectedFile.current = null;
                    completedLegs.current = { youtube: false, file: false };
                    setFile(null);
                    return;
                }
                throw uploadCommandError('unconfirmed');
            }
            const results = await Promise.allSettled(uploads.map((entry) => entry.result));
            run.assertCurrent();
            if (
                selectedFile.current !== file ||
                latest.current.currentYoutubeId !== previous.currentYoutubeId ||
                latest.current.currentFileId !== previous.currentFileId ||
                latest.current.currentFileName !== previous.currentFileName
            )
                throw uploadCommandError('stale');
            const changes: Parameters<DualVideoUploaderProps['onIdsChange']>[0] = {};
            const failures: unknown[] = [];
            results.forEach((result, index) => {
                const leg = uploads[index]!.leg;
                if (result.status === 'rejected') {
                    failures.push(result.reason);
                    return;
                }
                if (leg === 'youtube') {
                    changes.youtube_id = result.value as string;
                    completedLegs.current.youtube = true;
                } else {
                    changes.file_id = result.value as number;
                    changes.file_name = file.name;
                    completedLegs.current.file = true;
                }
            });
            if (changes.youtube_id !== undefined || changes.file_id !== undefined)
                latest.current.onIdsChange(changes);
            if (failures.length > 0) throw failures[0];
            selectedFile.current = null;
            completedLegs.current = { youtube: false, file: false };
            setFile(null);
        } catch (failure: unknown) {
            const error = run.fail(failure);
            if (!isSilentUploadStop(error)) notify(error.message, 'error');
        } finally {
            run.finish();
        }
    };

    const addSubtitle = () => {
        subtitleRows.append({ language: '' });
    };
    const updateSubtitle = (row: EditorTextTrack, updates: Partial<EditorTextTrack>) => {
        subtitleRows.update(row, updates);
    };
    const removeSubtitle = (row: EditorTextTrack) => {
        subtitleRows.remove(row);
    };
    const addTranscript = () => {
        transcriptRows.append({ language: '' });
    };
    const updateTranscript = (row: EditorTextTrack, updates: Partial<EditorTextTrack>) => {
        transcriptRows.update(row, updates);
    };
    const removeTranscript = (row: EditorTextTrack) => {
        transcriptRows.remove(row);
    };

    return (
        <div className="border fl-border-border fl-bg-selection p-4 rounded-md">
            <h5 className="font-bold fl-text-link mb-3">
                {__('Video Configuration', 'free-library')}
            </h5>
            <p className="text-xs fl-text-link mb-3">
                {youtubeAvailable
                    ? __(
                          'YouTube is preferred for streaming; the original remains separately downloadable.',
                          'free-library',
                      )
                    : __(
                          'The stored original is used for streaming. Select local storage for strict application-controlled privacy.',
                          'free-library',
                      )}
            </p>

            {/* Current State Summary */}
            <div className="space-y-3 mb-4">
                {/* Streaming (YouTube) */}
                <div className="fl-bg-surface p-3 rounded border fl-border-border flex justify-between items-center shadow-sm">
                    <div className="flex items-center gap-2">
                        <Icon name="video-alt3" className="fl-text-danger" />
                        <div className="flex flex-col">
                            <span className="text-[10px] font-bold fl-text-muted uppercase leading-tight">
                                {youtubeAvailable
                                    ? __('Streaming (YouTube)', 'free-library')
                                    : __('Streaming (Library)', 'free-library')}
                            </span>
                            {currentYoutubeId ? (
                                <span className="text-sm font-medium fl-text-text">
                                    {currentYoutubeId}
                                </span>
                            ) : (
                                <span className="text-sm fl-text-muted italic">
                                    {__('Not configured', 'free-library')}
                                </span>
                            )}
                        </div>
                    </div>
                    {currentYoutubeId && (
                        <button
                            type="button"
                            aria-label={__('Clear streaming video', 'free-library')}
                            disabled={!command.available}
                            onClick={() => {
                                cancelUpload();
                                onIdsChange({ youtube_id: '' });
                            }}
                            className="fl-text-muted hover:text-red-500"
                        >
                            <Icon name="no" />
                        </button>
                    )}
                </div>

                {/* Source File (Downloadable) */}
                <div className="fl-bg-surface p-3 rounded border fl-border-border flex justify-between items-center shadow-sm">
                    <div className="flex items-center gap-2">
                        <Icon name="media-video" className="fl-text-link" />
                        <div className="flex flex-col">
                            <span className="text-[10px] font-bold fl-text-muted uppercase leading-tight">
                                {archiveProvider === 'google_drive'
                                    ? __('Original Archive (Google Drive)', 'free-library')
                                    : __('Original Archive (Local)', 'free-library')}
                            </span>
                            {currentFileName || currentFileId ? (
                                <span className="text-sm font-medium fl-text-text">
                                    {currentFileName ||
                                        sprintf(
                                            /* translators: %d: file ID. */
                                            __('File ID: %d', 'free-library'),
                                            currentFileId ?? 0,
                                        )}
                                </span>
                            ) : (
                                <span className="text-sm fl-text-muted italic">
                                    {__('Not configured', 'free-library')}
                                </span>
                            )}
                        </div>
                    </div>
                    {(currentFileName || currentFileId) && (
                        <button
                            type="button"
                            aria-label={__('Clear archive file', 'free-library')}
                            disabled={!command.available}
                            onClick={() => {
                                cancelUpload();
                                onIdsChange({ file_id: undefined, file_name: '' });
                            }}
                            className="fl-text-muted hover:text-red-500"
                        >
                            <Icon name="no" />
                        </button>
                    )}
                </div>
                <FileOriginNote origin={currentFileOrigin} />
            </div>

            {/* New File Selection */}
            {!file && (
                <div className="flex gap-3">
                    <button
                        type="button"
                        className="button fl-bg-surface shadow-sm"
                        disabled={busy || !command.available}
                        onClick={() => fileInputRef.current?.click()}
                    >
                        <Icon name="upload" className="mr-1" />{' '}
                        {__('Upload New Video', 'free-library')}
                    </button>
                    <input
                        type="file"
                        ref={fileInputRef}
                        accept="video/*"
                        className="hidden"
                        onChange={handleFileSelect}
                        disabled={busy || !command.available}
                    />
                </div>
            )}

            {/* Active Upload UI */}
            {file && (
                <div className="mt-4 p-4 fl-bg-surface rounded border fl-border-border shadow-sm animate-fade-in">
                    <div className="flex justify-between items-start mb-3">
                        <p className="font-medium fl-text-text">
                            {__('Ready to upload:', 'free-library')}{' '}
                            <span className="fl-text-link">{file.name}</span>
                        </p>
                        <button
                            type="button"
                            className="fl-text-muted hover:text-red-500"
                            aria-label={__('Cancel video upload', 'free-library')}
                            onClick={cancelUpload}
                        >
                            <Icon name="no-alt" />
                        </button>
                    </div>

                    <div className="space-y-2 mb-4">
                        {youtubeAvailable && (
                            <label
                                htmlFor={`${idPrefix}-youtube-upload`}
                                className="flex items-center text-sm cursor-pointer hover:fl-bg-sunken p-1 rounded transition-colors"
                            >
                                <input
                                    id={`${idPrefix}-youtube-upload`}
                                    type="checkbox"
                                    checked={doYoutube}
                                    disabled={busy}
                                    onChange={(e) => setDoYoutube(e.target.checked)}
                                    className="mr-2"
                                />
                                {__('Upload to YouTube (Streaming)', 'free-library')}
                            </label>
                        )}
                        <label
                            htmlFor={`${idPrefix}-source-file`}
                            className="flex items-center text-sm cursor-pointer hover:fl-bg-sunken p-1 rounded transition-colors"
                        >
                            <input
                                id={`${idPrefix}-source-file`}
                                type="checkbox"
                                checked={doSourceFile}
                                disabled={busy}
                                onChange={(e) => setDoSourceFile(e.target.checked)}
                                className="mr-2"
                            />
                            {__('Save Original File (For user downloads)', 'free-library')}
                        </label>
                    </div>

                    {(isYtUploading || isSmartUploading) && (
                        <div className="space-y-3 mb-3">
                            {isYtUploading && (
                                <div>
                                    <div className="flex justify-between text-xs fl-text-muted mb-1">
                                        <span>{__('YouTube', 'free-library')}</span>
                                        <span>{ytProgress}%</span>
                                    </div>
                                    <div className="w-full h-1.5 fl-bg-sunken rounded-full overflow-hidden">
                                        <div
                                            className="h-full bg-red-500 transition-all duration-300"
                                            style={{ width: `${ytProgress}%` }}
                                        ></div>
                                    </div>
                                </div>
                            )}
                            {isSmartUploading && (
                                <div>
                                    <div className="flex justify-between text-xs fl-text-muted mb-1">
                                        <span>{__('File Server / GDrive', 'free-library')}</span>
                                        <span>{smartProgress}%</span>
                                    </div>
                                    <div className="w-full h-1.5 fl-bg-sunken rounded-full overflow-hidden">
                                        <div
                                            className="h-full bg-blue-500 transition-all duration-300"
                                            style={{ width: `${smartProgress}%` }}
                                        ></div>
                                    </div>
                                </div>
                            )}
                        </div>
                    )}

                    <button
                        type="button"
                        className="button button-primary w-full justify-center"
                        onClick={startUpload}
                        disabled={busy || !command.available || (!doYoutube && !doSourceFile)}
                    >
                        {busy
                            ? __('Uploading...', 'free-library')
                            : __('Start Upload', 'free-library')}
                    </button>
                </div>
            )}

            {/* Auxiliary Files Section */}
            <div className="mt-6 pt-4 border-t fl-border-border">
                <div className="flex gap-4 mb-4 border-b fl-border-border pb-2">
                    <button
                        type="button"
                        onClick={() => setActiveTab('subtitles')}
                        className={`text-sm font-bold pb-1 ${activeTab === 'subtitles' ? 'fl-text-link border-b-2 border-blue-500' : 'fl-text-muted hover:fl-text-text'}`}
                    >
                        {__('Subtitles (CC)', 'free-library')}
                    </button>
                    <button
                        type="button"
                        onClick={() => setActiveTab('transcripts')}
                        className={`text-sm font-bold pb-1 ${activeTab === 'transcripts' ? 'fl-text-link border-b-2 border-blue-500' : 'fl-text-muted hover:fl-text-text'}`}
                    >
                        {__('Transcripts', 'free-library')}
                    </button>
                </div>

                {activeTab === 'subtitles' && (
                    <div className="space-y-2 animate-fade-in">
                        <div className="flex justify-between items-center mb-2">
                            <span className="text-xs fl-text-muted">
                                {__('Upload WebVTT (.vtt) files.', 'free-library')}
                            </span>
                            <button
                                type="button"
                                onClick={addSubtitle}
                                className="text-xs fl-text-link hover:underline flex items-center"
                            >
                                <Icon name="plus" className="mr-1" />{' '}
                                {__('Add Subtitle', 'free-library')}
                            </button>
                        </div>
                        {subtitles.map((sub) => (
                            <div
                                key={subtitleRows.key(sub)}
                                className="flex flex-col sm:flex-row gap-2 items-center fl-bg-surface p-3 rounded border fl-border-border shadow-sm"
                            >
                                <div className="w-full sm:w-1/3">
                                    <LanguagePicker
                                        value={sub.language}
                                        onChange={(val) => updateSubtitle(sub, { language: val })}
                                    />
                                </div>
                                <div className="flex-grow w-full">
                                    <SmartFileUploader
                                        key={JSON.stringify([
                                            sub.id,
                                            sub.source_type,
                                            sub.source_value,
                                        ])}
                                        accept=".vtt,text/vtt"
                                        buttonText={__('Upload .vtt', 'free-library')}
                                        currentFilename={sub.file_name}
                                        onUploadComplete={(res) =>
                                            updateSubtitle(sub, {
                                                id: res.file_id,
                                                file_name: res.original_filename,
                                            })
                                        }
                                        onRemove={() =>
                                            updateSubtitle(sub, { id: undefined, file_name: '' })
                                        }
                                    />
                                </div>
                                <button
                                    type="button"
                                    onClick={() => removeSubtitle(sub)}
                                    className="fl-text-danger hover:fl-text-danger mt-2 sm:mt-0 p-1"
                                    title={__('Remove Subtitle', 'free-library')}
                                >
                                    <Icon name="trash" />
                                </button>
                            </div>
                        ))}
                    </div>
                )}

                {activeTab === 'transcripts' && (
                    <div className="space-y-2 animate-fade-in">
                        <div className="flex justify-between items-center mb-2">
                            <span className="text-xs fl-text-muted">
                                {__('Upload PDF/DOC transcripts.', 'free-library')}
                            </span>
                            <button
                                type="button"
                                onClick={addTranscript}
                                className="text-xs fl-text-link hover:underline flex items-center"
                            >
                                <Icon name="plus" className="mr-1" />{' '}
                                {__('Add Transcript', 'free-library')}
                            </button>
                        </div>
                        {transcripts.map((trans) => (
                            <div
                                key={transcriptRows.key(trans)}
                                className="flex flex-col sm:flex-row gap-2 items-center fl-bg-surface p-3 rounded border fl-border-border shadow-sm"
                            >
                                <div className="w-full sm:w-1/3">
                                    <LanguagePicker
                                        value={trans.language}
                                        onChange={(val) =>
                                            updateTranscript(trans, { language: val })
                                        }
                                    />
                                </div>
                                <div className="flex-grow w-full">
                                    <SmartFileUploader
                                        key={JSON.stringify([
                                            trans.id,
                                            trans.source_type,
                                            trans.source_value,
                                        ])}
                                        accept=".pdf,.doc,.docx"
                                        buttonText={__('Upload Document', 'free-library')}
                                        currentFilename={trans.file_name}
                                        onUploadComplete={(res) =>
                                            updateTranscript(trans, {
                                                id: res.file_id,
                                                file_name: res.original_filename,
                                            })
                                        }
                                        onRemove={() =>
                                            updateTranscript(trans, {
                                                id: undefined,
                                                file_name: '',
                                            })
                                        }
                                    />
                                </div>
                                <button
                                    type="button"
                                    onClick={() => removeTranscript(trans)}
                                    className="fl-text-danger hover:fl-text-danger mt-2 sm:mt-0 p-1"
                                    title={__('Remove Transcript', 'free-library')}
                                >
                                    <Icon name="trash" />
                                </button>
                            </div>
                        ))}
                    </div>
                )}
            </div>
        </div>
    );
};

export default DualVideoUploader;
