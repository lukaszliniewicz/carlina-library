import { __ } from '@wordpress/i18n';
import { Link } from 'react-router-dom';
import Icon from '../Icon';
import SectionHeading from './SectionHeading';
import type { ItemCredit } from './itemHeader';

export default function ItemContributors({ authors }: { authors: readonly ItemCredit[] }) {
    if (!authors.length) return null;
    return (
        <section className="mb-12 border-t fl-border-border pt-8">
            <SectionHeading
                title={
                    authors.length > 1
                        ? __('Contributors', 'free-library')
                        : __('About the Author', 'free-library')
                }
                icon="groups"
            />
            <div className="space-y-5">
                {authors.map((author, index) => {
                    const { target, name } = author;
                    return (
                        <article
                            key={`${author.id}:${index}`}
                            className="flex min-w-0 gap-4 rounded-xl border fl-border-border fl-bg-surface p-4 sm:gap-5 sm:p-5"
                        >
                            <div className="flex-shrink-0">
                                {author.photoUrl ? (
                                    <img
                                        src={author.photoUrl}
                                        alt=""
                                        loading="lazy"
                                        decoding="async"
                                        className="!h-16 !w-16 rounded-lg border fl-border-border object-cover sm:!h-20 sm:!w-20"
                                    />
                                ) : (
                                    <div className="flex h-16 w-16 items-center justify-center rounded-lg fl-bg-sunken fl-text-muted sm:h-20 sm:w-20">
                                        <Icon name="businessman" className="text-3xl" />
                                    </div>
                                )}
                            </div>
                            <div className="min-w-0 flex-1">
                                <h4 className="!mt-0 mb-2 break-words text-lg font-bold fl-text-text">
                                    {target ? (
                                        <Link to={target} className="hover:fl-text-link">
                                            {name}
                                        </Link>
                                    ) : (
                                        name
                                    )}
                                </h4>
                                {author.bio && (
                                    <div
                                        className="prose prose-sm mb-3 max-w-none break-words text-sm leading-relaxed fl-text-muted line-clamp-6"
                                        dangerouslySetInnerHTML={{ __html: author.bio }}
                                    />
                                )}
                                {target && (
                                    <Link
                                        to={target}
                                        className="inline-flex min-h-9 items-center text-sm font-semibold fl-text-link hover:underline"
                                    >
                                        {__('View profile', 'free-library')}
                                        <Icon name="arrow-right-alt2" className="ml-1" />
                                    </Link>
                                )}
                            </div>
                        </article>
                    );
                })}
            </div>
        </section>
    );
}
