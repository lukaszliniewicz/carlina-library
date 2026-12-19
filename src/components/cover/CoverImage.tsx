import { useState } from '@wordpress/element';
import type { SyntheticEvent } from 'react';
import { coverFit, type CoverFit } from './coverFit';

interface CoverImageProps {
    readonly src: string;
    readonly alt: string;
    readonly srcSet?: string | undefined;
    readonly sizes?: string | undefined;
    readonly width?: number | undefined;
    readonly height?: number | undefined;
    readonly onError?: () => void;
    /** The page's main image: load it at once instead of when scrolled near. */
    readonly priority?: boolean;
}

/**
 * A cover image inside a 2:3 frame (`.fl-cover-frame`). Book-shaped images fill
 * the frame; others sit whole over a blurred copy of themselves. The fit comes
 * from the delivered dimensions, or from the loaded image when none were sent.
 */
const CoverImage = ({
    src,
    alt,
    srcSet,
    sizes,
    width,
    height,
    onError,
    priority = false,
}: CoverImageProps) => {
    const known = coverFit(width, height);
    const [measured, setMeasured] = useState<{ src: string; fit: CoverFit } | null>(null);
    const fit: CoverFit = known ?? (measured?.src === src ? measured.fit : null) ?? 'fill';

    const handleLoad = (event: SyntheticEvent<HTMLImageElement>) => {
        if (known) return;
        const loaded = coverFit(
            event.currentTarget.naturalWidth,
            event.currentTarget.naturalHeight,
        );
        if (loaded) setMeasured({ src, fit: loaded });
    };

    return (
        <span className="fl-cover-image" data-cover-fit={fit}>
            {fit === 'framed' && (
                <img
                    className="fl-cover-image-backdrop"
                    src={src}
                    srcSet={srcSet}
                    sizes={sizes}
                    alt=""
                    aria-hidden="true"
                    loading="lazy"
                    decoding="async"
                    draggable={false}
                />
            )}
            <img
                className="fl-cover-image-art"
                src={src}
                srcSet={srcSet}
                sizes={sizes}
                width={width}
                height={height}
                alt={alt}
                loading={priority ? 'eager' : 'lazy'}
                decoding="async"
                {...(priority ? { fetchpriority: 'high' } : {})}
                draggable={false}
                onLoad={handleLoad}
                onError={onError}
            />
        </span>
    );
};

export default CoverImage;
