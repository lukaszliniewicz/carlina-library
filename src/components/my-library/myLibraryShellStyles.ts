export const LIBRARY_WORKSPACE_BODY_CLASS = 'free-library-library-workspace-active';
export const LIBRARY_WORKSPACE_HOST_CLASS = 'free-library-library-workspace-host';
const LIBRARY_WORKSPACE_STYLE_ID = 'free-library-library-workspace-shell-styles';

export const ensureLibraryWorkspaceShellStyles = () => {
    if (typeof document === 'undefined' || document.getElementById(LIBRARY_WORKSPACE_STYLE_ID)) {
        return;
    }

    const style = document.createElement('style');
    style.id = LIBRARY_WORKSPACE_STYLE_ID;
    style.textContent = `
        body.${LIBRARY_WORKSPACE_BODY_CLASS} {
            overflow: hidden !important;
        }

        body.${LIBRARY_WORKSPACE_BODY_CLASS} .header,
        body.${LIBRARY_WORKSPACE_BODY_CLASS} .header-placeholder-spacer {
            display: none !important;
        }

        body.${LIBRARY_WORKSPACE_BODY_CLASS} .site-content,
        body.${LIBRARY_WORKSPACE_BODY_CLASS} .entry-content,
        body.${LIBRARY_WORKSPACE_BODY_CLASS} .iarf-content,
        body.${LIBRARY_WORKSPACE_BODY_CLASS} .content-area {
            margin-top: 0 !important;
            max-width: none !important;
        }

        body.${LIBRARY_WORKSPACE_BODY_CLASS} .site-content {
            padding: 0 !important;
        }

        body.${LIBRARY_WORKSPACE_BODY_CLASS} .entry-content > * {
            margin-left: 0 !important;
            margin-right: 0 !important;
            max-width: none !important;
        }

        #free-library-app-root.${LIBRARY_WORKSPACE_HOST_CLASS} {
            background: var(--iarf-appearance-canvas, #f8fafc) !important;
            box-sizing: border-box;
            margin: 0 !important;
            max-width: none !important;
            overflow: hidden !important;
        }

        @media (min-width: 1024px) {
            body.${LIBRARY_WORKSPACE_BODY_CLASS} #free-library-app-root.${LIBRARY_WORKSPACE_HOST_CLASS} {
                bottom: 0 !important;
                height: calc(100dvh - var(--wp-admin--admin-bar--height, 0px)) !important;
                left: 0 !important;
                position: fixed !important;
                right: 0 !important;
                top: var(--wp-admin--admin-bar--height, 0px) !important;
                width: 100vw !important;
                z-index: 8990 !important;
            }

            body.has-app-sidebar.${LIBRARY_WORKSPACE_BODY_CLASS} #free-library-app-root.${LIBRARY_WORKSPACE_HOST_CLASS} {
                left: var(--sidebar-width, 84px) !important;
                width: calc(100vw - var(--sidebar-width, 84px)) !important;
            }
        }

        @media (max-width: 1023px) {
            body.${LIBRARY_WORKSPACE_BODY_CLASS} #free-library-app-root.${LIBRARY_WORKSPACE_HOST_CLASS} {
                bottom: 0 !important;
                height: calc(100dvh - var(--wp-admin--admin-bar--height, 0px)) !important;
                left: 0 !important;
                position: fixed !important;
                right: 0 !important;
                top: var(--wp-admin--admin-bar--height, 0px) !important;
                width: 100vw !important;
                z-index: 8990 !important;
            }
        }
    `;
    document.head.appendChild(style);
};
