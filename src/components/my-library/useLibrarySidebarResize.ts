import { useSidebarResize } from '../../hooks/useSidebarResize';
import { clampLibrarySidebarWidth } from './workspacePreferences';

interface LibrarySidebarResizeOptions {
    width: number;
    onWidthChange: (width: number) => void;
    enabled: boolean;
    ownerId: number;
}

export const useLibrarySidebarResize = ({
    width,
    onWidthChange,
    enabled,
    ownerId,
}: LibrarySidebarResizeOptions) =>
    useSidebarResize({
        width,
        onWidthChange,
        clampWidth: clampLibrarySidebarWidth,
        enabled,
        owner: ownerId,
    });
