import { useState } from '@wordpress/element';
import type { ReactNode } from 'react';
import { AppearanceProvider, useAppearanceOwner } from '../../contexts/AppearanceContext';
import { useLibraryDisplay } from '../../display/useLibraryDisplay';

export default function AppearanceSurface({
    children,
    className = '',
}: {
    children: ReactNode;
    className?: string;
}) {
    const [owner, setOwner] = useState<HTMLDivElement | null>(null);
    const { localeContext } = useAppearanceOwner();
    const { preference } = useLibraryDisplay();
    return (
        <div
            ref={setOwner}
            data-iarf-appearance="v1"
            data-iarf-product="free-library"
            data-free-library-display={preference}
            className={`fl-appearance ${className}`}
        >
            <AppearanceProvider owner={owner} localeContext={localeContext}>
                {children}
            </AppearanceProvider>
        </div>
    );
}
