import {
    createDisplayEnvironment,
    displayStorageKey,
    type DisplayConfiguration,
} from './displayEnvironment';
import { createDisplayStore, type DisplayStore } from './displayStore';

interface DisplayRuntime {
    version: 1;
    installation: string | null;
    store: DisplayStore;
}

declare global {
    interface Window {
        freeLibraryDisplaySettings?: DisplayConfiguration;
        FreeLibraryDisplayV1?: DisplayRuntime;
    }
}

/** Shared by the small head bootstrap and every independently mounted client. */
export function getDisplayStore(view: Window = window): DisplayStore {
    if (view.FreeLibraryDisplayV1) return view.FreeLibraryDisplayV1.store;
    const configuration = view.freeLibraryDisplaySettings;
    const store = createDisplayStore(createDisplayEnvironment(view, configuration));
    view.FreeLibraryDisplayV1 = {
        version: 1,
        installation: displayStorageKey(configuration?.installationUrl, view.location.origin),
        store,
    };
    // This marker only selects explicitly scoped Library CSS before its HTML
    // exists. It never changes the host's appearance attributes or capability.
    const update = () => {
        view.document.documentElement.dataset.freeLibraryInitialDisplay =
            store.getSnapshot().preference;
    };
    update();
    store.subscribe(update);
    return store;
}

export function bindDisplayBoundary(target: HTMLElement): () => void {
    const view = target.ownerDocument.defaultView;
    if (!view) return () => {};
    const previous = target.getAttribute('data-free-library-display');
    const store = getDisplayStore(view);
    const update = () => {
        const preference = store.getSnapshot().preference;
        if (target.dataset.freeLibraryDisplay === preference) return;
        target.dataset.freeLibraryDisplay = preference;
        // Existing owned appearance portals copy resolved tokens. Refresh that
        // copy after this boundary's profile changes, including cross-tab changes.
        target.dispatchEvent(new CustomEvent('iarf:branding-change:v1'));
    };
    update();
    const unsubscribe = store.subscribe(update);
    return () => {
        unsubscribe();
        if (previous === null) target.removeAttribute('data-free-library-display');
        else target.setAttribute('data-free-library-display', previous);
    };
}
