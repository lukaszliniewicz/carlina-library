import { __ } from '@wordpress/i18n';
import { useEffect, useLayoutEffect, useMemo, useRef, useState } from '@wordpress/element';
import Icon from '../Icon';
import { useNotifications } from '../../contexts/NotificationsContext';
import { useSettings } from '../../contexts/SettingsContext';
import { isCurrentEditorSession, readEditorSession } from '../../utils/editorSession';

interface ImageUploaderProps {
    imageUrl?: string | undefined;
    onSelect: (id: number, url: string) => void;
    onRemove: () => void;
    buttonText?: string;
}

declare const wp: unknown;

type MediaEvent = 'close' | 'select';
interface MediaFrame {
    on: (event: MediaEvent, callback: () => void) => unknown;
    off: (event: MediaEvent, callback: () => void) => unknown;
    open: () => unknown;
    close: () => unknown;
    state: () => unknown;
}

const record = (value: unknown): value is Record<string, unknown> =>
    value !== null && typeof value === 'object' && !Array.isArray(value);

const mediaFrame = (value: unknown): value is MediaFrame =>
    record(value) &&
    ['on', 'off', 'open', 'close', 'state'].every((name) => typeof value[name] === 'function');

const imageChoice = (frame: MediaFrame): { id: number; url: string } | null => {
    const state = frame.state();
    if (!record(state) || typeof state.get !== 'function') return null;
    const selection: unknown = state.get('selection');
    if (!record(selection) || typeof selection.first !== 'function') return null;
    const attachment: unknown = selection.first();
    if (!record(attachment) || typeof attachment.toJSON !== 'function') return null;
    const data: unknown = attachment.toJSON();
    if (!record(data)) return null;
    const { id, url } = data;
    if (typeof id !== 'number' && typeof id !== 'string') return null;
    if (typeof id === 'string' && !/^[1-9][0-9]*$/.test(id)) return null;
    if (!Number.isSafeInteger(Number(id)) || Number(id) <= 0) return null;
    if (typeof url !== 'string' || !url || url.trim() !== url) return null;
    const parsed = new URL(url);
    if (!['http:', 'https:'].includes(parsed.protocol) || parsed.username || parsed.password)
        return null;
    return { id: Number(id), url };
};

const MEDIA_FRAME_OPEN_CLASS = 'free-library-media-frame-open';
const openFrameOwners = new Set<object>();

const mediaFrameHostAvailable = (): boolean => {
    const host = typeof wp === 'undefined' ? null : wp;
    return record(host) && typeof host.media === 'function';
};

