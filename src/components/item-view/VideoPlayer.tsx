import { __ } from '@wordpress/i18n';
import { useEffect, useId, useMemo, useRef, useState } from '@wordpress/element';
import { useSettings } from '../../contexts/SettingsContext';
import { canReadLibraryItemContent } from '../../utils/libraryAccess';
import { joinDownloadLabel } from '../../utils/libraryFiles';
import { getItemLanguageLabel as languageLabel } from './languagePresentation';
import { readItemPlayback, selectPlaybackSource as chooseSource } from './itemPlayback';
import SectionHeading from './SectionHeading';
import Icon from '../Icon';
import ContentAccessNotice from './ContentAccessNotice';
import { usePlayerLanguages } from './usePlayerLanguages';
import { youtubeLanguageFor } from './playerLanguages';
import { useYouTubePlayer } from './useYouTubePlayer';

interface VideoPlayerProps {
    item: unknown;
    contentLanguage?: string | undefined;
    heading?: string | undefined;
    placement?: 'item' | 'unit';
}

type Playback = ReturnType<typeof readItemPlayback>;
type Track = Playback['recordings'][number];
type Source = ReturnType<typeof chooseSource>;
const languageOf = (track: Track) => track.language;
const timelineOf = (track: Track | undefined) => track?.timeline || 'original';
const sourceYouTubeId = (source: Source) => (source?.kind === 'youtube' ? source.youtubeId : '');
const sourceUrl = (source: Source) => (source?.kind === 'file' ? source.url : '');
const trackLabel = (track: Track) =>
    track.variant
        ? joinDownloadLabel(track.variant, languageLabel(track.language))
        : languageLabel(track.language);

