import { __, sprintf } from '@wordpress/i18n';
import { Fragment, useState } from '@wordpress/element';
import { Link } from 'react-router-dom';
import type { ReactNode } from 'react';
import Icon from '../Icon';
import KeptBadge from '../KeptBadge';
import FauxCover from '../FauxCover';
import CoverImage from '../cover/CoverImage';
import EditorialRecommendationInfo from './EditorialRecommendationInfo';
import { typeLabel } from '../../utils/typeLabels';
import { contributorRoleLabel } from '../../utils/contributorRoles';
import type { ItemCoverPresentation } from './itemCover';
import type { ItemHeaderPresentation } from './itemHeader';
import { getLanguageEndonym } from './languagePresentation';
import useShareToken, { withShareTokenFragment } from '../../hooks/useShareToken';

// --- COMPONENT 1: The Left Sidebar (Cover + Actions) ---
export const ItemCover = ({
    cover,
    children,
}: {
    cover: ItemCoverPresentation;
    children?: ReactNode;
}) => {
    const { typeName, typeSlug, editorial } = cover;
    const displayType = typeLabel({ slug: typeSlug, name: typeName });
    const [failedCover, setFailedCover] = useState<{
        owner: ItemCoverPresentation;
        url: string;
    } | null>(null);
    const coverUrl = cover.artwork;
    const hasArtwork =
        coverUrl !== null && !(failedCover?.owner === cover && failedCover.url === coverUrl);

    return (
        <div className="flex flex-col gap-4">
            {/* Absolute positioning of image within an aspect container */}
            {(!editorial || hasArtwork) && (
                <div
                    className={`relative w-full ${editorial ? 'aspect-video overflow-hidden fl-bg-sunken' : 'fl-cover-frame'} rounded-xl shadow-lg border fl-border-border`}
                >
                    {hasArtwork && editorial ? (
                        <img
                            src={coverUrl ?? undefined}
                            alt={cover.jacket.title}
                            loading="eager"
                            decoding="async"
                            {...{ fetchpriority: 'high' }}
                            width={800}
                            height={1200}
                            onError={() => {
                                if (coverUrl) setFailedCover({ owner: cover, url: coverUrl });
                            }}
                            className="absolute inset-0 w-full h-full object-cover"
                        />
                    ) : hasArtwork && coverUrl ? (
                        <CoverImage
                            src={coverUrl}
                            alt={cover.jacket.title}
                            priority
                            onError={() => setFailedCover({ owner: cover, url: coverUrl })}
                        />
                    ) : (
                        <FauxCover item={cover.jacket} />
                    )}

                    {displayType && (
                        <div className="absolute top-0 left-0 bg-gray-900/80 text-white text-[10px] uppercase font-bold px-3 py-1.5 rounded-br-lg z-10 backdrop-blur-sm tracking-widest">
                            {displayType}
                        </div>
                    )}
                </div>
            )}

            {children}
        </div>
    );
};

/** The cover as a small thumbnail beside the title, for phones on a book's page. */
export const ItemCoverThumb = ({ cover }: { cover: ItemCoverPresentation }) => {
    const [failedUrl, setFailedUrl] = useState<string | null>(null);
    const coverUrl = cover.artwork;
    const hasArtwork = coverUrl !== null && failedUrl !== coverUrl;
    return (
        <div className="relative w-full overflow-hidden rounded-md border fl-border-border shadow fl-cover-frame">
            {hasArtwork && coverUrl ? (
                <CoverImage src={coverUrl} alt="" priority onError={() => setFailedUrl(coverUrl)} />
            ) : (
                <FauxCover item={cover.jacket} />
            )}
        </div>
    );
};

