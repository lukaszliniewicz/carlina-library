import { Suspense, useId, useRef } from '@wordpress/element';
import { Outlet } from 'react-router-dom';
import { __ } from '@wordpress/i18n';
import { useSettings } from '../../contexts/SettingsContext';
import Navigation from '../Navigation';

/** Shared application navigation; reading and personal workspaces own their chrome. */
export default function LibraryLayout() {
    const contentId = useId();
    const contentRef = useRef<HTMLDivElement>(null);
    const { name_in_bar: nameInBar } = useSettings();
    return (
        <>
            {/* Bypass the plugin's own navigation; the host theme owns the page-level one. */}
            <a
                href={`#${contentId}`}
                onClick={(event) => {
                    event.preventDefault();
                    contentRef.current?.focus();
                }}
                className="fl-bg-surface fl-text-text fl-border-border sr-only rounded-md border px-4 py-2 text-sm font-semibold focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50"
            >
                {__('Skip to content', 'free-library')}
            </a>
            <div
                className={
                    nameInBar
                        ? undefined
                        : 'mx-auto max-w-[120rem] px-3 pt-4 sm:px-6 sm:pt-8 lg:px-8'
                }
            >
                <Navigation />
            </div>
            <div id={contentId} ref={contentRef} tabIndex={-1}>
                <Suspense
                    fallback={
                        <div className="p-10 text-center fl-text-muted" role="status">
                            {__('Loading...', 'free-library')}
                        </div>
                    }
                >
                    <Outlet />
                </Suspense>
            </div>
        </>
    );
}
