import {
    useCallback,
    useEffect,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
} from '@wordpress/element';
import type { RefObject } from 'react';
import { loadYouTubeApi } from './youtubeApi';

interface ResumeTime {
    owner: object;
    time: number;
}
interface Options {
    host: RefObject<HTMLDivElement>;
    owner: object;
    enabled: boolean;
    videoId: string;
    language: string | undefined;
    captionLanguage: string | undefined;
    captionsOff: boolean;
    current: () => boolean;
    resume: { current: ResumeTime };
}
interface ReadyPlayer {
    iframe: HTMLIFrameElement;
    seek: (time: number) => void;
    time: () => number;
    unloadCaptions: () => void;
}
const object = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null;
function destroy(instance: unknown) {
    try {
        if (object(instance) && typeof instance.destroy === 'function')
            Reflect.apply(instance.destroy, instance, []);
    } catch {
        /* The private island is still removed after an unavailable SDK destroy. */
    }
}
function readyPlayer(instance: unknown): ReadyPlayer | null {
    try {
        if (!object(instance)) return null;
        const { getIframe, seekTo, getCurrentTime, destroy: dispose } = instance;
        if (
            typeof getIframe !== 'function' ||
            typeof seekTo !== 'function' ||
            typeof getCurrentTime !== 'function' ||
            typeof dispose !== 'function'
        )
            return null;
        const iframe: unknown = Reflect.apply(getIframe, instance, []);
        if (!(iframe instanceof HTMLIFrameElement)) return null;
        return {
            iframe,
            seek: (time) => {
                Reflect.apply(seekTo, instance, [time, true]);
            },
            time: () => {
                try {
                    const value: unknown = Reflect.apply(getCurrentTime, instance, []);
                    return typeof value === 'number' && Number.isFinite(value) && value >= 0
                        ? value
                        : 0;
                } catch {
                    return 0;
                }
            },
            unloadCaptions: () => {
                try {
                    if (typeof instance.unloadModule === 'function')
                        Reflect.apply(instance.unloadModule, instance, ['captions']);
                } catch {
                    /* This optional SDK capability is not in the current public reference. */
                }
            },
        };
    } catch {
        return null;
    }
}
type Status = 'idle' | 'loading' | 'ready' | 'error';