// --- COMPONENT 2: The Header (Title, Author, Meta Badges) ---
export const ItemHeader = ({
    header,
    textLanguage,
    thumbnail,
}: {
    header: ItemHeaderPresentation;
    /** The title's language when it differs from the page's (an untranslated item under a prefix). */
    textLanguage?: string | undefined;
    /** A small cover beside the title on phones, where the full cover would push Read off screen. */
    thumbnail?: ReactNode;
}) => {
    const { isRecommendation, editorial } = header;
    const shareToken = useShareToken();

    // Helper for formatting roles
    const formatRole = (role: string) => {
        if (!role) return null;
        const lower = role.trim().toLowerCase();
        if (lower === 'author' || lower === '') return null;
        if (lower === 'editor') return __('Ed.', 'free-library');
        return contributorRoleLabel(role);
    };

    const translations = header.editions;

    return (
        <div className="w-full">
            {/* Admin/Meta Toolbar */}
            <div className="flex flex-wrap items-center justify-between gap-3 mb-4">
                <div className="flex flex-wrap gap-2">
                    {isRecommendation && !editorial && (
                        <span className="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold fl-bg-warning-surface fl-text-warning tracking-wide uppercase border fl-border-border">
                            <Icon name="thumbs-up" className="mr-1 text-[10px]" />
                            {__('Recommended', 'free-library')}
                        </span>
                    )}
                    {header.kept && <KeptBadge kept={header.kept} />}
                    {header.isUnlisted && !header.kept && (
                        <span className="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold fl-bg-sunken fl-text-muted tracking-wide uppercase border fl-border-border">
                            <Icon name="hidden" className="mr-1 text-[10px]" />
                            {__('Unlisted', 'free-library')}
                        </span>
                    )}
                </div>
            </div>

            <div className="mb-5 flex items-start gap-4">
                {thumbnail && <div className="w-[88px] flex-none md:hidden">{thumbnail}</div>}
                <div className="min-w-0 flex-1">
                    {/* Title */}
                    <h1
                        lang={textLanguage || undefined}
                        className={`${thumbnail ? 'text-[1.375rem]' : 'text-[1.625rem]'} sm:text-3xl md:text-4xl lg:text-5xl font-semibold fl-text-text mb-2 leading-[1.15] tracking-tight mt-0`}
                    >
                        {header.title}
                    </h1>

                    {/* Authors Section */}
                    <div>
                        {header.credits.length > 0 ? (
                            <div className="text-base sm:text-lg fl-text-muted font-medium leading-relaxed flex flex-wrap items-baseline gap-x-2">
                                <span className="fl-text-muted font-normal text-base">
                                    {__('by', 'free-library')}
                                </span>
                                {header.credits.map((author, index) => {
                                    const displayRole = formatRole(author.role);
                                    const authorTarget = author.target;
                                    return (
                                        <span key={index} className="inline-flex items-baseline">
                                            {authorTarget ? (
                                                <Link
                                                    to={authorTarget}
                                                    className="fl-text-text hover:fl-text-link border-b border-transparent hover:border-blue-100 transition-all"
                                                >
                                                    {author.name}
                                                </Link>
                                            ) : (
                                                <span className="fl-text-text">{author.name}</span>
                                            )}
                                            {displayRole && (
                                                <span className="fl-text-muted text-sm ml-1.5 font-normal lowercase italic">
                                                    ({displayRole})
                                                </span>
                                            )}
                                            {index < header.credits.length - 1 && (
                                                <span className="fl-text-muted ml-1">,</span>
                                            )}
                                        </span>
                                    );
                                })}
                            </div>
                        ) : (
                            header.fallbackCredit && (
                                <div className="text-base sm:text-lg fl-text-muted font-medium">
                                    {header.fallbackCredit}
                                </div>
                            )
                        )}
                    </div>

                    {/* Current metadata-permitted sibling editions, each named in its own language. */}
                    {translations.length > 0 && (
                        <p className="mb-0 mt-2 text-sm leading-relaxed fl-text-muted wrap-anywhere">
                            {__('Also available in:', 'free-library')}{' '}
                            {translations.map((t, index) => {
                                const endonym = getLanguageEndonym(t.language, t.label);
                                // Two editions in one language are told apart by their titles.
                                const name =
                                    translations.filter((other) => other.language === t.language)
                                        .length > 1
                                        ? sprintf(
                                              /* translators: 1: language name, 2: title of the edition in that language. */
                                              __('%1$s (%2$s)', 'free-library'),
                                              endonym,
                                              t.title,
                                          )
                                        : endonym;
                                return (
                                    <Fragment key={t.id}>
                                        {index > 0 && <span aria-hidden="true"> · </span>}
                                        {t.target ? (
                                            <Link
                                                to={withShareTokenFragment(t.target, shareToken)}
                                                lang={t.language || undefined}
                                                title={t.title}
                                                className="break-keep font-semibold fl-text-link hover:underline"
                                            >
                                                {name}
                                            </Link>
                                        ) : (
                                            <span
                                                lang={t.language || undefined}
                                                title={t.title}
                                                className="break-keep"
                                            >
                                                {name}
                                            </span>
                                        )}
                                    </Fragment>
                                );
                            })}
                        </p>
                    )}
                </div>
            </div>

            {editorial && <EditorialRecommendationInfo recommendation={editorial} />}

            {/* A member's recommendation: their words, then who they are. The opening mark sits
                in the gutter, so it never covers the text, and takes the theme's colours. */}
            {isRecommendation && !editorial && (header.reason || header.submitter) && (
                <figure className="mx-0 mb-0 mt-8 rounded-xl border fl-border-border fl-bg-sunken p-5 sm:p-6">
                    {header.reason ? (
                        <blockquote className="relative m-0 ps-8 sm:ps-10">
                            <span
                                aria-hidden="true"
                                className="pointer-events-none absolute start-0 top-0 select-none font-serif text-5xl leading-[0.8] fl-text-link opacity-70"
                            >
                                “
                            </span>
                            <p className="m-0 font-serif text-lg italic leading-relaxed fl-text-text">
                                {header.reason}
                            </p>
                        </blockquote>
                    ) : (
                        <p className="m-0 italic fl-text-muted">
                            {__('This item was recommended for the library.', 'free-library')}
                        </p>
                    )}

                    {header.submitter && (
                        <figcaption className="mt-4 flex items-center gap-3 border-t fl-border-border pt-4">
                            {header.submitter.avatarUrl ? (
                                <img
                                    src={header.submitter.avatarUrl}
                                    className="h-10 w-10 flex-shrink-0 rounded-full border fl-border-border object-cover"
                                    alt=""
                                    loading="lazy"
                                    decoding="async"
                                    width={40}
                                    height={40}
                                />
                            ) : (
                                <span
                                    aria-hidden="true"
                                    className="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full border fl-border-border fl-bg-surface text-sm font-bold fl-text-muted"
                                >
                                    {(header.submitter.name || '?').charAt(0).toUpperCase()}
                                </span>
                            )}
                            <span className="flex min-w-0 flex-col">
                                <span className="text-xs fl-text-muted">
                                    {__('Recommended by', 'free-library')}
                                </span>
                                {header.submitter.profileUrl ? (
                                    <a
                                        href={header.submitter.profileUrl}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="font-bold fl-text-text hover:fl-text-link hover:underline"
                                    >
                                        {header.submitter.name}
                                    </a>
                                ) : (
                                    <span className="font-bold fl-text-text">
                                        {header.submitter.name}
                                    </span>
                                )}
                            </span>
                        </figcaption>
                    )}
                </figure>
            )}
        </div>
    );
};
