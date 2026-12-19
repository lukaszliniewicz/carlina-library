/**
 * The start (anatomy 7.1, a product without assignments): "Everything in %s" with the
 * filters and one row per kind, for everyone with a role.
 */
import { addCounts, entryFor, languagesOf, useReview } from './reviewContext';
import { Filters, LanguageTabs, Meta, ViewLink, ViewTitle, countWords } from './reviewParts';
import type { ReactNode } from 'react';
import type { ReviewView } from './reviewRoute';
import type { ReviewRole } from './reviewTypes';
import { languageName, own, word } from './reviewWords';

/** The role sentence under the language tabs, from the summary's role. */
function roleLine(role: ReviewRole, language: string): string {
    if (role === 'staff') return word('As staff, you can do everything an editor can.');
    if (role === 'editor') return word('You are an editor for %s.', languageName(language));
    return word('You are a reviewer for %s.', languageName(language));
}

export function ReviewHeader({
    language,
    viewFor,
    children,
}: {
    language: string;
    viewFor: (language: string) => ReviewView;
    children?: ReactNode;
}) {
    const { summary } = useReview();
    const entry = entryFor(summary, language);
    return (
        <header className="iarf-review__header">
            <LanguageTabs languages={languagesOf(summary)} current={language} viewFor={viewFor} />
            {entry && <p className="iarf-review__role">{roleLine(entry.role, language)}</p>}
            {children}
        </header>
    );
}

export function ReviewStart({ language }: { language: string }) {
    const { summary, status } = useReview();
    const entry = entryFor(summary, language);
    if (!entry) return null;
    const suggestions = summary.features.includes('suggestions');
    const totals = addCounts(entry.kinds);
    return (
        <>
            <ReviewHeader language={language} viewFor={(tag) => ({ name: 'start', language: tag })}>
                {entry.role === 'staff' && (
                    <p className="fl-review-people-link">
                        <ViewLink
                            className="iarf-review-link"
                            to={{ name: 'people', language, page: 1 }}
                        >
                            {word('People')}
                        </ViewLink>
                    </p>
                )}
            </ReviewHeader>
            {status && (
                <p className="iarf-review-status" role="status">
                    {status}
                </p>
            )}
            <section className="iarf-review-section" aria-labelledby="fl-review-everything">
                <ViewTitle className="iarf-review-section__title" id="fl-review-everything">
                    {word('Everything in %s', languageName(language))}
                </ViewTitle>
                <Filters
                    counts={totals}
                    current={null}
                    suggestions={suggestions}
                    viewFor={(filter) => ({
                        name: 'queue',
                        language,
                        kind: null,
                        filter,
                        q: '',
                        page: 1,
                    })}
                />
                <ul className="iarf-review-list">
                    {entry.kinds.map((kind) => {
                        const linked = kind.opens === 'link';
                        return (
                            <li key={kind.kind} className="iarf-review-row">
                                <div className="iarf-review-row__text">
                                    <ViewLink
                                        className="iarf-review-row__title"
                                        to={{
                                            name: 'queue',
                                            language,
                                            kind: kind.kind,
                                            filter: kind.counts.to_review ? 'to_review' : null,
                                            q: '',
                                            page: 1,
                                        }}
                                    >
                                        {kind.label}
                                    </ViewLink>
                                    <Meta>{countWords(kind.counts, kind.total, suggestions)}</Meta>
                                    {linked && (
                                        <span className="iarf-review-row__meta">
                                            {own.courseLine()}
                                        </span>
                                    )}
                                </div>
                            </li>
                        );
                    })}
                </ul>
                {!entry.kinds.length && (
                    <p className="iarf-review-empty">{word('Nothing here.')}</p>
                )}
            </section>
        </>
    );
}
