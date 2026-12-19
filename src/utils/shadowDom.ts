/**
 * Shadow-root aware DOM helpers. The Library renders inside one or more shadow
 * roots, so `document.activeElement` and `document.querySelector` stop at the
 * first host and see nothing inside.
 */

/** The nearest root of `node`: a shadow root when it is inside one, else the document. */
export const rootOf = (node: Node): Document | ShadowRoot =>
    node.getRootNode() as Document | ShadowRoot;

/** The focused element, descending through nested shadow roots. */
export const getDeepActiveElement = (root: Document | ShadowRoot): HTMLElement | null => {
    let activeElement: Element | null = root.activeElement;

    while (activeElement?.shadowRoot?.activeElement) {
        activeElement = activeElement.shadowRoot.activeElement;
    }

    return activeElement instanceof HTMLElement ? activeElement : null;
};

/** Query inside the same root as `node` instead of the top-level document. */
export const queryAppRoot = <T extends Element = HTMLElement>(
    node: Node | null,
    selector: string,
): T | null => (node ? rootOf(node).querySelector<T>(selector) : null);

/** `closest`, continuing through shadow hosts when the match is outside the shadow tree. */
export const closestAcrossShadow = <T extends Element = HTMLElement>(
    node: Element | null,
    selector: string,
): T | null => {
    let current: Element | null = node;
    while (current) {
        const match = current.closest<T>(selector);
        if (match) return match;
        const root = current.getRootNode();
        current = root instanceof ShadowRoot ? root.host : null;
    }
    return null;
};