const VideoPlayer = ({ item, contentLanguage, heading, placement = 'item' }: VideoPlayerProps) => {
    const fieldIdPrefix = useId();
    const audioTrackId = `${fieldIdPrefix}-audio`;
    const captionTrackId = `${fieldIdPrefix}-captions`;
    const settings = useSettings();
    const variantPlayerEnabled = Boolean(settings.features?.variant_player);
    const canWatch = canReadLibraryItemContent(item);
    const preferOriginalFile = settings.video_stream_provider === 'original_file';
    const playback = useMemo(
        () => readItemPlayback(item, variantPlayerEnabled),
        [item, variantPlayerEnabled],
    );
    const pageLanguage = contentLanguage || playback.language;
    const owner = useMemo(() => ({ playback, pageLanguage }), [playback, pageLanguage]);
    const audioTracks = playback.recordings;
    const providerMatchesPreference = (track: Track) =>
        chooseSource(track, preferOriginalFile)?.kind === (preferOriginalFile ? 'file' : 'youtube');
    const defaultAudio =
        audioTracks.find(
            (track) => track.language === pageLanguage && providerMatchesPreference(track),
        ) ||
        audioTracks.find((track) => track.language === pageLanguage) ||
        audioTracks.find(providerMatchesPreference) ||
        audioTracks.find((track) => track.isPrimary) ||
        audioTracks[0];
    const [audioChoice, setAudioChoice] = useState<{ owner: typeof owner; key: string } | null>(
        null,
    );
    const audioTrack =
        (audioChoice?.owner === owner
            ? audioTracks.find((track) => track.key === audioChoice.key)
            : undefined) || defaultAudio;
    const captions = playback.captions.filter((track) => track.timeline === timelineOf(audioTrack));
    const defaultCaption = captions.some((track) => track.language === pageLanguage)
        ? pageLanguage
        : 'off';
    const [captionChoice, setCaptionChoice] = useState<{
        owner: typeof owner;
        language: string;
    } | null>(null);
    const captionLanguage =
        captionChoice?.owner === owner &&
        (captionChoice.language === 'off' ||
            captions.some((track) => track.language === captionChoice.language))
            ? captionChoice.language
            : defaultCaption;
    const playerContainerRef = useRef<HTMLDivElement>(null);
    const localVideoRef = useRef<HTMLVideoElement>(null);
    const resumeTimeRef = useRef({ owner, time: 0 });
    const source = chooseSource(audioTrack, preferOriginalFile);
    const youtubeId = sourceYouTubeId(source);
    const localUrl = sourceUrl(source);
    const {
        registry: playerLanguages,
        sessionError: playerSessionError,
        current: isCurrentContext,
        settled: playerLanguagesSettled,
    } = usePlayerLanguages(Boolean(youtubeId && canWatch));
    const youtube = useYouTubePlayer({
        host: playerContainerRef,
        owner,
        // A player built before the registry answers would be rebuilt (and restart)
        // when the resolved code arrives; wait for the settled mapping instead.
        enabled: Boolean(youtubeId && canWatch && !playerSessionError && playerLanguagesSettled),
        videoId: youtubeId,
        language: youtubeLanguageFor(pageLanguage, playerLanguages),
        captionLanguage: youtubeLanguageFor(captionLanguage, playerLanguages),
        captionsOff: captionLanguage === 'off',
        current: isCurrentContext,
        resume: resumeTimeRef,
    });
    const sectionId = placement === 'item' ? 'watch-section' : undefined;
    const header = heading ? <SectionHeading title={heading} icon="video-alt3" /> : null;
    const unavailableNotice = playback.unavailable ? (
        <p role="status" className="mb-3 text-sm fl-text-muted">
            {__('Some recordings are unavailable.', 'free-library')}
        </p>
    ) : null;

    useEffect(() => {
        const video = localVideoRef.current;
        if (!video || !isCurrentContext()) return;
        Array.from(video.textTracks).forEach((track) => {
            track.mode =
                captionLanguage !== 'off' && track.language === captionLanguage
                    ? 'showing'
                    : 'disabled';
        });
    }, [captionLanguage, audioTrack, isCurrentContext]);

    if (audioTracks.length === 0 && !playback.unavailable) return null;
    if (!canWatch)
        return (
            <div id={sectionId} className="mb-8 scroll-mt-32">
                {header}
                <ContentAccessNotice />
            </div>
        );

    if (playerSessionError)
        return (
            <div id={sectionId} className="mb-8 scroll-mt-32">
                {header}
                <div
                    role="alert"
                    className="rounded border fl-border-border fl-bg-surface p-4 fl-text-text"
                >
                    <p>
                        {__(
                            'Your connection or account changed. Reload the library before playing this recording.',
                            'free-library',
                        )}
                    </p>
                    <button
                        type="button"
                        className="button mt-3"
                        onClick={() => window.location.reload()}
                    >
                        {__('Reload library', 'free-library')}
                    </button>
                </div>
            </div>
        );

    if (!youtubeId && !localUrl)
        return (
            <div id={sectionId} className="mb-8 scroll-mt-32">
                {header}
                {unavailableNotice}
            </div>
        );
    const preserveTime = () => {
        if (!isCurrentContext()) return;
        const value = localVideoRef.current?.currentTime || youtube.time();
        const time = Number.isFinite(value) && value >= 0 ? value : 0;
        resumeTimeRef.current = { owner, time };
    };
    const selectAudio = (key: string) => {
        if (!isCurrentContext()) return;
        const nextTrack = audioTracks.find((track) => track.key === key);
        if (!nextTrack) return;
        if (nextTrack.timeline === timelineOf(audioTrack)) preserveTime();
        else resumeTimeRef.current = { owner, time: 0 };
        setAudioChoice({ owner, key });
    };
    const selectCaption = (language: string) => {
        if (!isCurrentContext()) return;
        preserveTime();
        setCaptionChoice({ owner, language });
    };
    const playerKey = `${fieldIdPrefix}:${source?.versionId}:${youtubeId || localUrl}`;

    return (
        <div id={sectionId} className="mb-8 scroll-mt-32">
            {header}
            {unavailableNotice}
            {(audioTracks.length > 1 || captions.length > 0) && (
                <div className="mb-3 flex flex-wrap items-end gap-3 rounded-lg border fl-border-border fl-bg-sunken p-3">
                    {audioTracks.length > 1 && (
                        <label htmlFor={audioTrackId} className="text-xs font-bold fl-text-muted">
                            {__('Audio', 'free-library')}
                            <select
                                id={audioTrackId}
                                value={audioTrack?.key || ''}
                                onChange={(event) => selectAudio(event.target.value)}
                                className="mt-1 block rounded border fl-border-control-border fl-bg-surface p-2 text-sm"
                            >
                                {audioTracks.map((track) => (
                                    <option key={track.key} value={track.key}>
                                        {trackLabel(track)}
                                    </option>
                                ))}
                            </select>
                        </label>
                    )}
                    {captions.length > 0 && (
                        <label htmlFor={captionTrackId} className="text-xs font-bold fl-text-muted">
                            {__('Captions', 'free-library')}
                            <select
                                id={captionTrackId}
                                value={captionLanguage}
                                onChange={(event) => selectCaption(event.target.value)}
                                className="mt-1 block rounded border fl-border-control-border fl-bg-surface p-2 text-sm"
                            >
                                <option value="off">{__('Off', 'free-library')}</option>
                                {captions.map((track) => (
                                    <option key={track.key} value={languageOf(track)}>
                                        {trackLabel(track)}
                                    </option>
                                ))}
                            </select>
                        </label>
                    )}
                </div>
            )}
            <div className="relative aspect-video w-full overflow-hidden rounded-lg bg-black shadow-lg">
                {youtubeId ? (
                    <>
                        <div
                            ref={playerContainerRef}
                            className="absolute inset-0 h-full w-full [&_iframe]:h-full [&_iframe]:w-full"
                        />
                        {youtube.status === 'loading' && (
                            <p
                                role="status"
                                className="pointer-events-none absolute left-2 top-2 rounded border fl-border-border fl-bg-surface px-2 py-1 text-xs fl-text-muted"
                            >
                                {__('Loading the video player…', 'free-library')}
                            </p>
                        )}
                        {youtube.status === 'error' && (
                            <div
                                role="alert"
                                className="absolute inset-0 flex flex-col items-center justify-center gap-3 fl-bg-surface p-4 text-center text-sm fl-text-text"
                            >
                                <p>{__('The video player could not be loaded.', 'free-library')}</p>
                                <button type="button" className="button" onClick={youtube.retry}>
                                    {__('Try again', 'free-library')}
                                </button>
                            </div>
                        )}
                    </>
                ) : (
                    <video
                        key={playerKey}
                        ref={localVideoRef}
                        controls
                        playsInline
                        preload="metadata"
                        className="absolute inset-0 h-full w-full"
                        src={localUrl}
                        onLoadedMetadata={(event) => {
                            if (
                                !isCurrentContext() ||
                                event.currentTarget !== localVideoRef.current
                            )
                                return;
                            const savedTime =
                                resumeTimeRef.current.owner === owner
                                    ? resumeTimeRef.current.time
                                    : 0;
                            if (savedTime > 0) event.currentTarget.currentTime = savedTime;
                            Array.from(event.currentTarget.textTracks).forEach((track) => {
                                track.mode =
                                    captionLanguage !== 'off' && track.language === captionLanguage
                                        ? 'showing'
                                        : 'disabled';
                            });
                        }}
                    >
                        {captions.map((track) => {
                            const url = sourceUrl(chooseSource(track));
                            const language = languageOf(track);
                            return url ? (
                                <track
                                    key={track.key}
                                    kind="captions"
                                    src={url}
                                    srcLang={language}
                                    label={trackLabel(track)}
                                    default={captionLanguage === language}
                                />
                            ) : null;
                        })}
                        {__('Your browser does not support the video tag.', 'free-library')}
                    </video>
                )}
            </div>
            {placement === 'item' && (localUrl || captions.length > 0) && (
                <div className="mt-4 flex flex-wrap justify-end gap-3 border-t fl-border-border pt-3">
                    {!youtubeId && localUrl && (
                        <a
                            href={localUrl}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="flex items-center rounded border fl-border-border fl-bg-sunken px-3 py-2 text-sm font-medium fl-text-muted hover:fl-border-control-border hover:fl-text-link"
                        >
                            <Icon name="download" className="mr-1.5" />
                            {__('Download Video', 'free-library')}
                        </a>
                    )}
                    {captions.map((track) => {
                        const url = sourceUrl(chooseSource(track));
                        return url ? (
                            <a
                                key={track.key}
                                href={url}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="flex items-center rounded border fl-border-border fl-bg-sunken px-3 py-2 text-sm font-medium fl-text-muted hover:fl-border-control-border hover:fl-text-link"
                            >
                                <Icon name="text-page" className="mr-1.5" />
                                {__('Subtitles', 'free-library')} ({languageOf(track).toUpperCase()}
                                )
                            </a>
                        ) : null;
                    })}
                </div>
            )}
        </div>
    );
};

export default VideoPlayer;
