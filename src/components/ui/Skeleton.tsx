import type { CSSProperties, ReactNode } from 'react';

const range = (count: number) => Array.from({ length: count }, (_, index) => index);

/** One decorative shape in the sunken surface colour (skeleton.css). */
export const SkeletonBlock = ({
    className = '',
    style,
}: {
    className?: string;
    style?: CSSProperties;
}) => <span aria-hidden="true" className={`fl-skeleton ${className}`.trim()} style={style} />;

/**
 * A busy region with one visually hidden status. Everything visible inside is
 * decorative; the label is the only announced text. Without a label the
 * shapes are purely decorative, for a view that already announces its state.
 */
export const SkeletonRegion = ({
    label,
    className = '',
    children,
}: {
    label?: string | undefined;
    className?: string;
    children: ReactNode;
}) =>
    label ? (
        <div aria-busy="true" className={className}>
            <p role="status" className="sr-only">
                {label}
            </p>
            {children}
        </div>
    ) : (
        <div aria-hidden="true" className={className}>
            {children}
        </div>
    );

/** The catalogue's cover-left card: a 2:3 jacket beside title, author and summary lines. */
const CardSkeleton = ({ className = '' }: { className?: string }) => (
    <div
        className={`grid grid-cols-1 gap-4 rounded-xl border fl-border-border p-4 md:grid-cols-[clamp(6.5rem,30%,9rem)_minmax(0,1fr)] ${className}`.trim()}
    >
        <SkeletonBlock className="mx-auto aspect-[2/3] h-auto w-full max-w-44 rounded md:max-w-none" />
        <div className="min-w-0 space-y-3">
            <SkeletonBlock className="h-5 w-4/5" />
            <SkeletonBlock className="w-1/2" />
            <SkeletonBlock className="mt-5 w-11/12" />
            <SkeletonBlock className="w-2/3" />
        </div>
    </div>
);

/** One compact list row: a small jacket and two lines. */
const RowSkeleton = ({ className = '' }: { className?: string }) => (
    <div
        className={`flex items-center gap-3 rounded-lg border fl-border-border p-3 ${className}`.trim()}
    >
        <SkeletonBlock className="h-14 w-10 shrink-0 rounded" />
        <div className="min-w-0 flex-1 space-y-2">
            <SkeletonBlock className="w-3/5" />
            <SkeletonBlock className="h-3 w-2/5" />
        </div>
    </div>
);

/** Catalogue results in the reader's chosen view. */
export const CatalogueResultsSkeleton = ({
    label,
    viewMode,
    count = 6,
}: {
    label?: string;
    viewMode: string;
    count?: number;
}) => (
    <SkeletonRegion
        label={label}
        className={viewMode === 'compact' ? 'flex flex-col gap-2' : 'fl-catalogue-cards'}
    >
        {range(count).map((index) =>
            viewMode === 'compact' ? <RowSkeleton key={index} /> : <CardSkeleton key={index} />,
        )}
    </SkeletonRegion>
);

/** The highlights shelf: vertical cards in the carousel track, or cards. */
export const HighlightsSkeleton = ({ label, mode }: { label: string; mode: string }) => (
    <SkeletonRegion
        label={label}
        className={mode === 'carousel' ? 'fl-highlights-track' : 'fl-highlights-cards'}
    >
        {range(mode === 'carousel' ? 5 : 3).map((index) =>
            mode === 'carousel' ? (
                <div
                    key={index}
                    className="fl-highlight-item rounded-xl border fl-border-border p-4"
                >
                    <SkeletonBlock className="mx-auto h-52 aspect-[2/3] rounded" />
                    <SkeletonBlock className="mt-4 h-5 w-4/5" />
                    <SkeletonBlock className="mt-3 w-1/2" />
                </div>
            ) : (
                <CardSkeleton key={index} />
            ),
        )}
    </SkeletonRegion>
);

/** The item page: breadcrumb row, cover and actions beside title and details. */
export const ItemPageSkeleton = ({ label }: { label: string }) => (
    <SkeletonRegion label={label} className="mx-auto max-w-7xl px-3 py-5 sm:px-6 sm:py-8 lg:px-8">
        <div className="mb-6 flex items-center gap-2 border-b fl-border-border pb-4 sm:mb-8">
            <SkeletonBlock className="me-auto w-64 max-w-[50%]" />
            <SkeletonBlock className="h-8 w-20" />
            <SkeletonBlock className="h-8 w-20" />
        </div>
        <div className="fl-item-grid mb-12">
            <div className="fl-area-header space-y-3">
                <SkeletonBlock className="h-10 w-11/12" />
                <SkeletonBlock className="h-10 w-3/5" />
                <SkeletonBlock className="mt-5 w-48" />
            </div>
            <div className="fl-area-sidebar mx-auto w-full max-w-72 space-y-3 md:max-w-none">
                <SkeletonBlock className="aspect-[2/3] h-auto w-full" />
                <SkeletonBlock className="mt-5 h-11 w-full" />
                <SkeletonBlock className="h-11 w-full" />
            </div>
            <div className="fl-area-content space-y-3">
                <SkeletonBlock className="h-6 w-36" />
                <SkeletonBlock className="h-20 w-full" />
                <SkeletonBlock className="mt-8 h-6 w-36" />
                <SkeletonBlock className="w-full" />
                <SkeletonBlock className="w-full" />
                <SkeletonBlock className="w-2/3" />
            </div>
        </div>
    </SkeletonRegion>
);