/** A replaceable SDK slot lives inside an owned island, never in React's child list. */
export function useYouTubePlayer(options: Options) {
    const {
        host,
        owner,
        enabled,
        videoId,
        language,
        captionLanguage,
        captionsOff,
        current,
        resume,
    } = options;
    const [attempt, setAttempt] = useState(0);
    const scope = useMemo(
        () => ({
            owner,
            enabled,
            videoId,
            language,
            captionLanguage,
            captionsOff,
            current,
            attempt,
        }),
        [owner, enabled, videoId, language, captionLanguage, captionsOff, current, attempt],
    );
    const committed = useRef<typeof scope | null>(null);
    const explicitRetry = useRef<{ attempt: number; owner: object; videoId: string } | null>(null);
    type Lease = {
        scope: typeof scope;
        island: HTMLDivElement;
        instance: unknown;
        ready: ReadyPlayer | null;
        retired: boolean;
        timer: ReturnType<typeof setTimeout> | undefined;
    };
    const live = useRef<Lease | null>(null);
    const [state, setState] = useState<{ scope: typeof scope; status: Status }>({
        scope,
        status: enabled ? 'loading' : 'idle',
    });
    const retire = useCallback((lease: Lease) => {
        if (lease.retired) return;
        lease.retired = true;
        clearTimeout(lease.timer);
        lease.timer = undefined;
        destroy(lease.instance);
        lease.island.remove();
        if (live.current === lease) live.current = null;
    }, []);
    useLayoutEffect(() => {
        committed.current = scope;
        return () => {
            if (committed.current === scope) committed.current = null;
            if (live.current?.scope === scope) retire(live.current);
        };
    }, [scope, retire]);
    useEffect(() => {
        const parent = host.current;
        if (
            !scope.enabled ||
            !scope.videoId ||
            !parent ||
            !scope.current() ||
            committed.current !== scope
        )
            return;
        const island = parent.ownerDocument.createElement('div');
        island.className = 'h-full w-full';
        const slot = parent.ownerDocument.createElement('div');
        island.appendChild(slot);
        parent.appendChild(island);
        const lease: Lease = {
            scope,
            island,
            instance: null,
            ready: null,
            retired: false,
            timer: undefined,
        };
        live.current = lease;
        const active = () =>
            !lease.retired &&
            live.current === lease &&
            committed.current === scope &&
            scope.current();
        const fail = () => {
            if (!active()) {
                retire(lease);
                return;
            }
            setState({ scope, status: 'error' });
            retire(lease);
        };
        setState({ scope, status: 'loading' });
        lease.timer = setTimeout(fail, 20000);
        const retry =
            explicitRetry.current?.attempt === scope.attempt &&
            explicitRetry.current.owner === scope.owner &&
            explicitRetry.current.videoId === scope.videoId;
        if (retry) explicitRetry.current = null;
        void loadYouTubeApi(retry)
            .then((api) => {
                if (!active()) {
                    retire(lease);
                    return;
                }
                const isEvent = (event: unknown) => {
                    try {
                        return (
                            object(event) &&
                            lease.instance !== null &&
                            event.target === lease.instance
                        );
                    } catch {
                        return false;
                    }
                };
                lease.instance = api.createPlayer(slot, {
                    videoId: scope.videoId,
                    width: Math.max(1, parent.clientWidth || 640),
                    height: Math.max(1, parent.clientHeight || 360),
                    host: 'https://www.youtube-nocookie.com',
                    playerVars: {
                        autoplay: 0,
                        playsinline: 1,
                        rel: 0,
                        modestbranding: 1,
                        origin: window.location.origin,
                        enablejsapi: 1,
                        ...(scope.language ? { hl: scope.language } : {}),
                        ...(!scope.captionsOff
                            ? {
                                  cc_load_policy: 1,
                                  ...(scope.captionLanguage
                                      ? { cc_lang_pref: scope.captionLanguage }
                                      : {}),
                              }
                            : {}),
                    },
                    events: {
                        onReady: (event) => {
                            if (!active()) {
                                retire(lease);
                                return;
                            }
                            if (!isEvent(event)) return;
                            try {
                                const player = readyPlayer(lease.instance);
                                if (!player || !island.contains(player.iframe)) {
                                    fail();
                                    return;
                                }
                                lease.ready = player;
                                const saved = resume.current;
                                if (
                                    saved.owner === scope.owner &&
                                    Number.isFinite(saved.time) &&
                                    saved.time > 0
                                )
                                    player.seek(saved.time);
                                if (scope.captionsOff) player.unloadCaptions();
                                player.iframe.setAttribute(
                                    'referrerpolicy',
                                    'strict-origin-when-cross-origin',
                                );
                                player.iframe.setAttribute(
                                    'allow',
                                    'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share',
                                );
                                player.iframe.style.width = '100%';
                                player.iframe.style.height = '100%';
                                clearTimeout(lease.timer);
                                lease.timer = undefined;
                                setState({ scope, status: 'ready' });
                            } catch {
                                fail();
                            }
                        },
                        onError: (event) => {
                            if (active() && isEvent(event)) fail();
                        },
                    },
                });
            })
            .catch(fail);
        return () => retire(lease);
    }, [scope, host, resume, retire]);
    return {
        status: !enabled
            ? ('idle' as const)
            : state.scope === scope
              ? state.status
              : ('loading' as const),
        time: () => {
            const lease = live.current;
            return lease?.scope === scope &&
                !lease.retired &&
                committed.current === scope &&
                scope.current()
                ? lease.ready?.time() || 0
                : 0;
        },
        retry: () => {
            if (
                committed.current !== scope ||
                !scope.current() ||
                state.scope !== scope ||
                state.status !== 'error'
            )
                return;
            const next = attempt + 1;
            explicitRetry.current = { attempt: next, owner: scope.owner, videoId: scope.videoId };
            setAttempt(next);
        },
    };
}
