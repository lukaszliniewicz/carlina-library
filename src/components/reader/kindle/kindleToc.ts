import { __ } from '@wordpress/i18n';
import type { MobiTocItem } from '../../../vendor/foliate-js/mobi.js';
import type { ConversionContext } from './kindleResources';
import type { AnchorTarget, AnchorTargets } from './kindleText';
import { makeDeterministicId, parsePosHref } from './kindleText';
import { collapseWhitespace, pad5 } from './kindleXhtml';

export interface ResolvedTocEntry {
    label: string;
    href: string;
    subitems?: ResolvedTocEntry[];
}

function tocLabels(
    ctx: ConversionContext,
    docs: readonly (Document | null)[],
    fileposTargets: Map<number, AnchorTarget>,
): string[] {
    const href =
        ctx.book.landmarks?.find((item) => item.type?.some((type) => type.includes('toc')))?.href ??
        '';
    const match = /filepos:(\d+)/.exec(href);
    const target = match ? fileposTargets.get(Number(match[1])) : undefined;
    const doc = target ? docs[target.section] : null;
    if (!doc) return [];
    return Array.from(doc.querySelectorAll('a[filepos]'), (a) =>
        collapseWhitespace(a.textContent ?? ''),
    );
}

function mapTocItem(
    ctx: ConversionContext,
    item: MobiTocItem,
    labels: readonly string[],
    state: { index: number },
    targets: AnchorTargets,
): ResolvedTocEntry | null {
    const href = item.href?.trim() ?? '';
    const match = /filepos:(\d+)/.exec(href);
    const posKey = href.toLowerCase().startsWith('kindle:pos:') ? parsePosHref(href) : null;
    let target: AnchorTarget | undefined;
    if (posKey) target = targets.positionTargets.get(posKey);
    else if (match) target = targets.fileposTargets.get(Number(match[1]));
    const rawLabel = labels[state.index++] ?? '';
    const children = (item.subitems ?? [])
        .map((child) => mapTocItem(ctx, child, labels, state, targets))
        .filter((entry): entry is ResolvedTocEntry => entry !== null);
    const label =
        ctx.isKf8 && item.label?.trim()
            ? collapseWhitespace(item.label)
            : rawLabel || collapseWhitespace(item.label ?? '') || __('Section', 'free-library');
    if (!target) {
        const first = children[0];
        return first ? { label, href: first.href, subitems: children } : null;
    }
    const hrefOut = `text/${pad5(target.section + 1)}.xhtml#${target.anchor}`;
    return children.length
        ? { label, href: hrefOut, subitems: children }
        : { label, href: hrefOut };
}

function headingToc(bookTitle: string, docs: readonly (Document | null)[]): ResolvedTocEntry[] {
    const entries: ResolvedTocEntry[] = [];
    for (const [index, doc] of docs.entries()) {
        const heading = doc?.querySelector('h1, h2, h3, h4, h5, h6');
        const label = collapseWhitespace(heading?.textContent ?? '');
        if (!doc || !heading || !label) continue;
        const id =
            heading.getAttribute('id') ??
            (() => {
                const next = makeDeterministicId(doc, `heading-${pad5(index + 1)}`);
                heading.setAttribute('id', next);
                return next;
            })();
        entries.push({ label, href: `text/${pad5(index + 1)}.xhtml#${id}` });
    }
    if (entries.length) return entries;
    const first = docs.findIndex((doc) => doc !== null);
    if (first < 0) return [];
    return [{ label: bookTitle, href: `text/${pad5(first + 1)}.xhtml` }];
}

export function resolveToc(
    ctx: ConversionContext,
    rawToc: readonly MobiTocItem[] | undefined,
    docs: readonly (Document | null)[],
    targets: AnchorTargets,
): ResolvedTocEntry[] {
    const labels = ctx.isKf8 ? [] : tocLabels(ctx, docs, targets.fileposTargets);
    const state = { index: 0 };
    const entries = (rawToc ?? [])
        .map((item) => mapTocItem(ctx, item, labels, state, targets))
        .filter((entry): entry is ResolvedTocEntry => entry !== null && entry.href !== '');
    if (entries.length) return entries;
    const title =
        collapseWhitespace(ctx.book.metadata.title ?? '') || __('Untitled', 'free-library');
    return headingToc(title, docs);
}
