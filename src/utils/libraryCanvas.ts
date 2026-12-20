import type {} from './appearanceBoundary';

/**
 * Who paints the canvas behind the Library in dark mode.
 *
 * Only an appearance owner with document scope (a theme that coordinates the
 * whole page, such as the IARF theme) turns the host page dark with the
 * Library, so the app root can stay transparent there. Under a product-scoped
 * owner, which is the Library's own packaged provider on any other theme, or
 * with no owner at all, the host page keeps its own colours and the Library
 * paints its own canvas.
 */
export function libraryCanvasSource(view: Window = window): 'page' | 'own' {
    const capability = view.IARFAppearanceV1;
    return typeof capability?.version === 'string' &&
        capability.version.split('.')[0] === '1' &&
        capability.scope === 'document'
        ? 'page'
        : 'own';
}
