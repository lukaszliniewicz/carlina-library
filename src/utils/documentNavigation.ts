/**
 * Full-document navigation seam.
 *
 * Keeping window.location behind one object lets tests observe a full page
 * navigation without replacing the read-only jsdom Location.
 */
export const documentNavigation = {
    assign(url: string): void {
        window.location.assign(url);
    },
    replace(url: string): void {
        window.location.replace(url);
    },
};
