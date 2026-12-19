export interface YouTubePlayerOptions {
    readonly videoId: string;
    readonly width: number;
    readonly height: number;
    readonly host: string;
    readonly playerVars: Readonly<Record<string, number | string>>;
    readonly events: {
        readonly onReady: (event: unknown) => void;
        readonly onError: (event: unknown) => void;
    };
}
export interface YouTubeApi {
    createPlayer: (mount: HTMLElement, options: YouTubePlayerOptions) => unknown;
}
declare global {
    interface Window {
        YT?: unknown;
        onYouTubeIframeAPIReady: (() => void) | undefined;
    }
}
const scriptUrl = 'https://www.youtube.com/iframe_api';
const ownedScripts = new WeakSet<HTMLScriptElement>();
const failedScripts = new WeakSet<HTMLScriptElement>();
let pending: { document: Document; promise: Promise<YouTubeApi> } | null = null;
const unavailable = () => new Error('YouTube player API unavailable.');

function factory(value: unknown): YouTubeApi | null {
    try {
        if (
            typeof value !== 'object' ||
            value === null ||
            !('Player' in value) ||
            typeof value.Player !== 'function'
        )
            return null;
        const Player = value.Player;
        return Object.freeze({
            createPlayer: (mount: HTMLElement, options: YouTubePlayerOptions): unknown =>
                Reflect.construct(Player, [mount, options]),
        });
    } catch {
        return null;
    }
}
function currentFactory(): YouTubeApi | null {
    try {
        return factory(window.YT);
    } catch {
        return null;
    }
}

/** One public SDK document resource; credentials and player leases are owned elsewhere. */
export function loadYouTubeApi(retry = false): Promise<YouTubeApi> {
    const ready = currentFactory();
    if (ready) return Promise.resolve(ready);
    if (pending?.document === document) return pending.promise;
    let script = Array.from(document.scripts).find((entry) => entry.src === scriptUrl);
    if (script && failedScripts.has(script)) {
        if (!retry || !ownedScripts.has(script)) return Promise.reject(unavailable());
        script.remove();
        script = undefined;
    }
    if (!script) {
        script = document.createElement('script');
        script.src = scriptUrl;
        script.async = true;
        ownedScripts.add(script);
    }
    const element = script;
    let previous: Window['onYouTubeIframeAPIReady'];
    try {
        previous = window.onYouTubeIframeAPIReady;
    } catch {
        return Promise.reject(unavailable());
    }
    let accept!: (api: YouTubeApi) => void;
    let refuse!: (error: Error) => void;
    const promise = new Promise<YouTubeApi>((resolve, reject) => {
        accept = resolve;
        refuse = reject;
    });
    const operation = { document, promise };
    pending = operation;
    let done = false;
    let timer: ReturnType<typeof setTimeout> | undefined;
    const finish = (api: YouTubeApi | null) => {
        if (done) return;
        done = true;
        clearTimeout(timer);
        element.removeEventListener('error', onError);
        element.removeEventListener('load', onLoad);
        try {
            if (window.onYouTubeIframeAPIReady === onReady)
                window.onYouTubeIframeAPIReady = previous;
        } catch {
            /* Preserve a host callback that became unavailable. */
        }
        if (pending === operation) pending = null;
        if (api) accept(api);
        else {
            failedScripts.add(element);
            refuse(unavailable());
        }
    };
    const onReady = () => {
        if (done) return;
        try {
            previous?.call(window);
        } catch {
            /* A host callback cannot strand this SDK's consumers. */
        }
        finish(currentFactory());
    };
    const onError = () => finish(null);
    const onLoad = () => {
        const api = currentFactory();
        if (api) finish(api);
    };
    try {
        window.onYouTubeIframeAPIReady = onReady;
        element.addEventListener('error', onError);
        element.addEventListener('load', onLoad);
        timer = setTimeout(() => finish(null), 15000);
        if (!element.isConnected) document.head.appendChild(element);
    } catch {
        finish(null);
    }
    return promise;
}
