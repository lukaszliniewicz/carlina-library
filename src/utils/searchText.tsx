import { Fragment } from '@wordpress/element';
import { decodeCitationEntities } from './citationText';

/** Keep original UTF-16 offsets while folding typography and whitespace. */
export function searchableText(raw: string) {
    let text = '';
    const starts: number[] = [],
        ends: number[] = [];
    for (let at = 0; at < raw.length;) {
        const codePoint = raw.codePointAt(at);
        if (codePoint === undefined) break;
        const point = String.fromCodePoint(codePoint);
        const end = at + point.length;
        // Discretionary hyphens and line-broken words are presentation, not spelling.
        if (point === '\u00ad') {
            at = end;
            continue;
        }
        const continuation = point === '-' ? raw.slice(end).match(/^\s*\n\s*(?=\p{L})/u) : null;
        if (continuation) {
            at = end + continuation[0].length;
            continue;
        }
        const folded = point.normalize('NFKD').replace(/\p{M}/gu, '').toLowerCase();
        if (!folded && /\p{M}/u.test(point) && ends.length) ends[ends.length - 1] = end;
        for (const character of folded) {
            const value = /\s/u.test(character) ? ' ' : character;
            if (value === ' ' && text.endsWith(' ')) {
                ends[ends.length - 1] = end;
                continue;
            }
            text += value;
            for (let unit = 0; unit < value.length; unit++) {
                starts.push(at);
                ends.push(end);
            }
        }
        at = end;
    }
    return { text, starts, ends };
}

export function searchRanges(raw: string, terms: string[], mapped = searchableText(raw)) {
    const ranges: { start: number; end: number }[] = [];
    for (const term of terms) {
        const needle = searchableText(term).text.trim();
        if (!needle) continue;
        let at = 0;
        while ((at = mapped.text.indexOf(needle, at)) !== -1) {
            const start = mapped.starts[at];
            const end = mapped.ends[at + needle.length - 1];
            if (start !== undefined && end !== undefined) ranges.push({ start, end });
            at += needle.length;
        }
    }
    return ranges.sort((a, b) => a.start - b.start || b.end - a.end);
}

export function queryHighlightTerms(query: string) {
    return [...query.matchAll(/(-?)"([^"]+)"|(\S+)/gu)]
        .filter((match) => match[1] !== '-' && !match[3]?.startsWith('-'))
        .map((match) => match[2] || match[3])
        .filter((term): term is string => typeof term === 'string' && term.length > 0);
}

export function HighlightedText({ text, terms }: { text: string; terms: string[] }) {
    let end = 0;
    const pieces: React.ReactNode[] = [];
    for (const range of searchRanges(text, terms)) {
        if (range.start < end) continue;
        pieces.push(
            <Fragment key={`text-${range.start}`}>{text.slice(end, range.start)}</Fragment>,
        );
        pieces.push(
            <mark key={`hit-${range.start}`} className="fl-search-mark">
                {text.slice(range.start, range.end)}
            </mark>,
        );
        end = range.end;
    }
    pieces.push(<Fragment key="tail">{text.slice(end)}</Fragment>);
    return <>{pieces}</>;
}

export function searchSnippet(raw: string, terms: string[], length = 210) {
    const first = searchRanges(raw, terms)[0];
    const start = first ? Math.max(0, first.start - 65) : 0;
    return (
        (start ? '…' : '') +
        raw.slice(start, start + length) +
        (start + length < raw.length ? '…' : '')
    );
}

/** Search snippets use plain text; source markup is never rendered as HTML. */
export function searchHtmlText(html: string) {
    return decodeCitationEntities(
        html
            .replace(/<(script|style|noscript)\b[^>]*>[\s\S]*?<\/\1\s*>/gi, '')
            .replace(/<[^>]*>/g, ' '),
    )
        .replace(/\s+/g, ' ')
        .trim();
}
