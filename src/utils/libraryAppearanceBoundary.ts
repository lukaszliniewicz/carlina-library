import { bindAppearanceBoundary, type LocaleContext } from './appearanceBoundary';

export type { LocaleContext } from './appearanceBoundary';

const fontProperties = [
    'font-family',
    '--free-library-font-body',
    '--free-library-font-heading',
    '--free-library-theme-font-body',
    '--free-library-theme-font-heading',
    '--iarf-font-body',
    '--iarf-font-heading',
    '--wp--preset--font-family--primary',
    '--wp--preset--font-family--heading',
];

/** Library typography follows the supplied UI owner across portal boundaries. */
export function bindLibraryAppearanceBoundary(
    target: HTMLElement,
    owner: HTMLElement | null,
    localeContext?: LocaleContext,
): () => void {
    const unbindAppearance = bindAppearanceBoundary(target, owner, localeContext);
    const view = target.ownerDocument.defaultView;
    if (!owner || owner === target || !view) return unbindAppearance;

    const original = fontProperties.map((name) => ({
        name,
        value: target.style.getPropertyValue(name),
        priority: target.style.getPropertyPriority(name),
    }));
    const restore = () => {
        for (const { name, value, priority } of original) {
            if (value) target.style.setProperty(name, value, priority);
            else target.style.removeProperty(name);
        }
    };
    const update = () => {
        restore();
        if (owner.getAttribute('data-iarf-appearance') !== 'v1') return;
        const computed = view.getComputedStyle(owner);
        for (const name of fontProperties) {
            const value = computed.getPropertyValue(name).trim();
            if (value) target.style.setProperty(name, value);
        }
    };
    update();
    const observer = new view.MutationObserver(update);
    observer.observe(owner, {
        attributes: true,
        attributeFilter: ['class', 'style', 'data-iarf-appearance', 'data-iarf-mode'],
    });
    owner.addEventListener('iarf:branding-change:v1', update);
    return () => {
        observer.disconnect();
        owner.removeEventListener('iarf:branding-change:v1', update);
        restore();
        unbindAppearance();
    };
}
