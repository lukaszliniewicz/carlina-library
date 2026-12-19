import { useState } from '@wordpress/element';
import Icon from '../Icon';
import type { ResponsiveImageData } from '../../types';

export interface CollectionCoverData {
    preview_images?: ResponsiveImageData[];
    thumbnail_image?: ResponsiveImageData | null;
    thumbnail_url?: string | null;
}

/** Images must already be filtered by the collection's read policy. */
export default function CollectionCover({
    collection,
    items = [],
    className = '',
}: {
    collection: CollectionCoverData;
    items?: Array<{ thumbnail_image?: ResponsiveImageData | null; thumbnail_url?: string | null }>;
    className?: string;
}) {
    const [failed, setFailed] = useState<string[]>([]);
    const candidates = collection.preview_images?.length
        ? collection.preview_images
        : items
              .map(
                  (item) =>
                      item.thumbnail_image ||
                      (item.thumbnail_url ? { src: item.thumbnail_url } : null),
              )
              .filter((image): image is ResponsiveImageData => Boolean(image?.src));
    const fallback =
        collection.thumbnail_image ||
        (collection.thumbnail_url ? { src: collection.thumbnail_url } : null);
    const images = (candidates.length ? candidates : fallback ? [fallback] : [])
        .filter(
            (image, index, all) =>
                image.src &&
                !failed.includes(image.src) &&
                all.findIndex((other) => other.src === image.src) === index,
        )
        .slice(0, 4);
    return (
        <div
            className={`fl-collection-cover fl-bg-sunken ${className}`}
            data-cover-count={images.length}
            aria-hidden="true"
        >
            {images.length ? (
                images.map((image) => (
                    <img
                        key={image.src}
                        src={image.src}
                        srcSet={image.srcset}
                        sizes="(max-width: 640px) 96px, 200px"
                        width={image.width}
                        height={image.height}
                        alt=""
                        loading="lazy"
                        decoding="async"
                        onError={() => setFailed((previous) => [...previous, image.src])}
                    />
                ))
            ) : (
                <Icon name="portfolio" className="h-10 w-10 fl-text-muted opacity-60" />
            )}
        </div>
    );
}
