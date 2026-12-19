interface FauxCoverProps {
    item: {
        id?: number;
        title?: string;
        item_author?: string;
        author_name?: string;
        authors_full?: readonly {
            readonly display_name?: string;
            readonly name?: string;
            readonly role?: string;
        }[];
        date_display?: string | undefined;
    };
    compact?: boolean;
}

/** A presentation-only jacket; no generated image or catalogue write. */
const FauxCover = ({ item, compact = false }: FauxCoverProps) => {
    const title = String(item.title || '').trim();
    const credits = item.authors_full || [];
    const mainAuthor =
        credits.find((credit) => credit.role === 'author' || credit.role === 'corporate_author') ||
        credits.find((credit) => !credit.role);
    const author = String(
        credits.length
            ? mainAuthor?.display_name || mainAuthor?.name || ''
            : item.item_author || item.author_name || '',
    ).trim();
    const date = String(item.date_display ?? '');
    const year = date.match(/\b[0-9]{4}\b/)?.[0] || '';
    const tone = Math.abs(Math.trunc(Number(item.id) || 0)) % 5;
    // Three type sizes keep every jacket composed alike in its fixed 2:3 frame.
    const titleLength = title.length > 60 ? 'long' : title.length > 28 ? 'medium' : 'short';

    return (
        <div
            className={`fl-faux-cover${compact ? ' fl-faux-cover--compact' : ''}`}
            data-cover-tone={tone}
            data-cover-title-length={titleLength}
            role="img"
            aria-label={[title, author, year].filter(Boolean).join(' · ')}
        >
            <div className="fl-faux-cover-sheet" aria-hidden="true">
                <span className="fl-faux-cover-title" dir="auto">
                    {title}
                </span>
                {author && (
                    <span className="fl-faux-cover-author" dir="auto">
                        {author}
                    </span>
                )}
                <span className="fl-faux-cover-rule" />
                {year && <span className="fl-faux-cover-year">{year}</span>}
            </div>
        </div>
    );
};

export default FauxCover;