const ImageUploader = ({ imageUrl, onSelect, onRemove, buttonText }: ImageUploaderProps) => {
    const { notify } = useNotifications();
    const settings = useSettings();
    const [mediaFrameReady, setMediaFrameReady] = useState(mediaFrameHostAvailable);
    useEffect(() => {
        if (mediaFrameReady || settings.is_editor_or_admin === true) return undefined;
        const check = () => setMediaFrameReady(mediaFrameHostAvailable());
        check();
        if (typeof window === 'undefined' || document.readyState === 'complete') return undefined;
        window.addEventListener('load', check);
        return () => window.removeEventListener('load', check);
    }, [mediaFrameReady, settings.is_editor_or_admin]);
    const { isLoggedIn, userId, nonce } = readEditorSession(settings);
    const restUrl = settings?.rest_url;
    const owner = useMemo(
        () => ({ isLoggedIn, userId, nonce, restUrl, imageUrl }),
        [isLoggedIn, userId, nonce, restUrl, imageUrl],
    );
    const committed = useRef<typeof owner | null>(null);
    const callbacks = useRef({ onSelect, notify });
    const active = useRef<{ dispose: (close?: boolean) => void } | null>(null);

    useLayoutEffect(() => {
        callbacks.current = { onSelect, notify };
    }, [onSelect, notify]);
    useLayoutEffect(() => {
        committed.current = owner;
        return () => {
            committed.current = null;
            active.current?.dispose();
        };
    }, [owner]);

    const current = () =>
        committed.current === owner &&
        isCurrentEditorSession(owner) &&
        window.freeLibrarySettings?.rest_url === owner.restUrl;
    const unavailable = () =>
        callbacks.current.notify(
            __('The Media Library is not available. Please refresh the page.', 'free-library'),
            'error',
        );
    const sessionChanged = () =>
        callbacks.current.notify(
            __('Your session changed. Reload before choosing an image.', 'free-library'),
            'error',
        );

    const removeImage = () => {
        if (committed.current !== owner) return;
        if (!current()) {
            active.current?.dispose();
            sessionChanged();
            return;
        }
        active.current?.dispose();
        if (current()) onRemove();
    };

    const openMediaFrame = () => {
        if (committed.current !== owner || active.current) return;
        const host = typeof wp === 'undefined' ? null : wp;
        if (!record(host) || typeof host.media !== 'function') return unavailable();
        if (!current()) return sessionChanged();

        let frame: MediaFrame | null = null;
        let closed = false;
        const releaseBody = () => {
            if (openFrameOwners.delete(run) && openFrameOwners.size === 0)
                document.body?.classList.remove(MEDIA_FRAME_OPEN_CLASS);
        };
        const dispose = (close = true) => {
            if (active.current === run) active.current = null;
            releaseBody();
            const previous = frame;
            frame = null;
            if (!previous) return;
            // Revoke first; a broken native cleanup cannot revive a captured callback.
            try {
                previous.off('close', onClose);
            } catch {}
            try {
                previous.off('select', select);
            } catch {}
            if (close && !closed) {
                try {
                    previous.close();
                } catch {}
            }
        };
        const run = { dispose };
        const owned = () => active.current === run && current();
        const onClose = () => {
            closed = true;
            releaseBody();
            // Core's selection toolbar closes before synchronously triggering select.
            queueMicrotask(() => {
                if (active.current === run) dispose(false);
            });
        };
        const select = () => {
            if (!owned()) {
                const staleSession = active.current === run && committed.current === owner;
                dispose();
                if (staleSession) sessionChanged();
                return;
            }
            let choice: ReturnType<typeof imageChoice> = null;
            try {
                if (frame) choice = imageChoice(frame);
            } catch {}
            if (!owned()) {
                dispose();
                return;
            }
            dispose();
            if (!current()) return;
            if (!choice) {
                callbacks.current.notify(
                    __(
                        'The selected image could not be verified. Please choose it again.',
                        'free-library',
                    ),
                    'error',
                );
                return;
            }
            callbacks.current.onSelect(choice.id, choice.url);
        };

        active.current = run;
        try {
            const created: unknown = host.media({
                title: __('Select Image', 'free-library'),
                multiple: false,
                library: { type: 'image' },
                button: { text: __('Use this image', 'free-library') },
            });
            if (!mediaFrame(created)) {
                dispose();
                if (current()) unavailable();
                return;
            }
            frame = created;
            if (!owned()) return dispose();
            frame.on('close', onClose);
            frame.on('select', select);
            if (!owned()) return dispose();
            openFrameOwners.add(run);
            document.body?.classList.add(MEDIA_FRAME_OPEN_CLASS);
            frame.open();
        } catch {
            dispose();
            if (current()) unavailable();
        }
    };

    const canChooseImage = settings.is_editor_or_admin === true || mediaFrameReady;

    if (!canChooseImage) {
        return (
            <div className="free-library-image-uploader flex items-center gap-4">
                {imageUrl && (
                    <div className="relative group">
                        <img
                            src={imageUrl}
                            alt={__('Preview', 'free-library')}
                            className="w-20 h-20 object-cover rounded border fl-border-border"
                        />
                        <button
                            type="button"
                            onClick={removeImage}
                            className="absolute -top-2 -right-2 bg-red-500 text-white rounded-full p-1 shadow hover:bg-red-600"
                            title={__('Remove', 'free-library')}
                        >
                            <Icon
                                name="no-alt"
                                style={{
                                    fontSize: '14px',
                                    width: '14px',
                                    height: '14px',
                                    display: 'block',
                                }}
                            />
                        </button>
                    </div>
                )}
                <p className="text-sm fl-text-muted">
                    {__('Choosing an image is not available for this account.', 'free-library')}
                </p>
            </div>
        );
    }

    return (
        <div className="free-library-image-uploader flex items-center gap-4">
            {imageUrl ? (
                <div className="relative group">
                    <img
                        src={imageUrl}
                        alt={__('Preview', 'free-library')}
                        className="w-20 h-20 object-cover rounded border fl-border-border"
                    />
                    <button
                        type="button"
                        onClick={removeImage}
                        className="absolute -top-2 -right-2 bg-red-500 text-white rounded-full p-1 shadow hover:bg-red-600"
                        title={__('Remove', 'free-library')}
                    >
                        <Icon
                            name="no-alt"
                            style={{
                                fontSize: '14px',
                                width: '14px',
                                height: '14px',
                                display: 'block',
                            }}
                        />
                    </button>
                </div>
            ) : (
                <div className="w-20 h-20 fl-bg-sunken rounded border fl-border-border flex items-center justify-center fl-text-muted">
                    <Icon name="format-image" />
                </div>
            )}

            <button type="button" className="button" onClick={openMediaFrame}>
                {buttonText ||
                    (imageUrl
                        ? __('Change Image', 'free-library')
                        : __('Upload Image', 'free-library'))}
            </button>
        </div>
    );
};

export default ImageUploader;