/** Discussion: a few comments with an avatar and text lines. */
export const CommentsSkeleton = ({ label }: { label: string }) => (
    <SkeletonRegion label={label} className="mt-12 space-y-6 border-t fl-border-border pt-8">
        <SkeletonBlock className="h-8 w-56" />
        <SkeletonBlock className="h-24 w-full" />
        {range(3).map((index) => (
            <div key={index} className="flex gap-3">
                <SkeletonBlock className="h-10 w-10 shrink-0 rounded-full" />
                <div className="min-w-0 flex-1 space-y-2">
                    <SkeletonBlock className="w-32" />
                    <SkeletonBlock className="w-full" />
                    <SkeletonBlock className="w-3/4" />
                </div>
            </div>
        ))}
    </SkeletonRegion>
);

/** A bordered list such as the paged contents. */
export const ListSkeleton = ({ rows = 4 }: { rows?: number }) => (
    <div aria-hidden="true" className="rounded-lg border fl-border-border fl-bg-surface">
        {range(rows).map((index) => (
            <div
                key={index}
                className="flex items-start gap-3 border-b fl-border-border p-4 last:border-0"
            >
                <SkeletonBlock className="mt-1 h-4 w-4 shrink-0" />
                <div className="min-w-0 flex-1 space-y-2">
                    <SkeletonBlock className="w-3/5" />
                    <SkeletonBlock className="h-3 w-24" />
                </div>
            </div>
        ))}
    </div>
);

/** Author or collection cards in their responsive grid. */
export const CardGridSkeleton = ({
    label,
    className,
    count = 6,
    avatar = false,
}: {
    label: string;
    className: string;
    count?: number;
    avatar?: boolean;
}) => (
    <SkeletonRegion label={label} className={className}>
        {range(count).map((index) => (
            <div
                key={index}
                className="flex items-start gap-4 rounded-xl border fl-border-border fl-bg-surface p-5"
            >
                {avatar && <SkeletonBlock className="h-16 w-16 shrink-0 rounded-full" />}
                <div className="min-w-0 flex-1 space-y-3">
                    <SkeletonBlock className="h-5 w-3/5" />
                    <SkeletonBlock className="w-full" />
                    <SkeletonBlock className="w-4/5" />
                </div>
            </div>
        ))}
    </SkeletonRegion>
);

/** An author or collection page: its header above a grid of item cards. */
export const EntityPageSkeleton = ({
    label,
    avatar = false,
}: {
    label: string;
    avatar?: boolean;
}) => (
    <SkeletonRegion label={label} className="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        <div className="mb-8 flex items-center gap-5 border-b fl-border-border pb-6">
            {avatar && <SkeletonBlock className="h-24 w-24 shrink-0 rounded-full" />}
            <div className="min-w-0 flex-1 space-y-3">
                <SkeletonBlock className="h-9 w-72 max-w-full" />
                <SkeletonBlock className="w-full max-w-xl" />
                <SkeletonBlock className="w-2/3 max-w-md" />
            </div>
        </div>
        <div className="grid gap-4 lg:grid-cols-2 2xl:grid-cols-3">
            {range(4).map((index) => (
                <CardSkeleton key={index} />
            ))}
        </div>
    </SkeletonRegion>
);

/** My Library: the workspace navigation beside a heading and saved rows. */
export const WorkspaceSkeleton = ({ label }: { label: string }) => (
    <SkeletonRegion
        label={label}
        className="grid h-full min-h-screen gap-8 fl-bg-canvas p-4 sm:p-8 lg:grid-cols-[16rem_minmax(0,1fr)]"
    >
        <div className="hidden space-y-3 lg:block">
            <SkeletonBlock className="h-6 w-2/3" />
            {range(6).map((index) => (
                <SkeletonBlock key={index} className="h-10 w-full" />
            ))}
        </div>
        <div className="min-w-0 space-y-3">
            <SkeletonBlock className="mb-6 h-8 w-64 max-w-[60%]" />
            {range(5).map((index) => (
                <RowSkeleton key={index} />
            ))}
        </div>
    </SkeletonRegion>
);

/** One card outline for embeds and other views without page chrome. */
export const CompactSkeleton = ({ label }: { label: string }) => (
    <SkeletonRegion label={label} className="max-w-2xl py-2">
        <CardSkeleton />
    </SkeletonRegion>
);
