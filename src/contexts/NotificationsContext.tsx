import { useAppearanceOwner } from './AppearanceContext';
import { bindLibraryAppearanceBoundary } from '../utils/libraryAppearanceBoundary';
import { bindDisplayBoundary } from '../display/displayRuntime';
import {
    createContext,
    useCallback,
    useContext,
    useEffect,
    useMemo,
    useRef,
    useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { createPortal } from 'react-dom';

export type NotificationKind = 'success' | 'error' | 'info';

const DEFAULT_TOAST_DURATION_MS = 6000;

interface ToastTimer {
    remaining: number;
    startedAt: number;
    paused: boolean;
}

export interface NotificationOptions {
    kind?: NotificationKind;
    durationMs?: number;
}

export interface ConfirmOptions {
    title?: string;
    message: string;
    confirmLabel?: string;
    cancelLabel?: string;
    destructive?: boolean;
}

export interface PromptOptions {
    title?: string;
    message?: string;
    label: string;
    defaultValue?: string;
    confirmLabel?: string;
    cancelLabel?: string;
}

export interface NotificationsContextValue {
    notify: (message: string, options?: NotificationOptions | NotificationKind) => void;
    confirm: (options: ConfirmOptions) => Promise<boolean>;
    prompt: (options: PromptOptions) => Promise<string | null>;
}

interface ToastRecord {
    id: string;
    message: string;
    kind: NotificationKind;
    durationMs: number | undefined;
}

interface ConfirmDialogRecord {
    id: string;
    kind: 'confirm';
    title: string;
    message: string;
    confirmLabel: string;
    cancelLabel: string;
    destructive: boolean;
    opener: HTMLElement | null;
    resolve: (value: boolean) => void;
}

interface PromptDialogRecord {
    id: string;
    kind: 'prompt';
    title: string;
    message: string | undefined;
    label: string;
    value: string;
    confirmLabel: string;
    cancelLabel: string;
    opener: HTMLElement | null;
    resolve: (value: string | null) => void;
}

type PendingDialog = ConfirmDialogRecord | PromptDialogRecord;

interface Announcement {
    id: string;
    message: string;
}

interface InertState {
    element: HTMLElement;
    hadAttribute: boolean;
    wasInert: boolean;
}

// Each WordPress mount has its own React root/provider. A module-level lease
// preserves native confirm/prompt's single-blocking-dialog behavior across all
// catalogue and embed roots on the page.
let activeDialogOwner: symbol | null = null;

// A missing provider must not turn a failed-to-mount UI into an unsafe action.
// Notifications disappear, confirmation denies, and prompts cancel by default.
const absentProvider: NotificationsContextValue = {
    notify: () => undefined,
    confirm: () => Promise.resolve(false),
    prompt: () => Promise.resolve(null),
};

const NotificationsContext = createContext<NotificationsContextValue>(absentProvider);

const visuallyHiddenStyle: React.CSSProperties = {
    border: 0,
    clip: 'rect(0 0 0 0)',
    height: '1px',
    margin: '-1px',
    overflow: 'hidden',
    padding: 0,
    position: 'absolute',
    whiteSpace: 'nowrap',
    width: '1px',
};

const getDeepestActiveElement = (): HTMLElement | null => {
    const ownerDocument = typeof document !== 'undefined' ? document.body?.ownerDocument : null;
    let activeElement: Element | null = ownerDocument?.activeElement || null;

    while (activeElement instanceof HTMLElement && activeElement.shadowRoot?.activeElement) {
        activeElement = activeElement.shadowRoot.activeElement;
    }

    return activeElement instanceof HTMLElement ? activeElement : null;
};

const restoreFocus = (element: HTMLElement | null) => {
    if (!element?.isConnected || typeof element.focus !== 'function') return;

    try {
        element.focus({ preventScroll: true });
    } catch {
        // Some legacy browsers do not accept focus options. Focus remains a
        // best-effort enhancement and must never prevent dialog resolution.
        element.focus();
    }
};

const notificationColors: Record<
    NotificationKind,
    { background: string; border: string; text: string }
> = {
    success: {
        background: 'var(--iarf-appearance-success-surface, #ecfdf5)',
        border: 'var(--iarf-appearance-success, #6ee7b7)',
        text: 'var(--iarf-appearance-success, #065f46)',
    },
    error: {
        background: 'var(--iarf-appearance-danger-surface, #fef2f2)',
        border: 'var(--iarf-appearance-danger, #fca5a5)',
        text: 'var(--iarf-appearance-danger, #991b1b)',
    },
    info: {
        background: 'var(--iarf-appearance-info-surface, #eff6ff)',
        border: 'var(--iarf-appearance-info, #93c5fd)',
        text: 'var(--iarf-appearance-info, #1e3a8a)',
    },
};

export const useNotifications = () => useContext(NotificationsContext);

export const NotificationsProvider = ({ children }: { children: React.ReactNode }) => {
    const { owner, localeContext } = useAppearanceOwner();
    const [portalRoot, setPortalRoot] = useState<HTMLElement | null>(null);
    const [toasts, setToasts] = useState<ToastRecord[]>([]);
    const [politeAnnouncement, setPoliteAnnouncement] = useState<Announcement | null>(null);
    const [assertiveAnnouncement, setAssertiveAnnouncement] = useState<Announcement | null>(null);
    const [dialog, setDialog] = useState<PendingDialog | null>(null);
    const ownerRef = useRef(Symbol('free-library-notifications'));
    const idRef = useRef(0);
    const dialogRef = useRef<PendingDialog | null>(null);
    const portalHostRef = useRef<HTMLElement | null>(null);
    const inertStatesRef = useRef<InertState[]>([]);
    const timersRef = useRef<Map<string, ReturnType<typeof setTimeout>>>(new Map());
    const toastTimersRef = useRef<Map<string, ToastTimer>>(new Map());
    const toastsPausedRef = useRef(false);
    const toastHoverRef = useRef(false);
    const toastFocusRef = useRef(false);
    const dialogPanelRef = useRef<HTMLDivElement | null>(null);
    const dialogInputRef = useRef<HTMLInputElement | null>(null);
    const dialogCancelRef = useRef<HTMLButtonElement | null>(null);
    const dialogConfirmRef = useRef<HTMLButtonElement | null>(null);

    const nextId = useCallback((prefix: string) => {
        idRef.current += 1;
        return `${prefix}-${idRef.current}`;
    }, []);

    const dismissToast = useCallback((id: string) => {
        const timer = timersRef.current.get(id);
        if (timer) {
            clearTimeout(timer);
            timersRef.current.delete(id);
        }
        toastTimersRef.current.delete(id);
        setToasts((current) => current.filter((toast) => toast.id !== id));
    }, []);

    const scheduleToastTimer = useCallback(
        (id: string, delayMs: number) => {
            const timer = setTimeout(() => dismissToast(id), delayMs);
            timersRef.current.set(id, timer);
        },
        [dismissToast],
    );

    const syncToastPause = useCallback(() => {
        const paused = toastHoverRef.current || toastFocusRef.current;
        if (paused === toastsPausedRef.current) return;
        toastsPausedRef.current = paused;
        const now = Date.now();
        for (const [id, entry] of toastTimersRef.current) {
            if (paused) {
                if (entry.paused) continue;
                const timer = timersRef.current.get(id);
                if (timer) {
                    clearTimeout(timer);
                    timersRef.current.delete(id);
                }
                entry.remaining = Math.max(0, entry.remaining - (now - entry.startedAt));
                entry.paused = true;
            } else {
                if (!entry.paused) continue;
                entry.paused = false;
                entry.startedAt = now;
                scheduleToastTimer(id, entry.remaining);
            }
        }
    }, [scheduleToastTimer]);

    const notify = useCallback(
        (message: string, options: NotificationOptions | NotificationKind = {}) => {
            const kind = typeof options === 'string' ? options : options.kind || 'info';
            const requestedDurationMs =
                typeof options !== 'string' &&
                typeof options.durationMs === 'number' &&
                Number.isFinite(options.durationMs) &&
                options.durationMs > 0
                    ? options.durationMs
                    : undefined;
            const durationMs =
                requestedDurationMs !== undefined
                    ? requestedDurationMs
                    : kind === 'error'
                      ? undefined
                      : DEFAULT_TOAST_DURATION_MS;
            const id = nextId('toast');

            setToasts((current) => [...current, { id, message, kind, durationMs }]);
            if (kind === 'error') {
                setAssertiveAnnouncement({ id, message });
            } else {
                setPoliteAnnouncement({ id, message });
            }

            if (durationMs !== undefined) {
                const paused = toastsPausedRef.current;
                toastTimersRef.current.set(id, {
                    remaining: durationMs,
                    startedAt: Date.now(),
                    paused,
                });
                if (!paused) scheduleToastTimer(id, durationMs);
            }
        },
        [nextId, scheduleToastTimer],
    );

    const restoreBackground = useCallback(() => {
        for (const state of inertStatesRef.current) {
            state.element.inert = state.wasInert;
            if (state.hadAttribute) state.element.setAttribute('inert', '');
            else state.element.removeAttribute('inert');
        }
        inertStatesRef.current = [];
    }, []);

    const isolateBackground = useCallback(() => {
        restoreBackground();
        const host = portalHostRef.current;
        if (!host || typeof document === 'undefined' || !document.body) return;

        // Isolate siblings along the composed ancestor path. In fullscreen the
        // portal lives inside the fullscreen host, which must remain interactive.
        const siblings = new Set<HTMLElement>();
        let branch: HTMLElement | null = host;
        while (branch && branch !== document.body) {
            const parent: Node | null = branch.parentNode;
            if (!(parent instanceof HTMLElement) && !(parent instanceof ShadowRoot)) break;
            for (const element of Array.from(parent.children)) {
                if (element instanceof HTMLElement && element !== branch) siblings.add(element);
            }
            branch =
                parent instanceof ShadowRoot
                    ? parent.host instanceof HTMLElement
                        ? parent.host
                        : null
                    : parent;
        }
        inertStatesRef.current = Array.from(siblings).map((element) => ({
            element,
            hadAttribute: element.hasAttribute('inert'),
            wasInert: element.inert,
        }));
        for (const state of inertStatesRef.current) {
            state.element.inert = true;
            state.element.setAttribute('inert', '');
        }
    }, [restoreBackground]);

    const releaseDialogLease = useCallback(() => {
        if (activeDialogOwner === ownerRef.current) activeDialogOwner = null;
    }, []);

    const finishDialog = useCallback(
        (result: boolean | string | null) => {
            const current = dialogRef.current;
            if (!current) return;

            dialogRef.current = null;
            restoreBackground();
            releaseDialogLease();
            setDialog(null);
            if (current.kind === 'confirm') {
                current.resolve(result === true);
            } else {
                current.resolve(typeof result === 'string' ? result : null);
            }
            restoreFocus(current.opener);
        },
        [releaseDialogLease, restoreBackground],
    );

    const confirm = useCallback(
        (options: ConfirmOptions) => {
            if (dialogRef.current || activeDialogOwner !== null) return Promise.resolve(false);
            activeDialogOwner = ownerRef.current;

            return new Promise<boolean>((resolve) => {
                const record: ConfirmDialogRecord = {
                    id: nextId('confirm'),
                    kind: 'confirm',
                    title: options.title || __('Confirm action', 'free-library'),
                    message: options.message,
                    confirmLabel: options.confirmLabel || __('Confirm', 'free-library'),
                    cancelLabel: options.cancelLabel || __('Cancel', 'free-library'),
                    destructive: Boolean(options.destructive),
                    opener: getDeepestActiveElement(),
                    resolve,
                };
                dialogRef.current = record;
                setDialog(record);
            });
        },
        [nextId],
    );

    const prompt = useCallback(
        (options: PromptOptions) => {
            if (dialogRef.current || activeDialogOwner !== null) return Promise.resolve(null);
            activeDialogOwner = ownerRef.current;

            return new Promise<string | null>((resolve) => {
                const record: PromptDialogRecord = {
                    id: nextId('prompt'),
                    kind: 'prompt',
                    title: options.title || __('Enter a value', 'free-library'),
                    message: options.message,
                    label: options.label,
                    value: options.defaultValue || '',
                    confirmLabel: options.confirmLabel || __('Save', 'free-library'),
                    cancelLabel: options.cancelLabel || __('Cancel', 'free-library'),
                    opener: getDeepestActiveElement(),
                    resolve,
                };
                dialogRef.current = record;
                setDialog(record);
            });
        },
        [nextId],
    );

    useEffect(() => {
        if (typeof document === 'undefined' || !document.body) return undefined;

        const timers = timersRef.current;
        const toastTimers = toastTimersRef.current;

        const host = document.createElement('div');
        portalHostRef.current = host;
        host.dataset.freeLibraryNotifications = 'true';
        // Notices and confirms opened from inside a modal must stay usable when it inerts the page.
        host.dataset.readerKeepActive = 'true';
        host.style.inset = '0';
        host.style.pointerEvents = 'none';
        host.style.position = 'fixed';
        host.style.zIndex = '1000000';
        host.dataset.iarfAppearance = 'v1';
        host.dataset.iarfProduct = 'free-library';
        const unbindAppearance = bindLibraryAppearanceBoundary(host, owner || host, localeContext);
        const unbindDisplay = bindDisplayBoundary(host);
        const positionHost = () => {
            const fullscreen = document.fullscreenElement;
            const parent = fullscreen?.shadowRoot || fullscreen || document.body;
            if (host.parentNode === parent) return;
            restoreBackground();
            parent.appendChild(host);
            if (dialogRef.current) {
                isolateBackground();
                dialogPanelRef.current?.focus();
            }
        };
        positionHost();
        document.addEventListener('fullscreenchange', positionHost);

        const shadow = host.attachShadow({ mode: 'open' });
        const appCss = document.getElementById('free-library-react-css');
        if (appCss) shadow.appendChild(appCss.cloneNode(true));

        const resetStyle = document.createElement('style');
        resetStyle.textContent =
            ':host { display: block; font-family: inherit; } button, input { font: inherit; }';
        shadow.appendChild(resetStyle);

        const root = document.createElement('div');
        root.className = 'free-library-notifications-root';
        const unbindRootDisplay = bindDisplayBoundary(root);
        root.style.height = '100%';
        root.style.pointerEvents = 'none';
        root.style.width = '100%';
        shadow.appendChild(root);
        setPortalRoot(root);

        return () => {
            document.removeEventListener('fullscreenchange', positionHost);
            unbindAppearance();
            unbindDisplay();
            unbindRootDisplay();
            timers.forEach((timer) => clearTimeout(timer));
            timers.clear();
            toastTimers.clear();
            toastsPausedRef.current = false;
            toastHoverRef.current = false;
            toastFocusRef.current = false;

            const pending = dialogRef.current;
            if (pending) {
                dialogRef.current = null;
            }

            restoreBackground();
            releaseDialogLease();
            if (pending) {
                if (pending.kind === 'confirm') pending.resolve(false);
                else pending.resolve(null);
                restoreFocus(pending.opener);
            }
            if (host.isConnected) host.remove();
            portalHostRef.current = null;
        };
    }, [releaseDialogLease, restoreBackground, isolateBackground, localeContext, owner]);

    const dialogIdentity = dialog?.id || null;

    useEffect(() => {
        if (!dialogIdentity) return undefined;

        isolateBackground();
        return restoreBackground;
    }, [dialogIdentity, isolateBackground, restoreBackground]);

    useEffect(() => {
        if (!dialogIdentity) return undefined;

        const current = dialogRef.current;
        if (!current) return undefined;

        if (current.kind === 'prompt') {
            dialogInputRef.current?.focus();
            dialogInputRef.current?.select();
        } else if (current.destructive) {
            dialogCancelRef.current?.focus();
        } else {
            dialogConfirmRef.current?.focus();
        }

        return undefined;
    }, [dialogIdentity]);

    const handleDialogKeyDown = useCallback(
        (event: KeyboardEvent) => {
            const current = dialogRef.current;
            if (!current) return;

            if (event.key === 'Escape') {
                event.preventDefault();
                finishDialog(current.kind === 'confirm' ? false : null);
                return;
            }

            if (
                event.key === 'Enter' &&
                current.kind === 'prompt' &&
                event.target === dialogInputRef.current
            ) {
                event.preventDefault();
                finishDialog(current.value);
                return;
            }

            if (event.key !== 'Tab' || !dialogPanelRef.current) return;

            const focusable = Array.from(
                dialogPanelRef.current.querySelectorAll<HTMLElement>(
                    'button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), a[href], [tabindex]:not([tabindex="-1"])',
                ),
            );
            if (!focusable.length) {
                event.preventDefault();
                dialogPanelRef.current.focus();
                return;
            }

            const rootNode = dialogPanelRef.current.getRootNode();
            const active =
                rootNode instanceof ShadowRoot
                    ? rootNode.activeElement
                    : dialogPanelRef.current.ownerDocument.activeElement;
            const activeIndex = focusable.indexOf(active as HTMLElement);
            const nextIndex = event.shiftKey
                ? activeIndex <= 0
                    ? focusable.length - 1
                    : activeIndex - 1
                : activeIndex === focusable.length - 1
                  ? 0
                  : activeIndex + 1;

            if (
                activeIndex === -1 ||
                (event.shiftKey && activeIndex === 0) ||
                (!event.shiftKey && activeIndex === focusable.length - 1)
            ) {
                event.preventDefault();
                focusable[nextIndex]?.focus();
            }
        },
        [finishDialog],
    );

    useEffect(() => {
        if (!dialog || !dialogPanelRef.current) return undefined;

        const panel = dialogPanelRef.current;
        panel.addEventListener('keydown', handleDialogKeyDown);
        return () => panel.removeEventListener('keydown', handleDialogKeyDown);
    }, [dialog, handleDialogKeyDown]);

    const updatePromptValue = useCallback((value: string) => {
        const current = dialogRef.current;
        if (current?.kind === 'prompt') current.value = value;
        setDialog((previous) => (previous?.kind === 'prompt' ? { ...previous, value } : previous));
    }, []);

    const portal = portalRoot
        ? createPortal(
              <div
                  className="free-library-notifications-portal"
                  style={{
                      height: '100%',
                      pointerEvents: 'none',
                      position: 'relative',
                      width: '100%',
                  }}
              >
                  <div
                      aria-label={__('Notifications', 'free-library')}
                      role="region"
                      onMouseEnter={() => {
                          toastHoverRef.current = true;
                          syncToastPause();
                      }}
                      onMouseLeave={() => {
                          toastHoverRef.current = false;
                          syncToastPause();
                      }}
                      onFocus={() => {
                          toastFocusRef.current = true;
                          syncToastPause();
                      }}
                      onBlur={(event) => {
                          const next = event.relatedTarget;
                          if (!(next instanceof Node) || !event.currentTarget.contains(next)) {
                              toastFocusRef.current = false;
                              syncToastPause();
                          }
                      }}
                      style={{
                          display: 'flex',
                          flexDirection: 'column',
                          gap: '0.75rem',
                          maxHeight: 'calc(100vh - 2rem)',
                          maxWidth: 'min(32rem, calc(100vw - 2rem))',
                          overflowY: 'auto',
                          pointerEvents: 'none',
                          position: 'absolute',
                          insetInlineEnd: '1rem',
                          top: '1rem',
                          width: 'calc(100% - 2rem)',
                      }}
                  >
                      {toasts.map((toast) => {
                          const colors = notificationColors[toast.kind];
                          return (
                              <div
                                  key={toast.id}
                                  data-notification-kind={toast.kind}
                                  style={{
                                      alignItems: 'center',
                                      background: colors.background,
                                      border: `1px solid ${colors.border}`,
                                      borderRadius: '0.375rem',
                                      boxShadow: '0 10px 25px rgba(15, 23, 42, 0.15)',
                                      color: colors.text,
                                      display: 'flex',
                                      gap: '0.75rem',
                                      justifyContent: 'space-between',
                                      padding: '0.75rem 1rem',
                                      pointerEvents: 'auto',
                                  }}
                              >
                                  <span style={{ minWidth: 0, overflowWrap: 'anywhere' }}>
                                      {toast.message}
                                  </span>
                                  <button
                                      type="button"
                                      aria-label={__('Dismiss notification', 'free-library')}
                                      onClick={() => dismissToast(toast.id)}
                                      style={{
                                          alignItems: 'center',
                                          background: 'transparent',
                                          border: 0,
                                          color: 'inherit',
                                          cursor: 'pointer',
                                          display: 'inline-flex',
                                          flex: '0 0 auto',
                                          fontSize: '1.25rem',
                                          height: '2rem',
                                          justifyContent: 'center',
                                          lineHeight: 1,
                                          padding: 0,
                                          width: '2rem',
                                      }}
                                  >
                                      &times;
                                  </button>
                              </div>
                          );
                      })}
                  </div>

                  <div
                      aria-live="polite"
                      aria-atomic="true"
                      role="status"
                      style={visuallyHiddenStyle}
                  >
                      {politeAnnouncement && (
                          <span key={politeAnnouncement.id}>{politeAnnouncement.message}</span>
                      )}
                  </div>
                  <div
                      aria-live="assertive"
                      aria-atomic="true"
                      role="alert"
                      style={visuallyHiddenStyle}
                  >
                      {assertiveAnnouncement && (
                          <span key={assertiveAnnouncement.id}>
                              {assertiveAnnouncement.message}
                          </span>
                      )}
                  </div>

                  {dialog && (
                      <div
                          style={{
                              alignItems: 'center',
                              background: 'rgba(15, 23, 42, 0.55)',
                              display: 'flex',
                              inset: 0,
                              justifyContent: 'center',
                              padding: '1rem',
                              pointerEvents: 'auto',
                              position: 'absolute',
                          }}
                      >
                          <div
                              ref={dialogPanelRef}
                              aria-describedby={dialog.message ? `${dialog.id}-message` : undefined}
                              aria-labelledby={`${dialog.id}-title`}
                              aria-modal="true"
                              role={
                                  dialog.kind === 'confirm' && dialog.destructive
                                      ? 'alertdialog'
                                      : 'dialog'
                              }
                              tabIndex={-1}
                              style={{
                                  background: 'var(--iarf-appearance-surface, #fff)',
                                  borderRadius: '0.5rem',
                                  boxShadow: '0 20px 50px rgba(15, 23, 42, 0.25)',
                                  color: 'var(--iarf-appearance-text, #0f172a)',
                                  maxHeight: 'calc(100vh - 2rem)',
                                  maxWidth: '32rem',
                                  overflowY: 'auto',
                                  padding: '1.5rem',
                                  width: '100%',
                              }}
                          >
                              <h2
                                  id={`${dialog.id}-title`}
                                  style={{
                                      fontSize: '1.25rem',
                                      fontWeight: 700,
                                      margin: '0 0 0.75rem',
                                  }}
                              >
                                  {dialog.title}
                              </h2>
                              {dialog.message && (
                                  <p id={`${dialog.id}-message`} style={{ margin: '0 0 1rem' }}>
                                      {dialog.message}
                                  </p>
                              )}
                              {dialog.kind === 'prompt' && (
                                  <>
                                      <label
                                          htmlFor={`${dialog.id}-input`}
                                          style={{
                                              display: 'block',
                                              fontWeight: 600,
                                              marginBottom: '0.375rem',
                                          }}
                                      >
                                          {dialog.label}
                                      </label>
                                      <input
                                          ref={dialogInputRef}
                                          id={`${dialog.id}-input`}
                                          type="text"
                                          value={dialog.value}
                                          onChange={(event) =>
                                              updatePromptValue(event.currentTarget.value)
                                          }
                                          style={{
                                              border: '1px solid var(--iarf-appearance-control-border, #94a3b8)',
                                              borderRadius: '0.25rem',
                                              boxSizing: 'border-box',
                                              marginBottom: '1.25rem',
                                              padding: '0.625rem 0.75rem',
                                              width: '100%',
                                          }}
                                      />
                                  </>
                              )}
                              <div
                                  style={{
                                      display: 'flex',
                                      gap: '0.75rem',
                                      justifyContent: 'flex-end',
                                  }}
                              >
                                  <button
                                      ref={dialogCancelRef}
                                      type="button"
                                      onClick={() =>
                                          finishDialog(dialog.kind === 'confirm' ? false : null)
                                      }
                                      style={{
                                          background: 'var(--iarf-appearance-surface, #fff)',
                                          border: '1px solid var(--iarf-appearance-control-border, #94a3b8)',
                                          borderRadius: '0.25rem',
                                          color: 'var(--iarf-appearance-text, #1f2937)',
                                          cursor: 'pointer',
                                          padding: '0.625rem 1rem',
                                      }}
                                  >
                                      {dialog.cancelLabel}
                                  </button>
                                  <button
                                      ref={dialogConfirmRef}
                                      type="button"
                                      onClick={() =>
                                          finishDialog(
                                              dialog.kind === 'confirm'
                                                  ? true
                                                  : dialogRef.current?.kind === 'prompt'
                                                    ? dialogRef.current.value
                                                    : '',
                                          )
                                      }
                                      style={{
                                          // A destructive action is solid red; danger-surface on
                                          // danger keeps the contrast in the light and dark themes.
                                          background:
                                              dialog.kind === 'confirm' && dialog.destructive
                                                  ? 'var(--iarf-appearance-danger, #9b1c1c)'
                                                  : 'var(--iarf-appearance-action, #2563eb)',
                                          border: 0,
                                          borderRadius: '0.25rem',
                                          color:
                                              dialog.kind === 'confirm' && dialog.destructive
                                                  ? 'var(--iarf-appearance-danger-surface, #fff1f2)'
                                                  : 'var(--iarf-appearance-on-action, #fff)',
                                          fontWeight: 600,
                                          cursor: 'pointer',
                                          padding: '0.625rem 1rem',
                                      }}
                                  >
                                      {dialog.confirmLabel}
                                  </button>
                              </div>
                          </div>
                      </div>
                  )}
              </div>,
              portalRoot,
          )
        : null;

    const contextValue = useMemo<NotificationsContextValue>(
        () => ({ notify, confirm, prompt }),
        [confirm, notify, prompt],
    );

    return (
        <NotificationsContext.Provider value={contextValue}>
            {children}
            {portal}
        </NotificationsContext.Provider>
    );
};
