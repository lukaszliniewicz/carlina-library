/** Explicit owner binding shared by independently packaged product adapters. */
export interface LocaleContext {
    version: 1;
    wpLocale: string;
    htmlLang: string;
    direction: 'ltr' | 'rtl';
    timeZone: string;
}
interface AppearanceState {
    preference: 'system' | 'light' | 'dark';
    mode: 'light' | 'dark';
    persistence: 'available' | 'consent-required' | 'unavailable' | 'denied';
    revision: number;
}
interface AppearanceCapability {
    version: string;
    owner: string;
    scope: 'document' | 'products';
    getState: () => Readonly<AppearanceState>;
    setPreference: (value: string) => boolean;
    subscribe: (listener: (state: Readonly<AppearanceState>) => void) => () => void;
}
declare global {
    interface Window {
        IARFAppearanceV1?: AppearanceCapability;
    }
}
const attributes = ['data-iarf-appearance', 'data-iarf-mode', 'lang', 'dir'];

export function bindAppearanceBoundary(
    target: HTMLElement,
    owner: HTMLElement | null,
    localeContext?: LocaleContext,
): () => void {
    const setAttribute = (name: string, value: string) => {
        if (target.getAttribute(name) !== value) target.setAttribute(name, value);
    };
    const original = new Map(attributes.map((name) => [name, target.getAttribute(name)]));
    const styles = new Map<string, { value: string; priority: string }>();
    const view = target.ownerDocument.defaultView;
    if (!view) return () => {};
    let media: MediaQueryList | undefined;
    try {
        media = view.matchMedia('(prefers-color-scheme: dark)');
    } catch {
        /* Light fallback. */
    }
    const capability = view.IARFAppearanceV1;
    const compatible =
        typeof capability?.version === 'string' &&
        capability.version.split('.')[0] === '1' &&
        typeof capability.getState === 'function' &&
        typeof capability.subscribe === 'function';
    let active = true;
    let state: Readonly<AppearanceState> | undefined;
    const rememberStyle = (name: string) => {
        if (!styles.has(name))
            styles.set(name, {
                value: target.style.getPropertyValue(name),
                priority: target.style.getPropertyPriority(name),
            });
    };
    const restoreStyles = () => {
        for (const [name, prior] of styles) {
            if (prior.value) target.style.setProperty(name, prior.value, prior.priority);
            else target.style.removeProperty(name);
        }
    };
    const update = () => {
        if (!active) return;
        if (!owner || owner.getAttribute('data-iarf-appearance') !== 'v1') {
            setAttribute('data-iarf-appearance', 'legacy-light');
            restoreStyles();
            for (const name of ['lang', 'dir', 'data-iarf-mode']) {
                const value = original.get(name);
                if (value === null || value === undefined) target.removeAttribute(name);
                else setAttribute(name, value);
            }
            // A1 does not activate styles or locale metadata on old screens.
            return;
        }
        const mode = state?.mode ?? (media?.matches ? 'dark' : 'light');
        setAttribute('data-iarf-appearance', 'v1');
        setAttribute('data-iarf-mode', mode);
        if (localeContext) {
            target.lang = localeContext.htmlLang;
            target.dir = localeContext.direction;
        }
        if (target !== owner) {
            // Copy resolved values to preserve the logical owner's branding.
            // The owner observer also refreshes after mode changes: a child may
            // subscribe before its owner (including React layout-effect order).
            restoreStyles();
            const computed = view.getComputedStyle(owner);
            for (const name of Array.from(computed)) {
                if (
                    name.startsWith('--iarf-appearance-') ||
                    /^--(?:network|free-library|community-tours|pandatask|postlib25|iarf-cal)-appearance-(?:light|dark)-/.test(
                        name,
                    )
                ) {
                    rememberStyle(name);
                    target.style.setProperty(name, computed.getPropertyValue(name).trim());
                }
            }
        }
    };
    const unsubscribe = compatible
        ? capability.subscribe((value) => {
              state = value;
              update();
          })
        : () => {};
    if (!compatible) update();
    // Watch only the supplied owner, never the document or unrelated products.
    const observer = new view.MutationObserver(update);
    if (owner)
        observer.observe(owner, {
            attributes: true,
            attributeFilter: ['class', 'style', 'data-iarf-appearance', 'data-iarf-mode'],
        });
    const branding = () => update();
    owner?.addEventListener('iarf:branding-change:v1', branding);
    if (!compatible) media?.addEventListener('change', update);
    return () => {
        if (!active) return;
        active = false;
        unsubscribe();
        observer.disconnect();
        owner?.removeEventListener('iarf:branding-change:v1', branding);
        media?.removeEventListener('change', update);
        restoreStyles();
        for (const [name, value] of original) {
            if (value === null) target.removeAttribute(name);
            else target.setAttribute(name, value);
        }
    };
}
