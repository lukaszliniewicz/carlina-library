import { readParentMetadata } from './metadataFields';
import { __ } from '@wordpress/i18n';
import { Link } from 'react-router-dom';
import Icon from '../Icon';
import { itemPath } from '../../utils/itemPath';
import type { StructureNode } from './itemStructure';

interface PeriodicalArchiveProps {
    issues: readonly StructureNode[];
    parentThumbnail?: string | null;
    parentTitle: string;
}

const PeriodicalArchive = ({ issues, parentThumbnail, parentTitle }: PeriodicalArchiveProps) => {
    if (!issues || issues.length === 0) return null;

    // Display issues in the pre-sorted order received
    const sortedIssues = issues;

    return (
        <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 gap-6">
            {sortedIssues.map((issue) => {
                const displayThumb = issue.thumbnail || parentThumbnail;
                const { primary: primaryMeta, secondary: secondaryMeta } = readParentMetadata(
                    issue.source,
                );
                const target = itemPath(issue.slug) || null;
                const className =
                    'group flex flex-col h-full hover:-translate-y-1 transition-transform duration-200';

                const content = (
                    <>
                        <div className="aspect-[3/4] fl-bg-surface rounded-lg border fl-border-border overflow-hidden shadow-sm hover:shadow-md transition-shadow relative mb-3">
                            {displayThumb ? (
                                <img
                                    src={displayThumb}
                                    alt={issue.title || parentTitle}
                                    loading="lazy"
                                    decoding="async"
                                    className="w-full h-full object-cover"
                                />
                            ) : (
                                <div className="w-full h-full fl-bg-sunken flex items-center justify-center fl-text-muted">
                                    <Icon name="media-document" className="text-4xl" />
                                </div>
                            )}

                            {/* Hover Gradient Overlay */}
                            <div className="absolute inset-0 bg-gradient-to-t from-black/20 to-transparent opacity-0 group-hover:opacity-100 transition-opacity"></div>
                        </div>

                        <div className="px-1">
                            <h4 className="font-bold fl-text-text text-sm leading-snug group-hover:fl-text-link transition-colors line-clamp-2 mb-1">
                                {issue.title || `${__('Issue', 'free-library')} ${issue.id}`}
                            </h4>

                            {primaryMeta.length > 0 && (
                                <div className="text-xs font-medium fl-text-text mb-0.5 truncate">
                                    {primaryMeta
                                        .map((m) => (m.label ? `${m.label}: ` : '') + m.value)
                                        .join(' • ')}
                                </div>
                            )}

                            {secondaryMeta.length > 0 && (
                                <div className="text-[11px] fl-text-muted flex flex-col gap-0.5 mt-1">
                                    {secondaryMeta.map((m) => (
                                        <span key={m.key} className="truncate">
                                            {m.label && (
                                                <span className="font-medium mr-1">{m.label}:</span>
                                            )}
                                            {m.value}
                                        </span>
                                    ))}
                                </div>
                            )}
                        </div>
                    </>
                );
                return target ? (
                    <Link key={issue.id} to={target} className={className}>
                        {content}
                    </Link>
                ) : (
                    <div key={issue.id} className={className}>
                        {content}
                    </div>
                );
            })}
        </div>
    );
};

export default PeriodicalArchive;
