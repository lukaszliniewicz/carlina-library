import { lazy, useCallback } from '@wordpress/element';
import type { PageProps } from 'react-pdf';
import type { BookSearchHighlights } from './bookSearchTypes';
import { pdfSearchText } from './bookSearchHighlights';

const Page = lazy(() => import('./pdfRuntime').then((module) => ({ default: module.Page })));

type Props = Omit<PageProps, 'customTextRenderer' | 'onRenderTextLayerSuccess'> & {
    pageNumber: number;
    highlights: BookSearchHighlights;
    rootRef: { current: HTMLDivElement | null };
};

/** Unrelated reader renders must not rebuild PDF text and erase native ranges. */
export default function ReaderPdfPage({ highlights, rootRef, pageNumber, ...props }: Props) {
    const renderText = useCallback<NonNullable<PageProps['customTextRenderer']>>(
        ({ str, itemIndex, pageNumber: renderedPage }) =>
            pdfSearchText(str, itemIndex, renderedPage, highlights),
        [highlights],
    );
    const revealActiveMatch = useCallback(() => {
        const active = highlights.results[highlights.activeIndex];
        if (active?.locator.format === 'pdf' && active.locator.page === pageNumber)
            rootRef.current
                ?.querySelector(
                    `[data-reader-page-number="${pageNumber}"] .fl-reader-search-hit-active`,
                )
                ?.scrollIntoView({ block: 'center', inline: 'nearest' });
    }, [highlights, pageNumber, rootRef]);

    return (
        <Page
            {...props}
            pageNumber={pageNumber}
            customTextRenderer={renderText}
            onRenderTextLayerSuccess={revealActiveMatch}
        />
    );
}
