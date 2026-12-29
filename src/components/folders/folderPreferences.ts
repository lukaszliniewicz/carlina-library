/** How somebody looks at folders, kept in this browser. */
const KEY = 'freeLibraryFolders';

export interface FolderView {
    readonly view: 'default' | 'compact';
    /** Also the works that lie in the folders below. */
    readonly below: boolean;
}

export const readFolderView = (): FolderView => {
    let kept: string | null = null;
    try {
        kept = window.localStorage.getItem(KEY);
    } catch {
        // Storage may be closed to an embedded page.
    }
    const words = (kept ?? '').split(' ');
    return { view: words.includes('list') ? 'compact' : 'default', below: !words.includes('here') };
};

export const keepFolderView = ({ view, below }: FolderView): void => {
    try {
        window.localStorage.setItem(
            KEY,
            [view === 'compact' ? 'list' : 'cards', below ? 'below' : 'here'].join(' '),
        );
    } catch {
        // The choice still holds until the page is left.
    }
};
