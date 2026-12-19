import { isRecord as record } from '../../utils/records';
import { getDownloadFormatLabel, getDownloadSecondaryLabel } from '../../utils/libraryFiles';
import { readMediaDeliveryUrl } from '../../utils/mediaDeliveryUrl';

type PlaybackSource =
    | { readonly kind: 'youtube'; readonly versionId: number; readonly youtubeId: string }
    | { readonly kind: 'file'; readonly versionId: number; readonly url: string };
interface PlaybackTrack {
    readonly key: string;
    readonly role: 'main' | 'dub' | 'subtitle';
    readonly language: string;
    readonly timeline: string;
    readonly variant: string;
    readonly isPrimary: boolean;
    readonly sources: readonly PlaybackSource[];
}
interface ItemPlayback {
    readonly recordings: readonly PlaybackTrack[];
    readonly captions: readonly PlaybackTrack[];
    readonly language: string;
    readonly unavailable: boolean;
}
const invalid = (): never => {
    throw new Error('Invalid active playback projection.');
};
const text = (value: unknown): string =>
    value === null || value === undefined ? '' : typeof value === 'string' ? value : invalid();
const flag = (value: unknown): boolean => {
    if (value === undefined || value === null || value === false || value === 0 || value === '0')
        return false;
    if (value === true || value === 1 || value === '1') return true;
    return invalid();
};
const identity = (value: unknown): number => {
    const id = typeof value === 'string' && /^[1-9]\d*$/.test(value) ? Number(value) : value;
    return typeof id === 'number' && Number.isSafeInteger(id) && id > 0 ? id : invalid();
};

/** Current role buckets alone own player admission; derived tracks and history are not fallbacks. */
export function readItemPlayback(value: unknown, variants: boolean): ItemPlayback {
    let unavailable = false;
    try {
        if (!record(value)) return invalid();
        const language =
            text(value.resolved_language) ||
            text(value.requested_language) ||
            text(value.source_language) ||
            text(value.language_code) ||
            'und';
        const groups = new Map<
            string,
            Omit<PlaybackTrack, 'sources' | 'isPrimary'> & {
                sources: PlaybackSource[];
                isPrimary: boolean;
            }
        >();
        const seen = new Set<number>();
        for (const bucket of ['assets', 'subtitles'] as const) {
            const rows = value[bucket] === undefined ? [] : value[bucket];
            if (!Array.isArray(rows)) return invalid();
            for (const row of rows) {
                if (!record(row)) return invalid();
                const role = row.version_role;
                if (role !== 'main' && role !== 'dub' && role !== 'subtitle') return invalid();
                if (bucket === 'assets' ? role === 'subtitle' : role !== 'subtitle')
                    return invalid();
                if (role === 'dub' && !variants) continue;
                const id = identity(row.id);
                if (seen.has(id)) return invalid();
                seen.add(id);
                if (typeof row.file_type !== 'string' || typeof row.source_type !== 'string')
                    return invalid();
                if (row.readiness_status !== undefined && typeof row.readiness_status !== 'string')
                    return invalid();
                if (row.readiness_status !== undefined && row.readiness_status !== 'ready') {
                    unavailable = true;
                    continue;
                }
                const code = text(row.language_code) || 'und';
                const timeline = text(row.timeline_group) || 'original';
                const isPrimary = flag(row.is_primary);
                const labels = {
                    file_type: row.file_type,
                    original_filename: text(row.original_filename),
                    variant_label: text(row.variant_label),
                };
                const format = getDownloadFormatLabel(labels);
                let source: PlaybackSource;
                if (row.source_type === 'youtube' && role !== 'subtitle') {
                    if (
                        typeof row.source_value !== 'string' ||
                        !/^[A-Za-z0-9_-]{11}$/.test(row.source_value)
                    ) {
                        unavailable = true;
                        continue;
                    }
                    source = { kind: 'youtube', versionId: id, youtubeId: row.source_value };
                } else {
                    // External resources remain View links; non-player formats remain downloads.
                    if (row.source_type === 'url' || (role !== 'subtitle' && format !== 'MP4'))
                        continue;
                    const encrypted = flag(row.is_encrypted);
                    if (
                        !['local_file', 'media_library_id', 'google_drive'].includes(
                            row.source_type,
                        ) ||
                        (role === 'subtitle' && format !== 'VTT') ||
                        (role !== 'subtitle' && (encrypted || !flag(row.playback_compatible)))
                    ) {
                        unavailable = true;
                        continue;
                    }
                    const url = readMediaDeliveryUrl(row.url);
                    if (
                        url === null ||
                        ((row.source_type === 'google_drive' || encrypted) &&
                            new URL(url, window.location.origin).origin !== window.location.origin)
                    ) {
                        unavailable = true;
                        continue;
                    }
                    source = { kind: 'file', versionId: id, url };
                }
                const key = JSON.stringify([role, code, timeline]);
                const group = groups.get(key);
                if (group) {
                    group.isPrimary ||= isPrimary;
                    group.sources.push(source);
                } else {
                    groups.set(key, {
                        key,
                        role,
                        language: code,
                        timeline,
                        variant: getDownloadSecondaryLabel(labels, format),
                        isPrimary,
                        sources: [source],
                    });
                }
            }
        }
        const tracks = Array.from(groups.values());
        return {
            recordings: tracks.filter((track) => track.role !== 'subtitle'),
            captions: tracks.filter((track) => track.role === 'subtitle'),
            language,
            unavailable,
        };
    } catch {
        return { recordings: [], captions: [], language: 'und', unavailable: true };
    }
}

export function selectPlaybackSource(
    track: PlaybackTrack | undefined,
    preferFile = false,
): PlaybackSource | undefined {
    return (
        track?.sources.find((source) => source.kind === (preferFile ? 'file' : 'youtube')) ||
        track?.sources[0]
    );
}
