import type { MobiBook, MobiSection, MobiTocItem } from '../../../vendor/foliate-js/mobi.js';
import { failUnreadable } from './kindleHeader';
import { FORBIDDEN, isScriptUrl } from './kindlePlain';
import type { ConversionContext } from './kindleResources';
import {
    isRemoteOrData,
    resolveRecordHref,
    resolveResourceUrl,
    resolveStylesheetUrl,
    rewriteCss,
} from './kindleResources';
import {
    collapseWhitespace,
    EPUB_NS,
    escapeAttribute,
    escapeText,
    pad5,
    serializeAttributes,
    serializeNode,
    XHTML_NS,
} from './kindleXhtml';

export interface AnchorTarget {
    section: number;
    anchor: string;
}

export interface AnchorTargets {
    positionTargets: Map<string, AnchorTarget>;
    fileposTargets: Map<number, AnchorTarget>;
}

/** Attributes that hold CSS: a drawing says fill="url(#pattern)" outside its style. */
const CSS_ATTRIBUTES = /^(?:style|fill|stroke|filter|mask|cursor|clip-path|marker(?:-\w+)?)$/i;
const RESOURCE_ATTRIBUTES = new Set(
    'src poster data action formaction xlink:href background'.split(' '),
);

function removeNode(node: Node) {
    node.parentNode?.removeChild(node);
}

function rejectElement(element: Element): false {
    removeNode(element);
    return false;
}

export function makeDeterministicId(doc: Document, base: string) {
    const existing = new Set(
        Array.from(doc.querySelectorAll('[id]'), (el) => el.getAttribute('id')),
    );
    if (!existing.has(base)) return base;
    let suffix = 1;
    while (existing.has(`${base}-${suffix}`)) suffix++;
    return `${base}-${suffix}`;
}

function moveFileposAnchors(
    doc: Document,
    sectionIndex: number,
    targets: Map<number, AnchorTarget>,
) {
    for (const placeholder of Array.from(doc.querySelectorAll('a[id^="filepos"]'))) {
        const id = placeholder.getAttribute('id') ?? '';
        if (
            !/^filepos\d+$/.test(id) ||
            placeholder.textContent?.trim() ||
            placeholder.children.length
        )
            continue;
        const number = Number(id.slice(7));
        if (!Number.isFinite(number)) continue;
        let next = placeholder.nextSibling;
        while (next?.nodeType === 3 && !next.nodeValue?.trim()) next = next.nextSibling;
        const element = next?.nodeType === 1 ? (next as Element) : null;
        const anchor = element?.getAttribute('id') ?? id;
        if (element) {
            if (!element.hasAttribute('id')) element.setAttribute('id', id);
            removeNode(placeholder);
        }
        targets.set(number, { section: sectionIndex, anchor });
    }
}

export function parsePosHref(value: string) {
    const match = /kindle:pos:fid:([0-9A-Za-z]+):off:([0-9A-Za-z]+)/i.exec(value);
    return match ? `kindle:pos:fid:${match[1]}:off:${match[2]}` : null;
}

async function safe<T>(action: () => T | Promise<T>): Promise<T | undefined> {
    try {
        return await action();
    } catch {
        return undefined;
    }
}

async function resolvePosTargets(
    ctx: ConversionContext,
    docs: readonly (Document | null)[],
    hrefs: readonly string[],
) {
    const targets = new Map<string, AnchorTarget>();
    for (const href of hrefs) {
        const key = parsePosHref(href);
        if (!key || targets.has(key)) continue;
        const location = await safe(() => ctx.book.resolveHref(key));
        const targetDoc = location ? docs[location.index] : null;
        const element = targetDoc ? await safe(() => location?.anchor(targetDoc) ?? null) : null;
        if (!location || !targetDoc || !element) continue;
        let anchor = element.getAttribute('id');
        if (!anchor) {
            const match = /fid:([^:]+):off:(.+)$/.exec(key);
            const fid = (match?.[1] ?? '0').toUpperCase().padStart(4, '0');
            const off = (match?.[2] ?? '0').toUpperCase().padStart(10, '0');
            anchor = makeDeterministicId(targetDoc, `kpos-${fid}-${off}`);
            element.setAttribute('id', anchor);
        }
        targets.set(key, { section: location.index, anchor });
    }
    return targets;
}

function collectPosHrefs(
    docs: readonly (Document | null)[],
    toc?: readonly MobiTocItem[],
): string[] {
    const found = new Set<string>();
    const add = (value?: string) => {
        const href = value?.trim();
        if (href && /^kindle:pos:/i.test(href)) found.add(href);
    };
    for (const doc of docs) {
        for (const el of Array.from(doc?.querySelectorAll('[href]') ?? []))
            add(el.getAttribute('href') ?? undefined);
    }
    const visit = (items?: readonly MobiTocItem[]) =>
        items?.forEach((item) => {
            add(item.href);
            visit(item.subitems);
        });
    visit(toc);
    return [...found];
}

export async function prepareAnchors(
    ctx: ConversionContext,
    docs: readonly (Document | null)[],
    book: MobiBook,
) {
    const fileposTargets = new Map<number, AnchorTarget>();
    if (ctx.isKf8) {
        const positionTargets = await resolvePosTargets(ctx, docs, collectPosHrefs(docs, book.toc));
        return { positionTargets, fileposTargets };
    }
    docs.forEach((doc, index) => {
        if (doc) moveFileposAnchors(doc, index, fileposTargets);
    });
    return { positionTargets: new Map(), fileposTargets };
}

export async function loadDocuments(book: MobiBook) {
    const docs: (Document | null)[] = [];
    let readable = 0;
    for (const section of book.sections ?? []) {
        if (!section?.createDocument) {
            docs.push(null);
            continue;
        }
        const doc = await safe(() => section.createDocument!());
        if (!doc?.documentElement || doc.querySelector('parsererror')) failUnreadable();
        readable += (doc.documentElement.textContent ?? '').trim().length;
        // A book of pictures has no text, and can be read all the same.
        readable += doc.querySelectorAll('img, image').length;
        docs.push(doc);
    }
    if (readable === 0) failUnreadable();
    return docs;
}

function crossHref(target: AnchorTarget) {
    return `../text/${pad5(target.section + 1)}.xhtml#${target.anchor}`;
}

async function prepareElement(
    ctx: ConversionContext,
    element: Element,
    tag: string,
    targets: AnchorTargets,
) {
    if (tag === 'guide' || tag === 'meta' || FORBIDDEN.has(tag)) return rejectElement(element);
    if (tag === 'link') {
        const rel = (element.getAttribute('rel') ?? '').toLowerCase();
        if (!rel.includes('stylesheet')) return rejectElement(element);
        const href = await resolveStylesheetUrl(ctx, element.getAttribute('href') ?? '');
        if (!href) return rejectElement(element);
        element.setAttribute('href', href);
        element.setAttribute('rel', 'stylesheet');
        element.removeAttribute('type');
    }
    const rec = element.getAttribute('recindex');
    const media = element.getAttribute('mediarecindex');
    const image = tag === 'img' || tag === 'image';
    for (const value of image ? [rec, media] : [media]) {
        if (!value) continue;
        const href = await resolveRecordHref(ctx, Number(value) - 1);
        if (href) element.setAttribute('src', href);
        else if (image && value === rec) element.removeAttribute('src');
    }
    if (!image && rec) {
        const poster = await resolveRecordHref(ctx, Number(rec) - 1);
        if (poster) element.setAttribute('poster', poster);
    }
    element.removeAttribute('recindex');
    element.removeAttribute('mediarecindex');
    for (const name of ['src', 'href', 'poster', 'xlink:href', 'data', 'background']) {
        const value = element.getAttribute(name)?.trim();
        if (!value || !/kindle:(embed|flow):/i.test(value)) continue;
        if ((tag === 'a' || tag === 'area') && value.toLowerCase().startsWith('kindle:pos:'))
            continue;
        const href = await resolveResourceUrl(ctx, value, 'text', false);
        if (href) element.setAttribute(name, href);
        else element.removeAttribute(name);
    }
    if (tag === 'a' || tag === 'area') {
        const filepos = element.getAttribute('filepos');
        const fileTarget = filepos ? targets.fileposTargets.get(Number(filepos)) : undefined;
        if (fileTarget) element.setAttribute('href', crossHref(fileTarget));
        if (filepos) element.removeAttribute('filepos');
        const posKey = parsePosHref(element.getAttribute('href') ?? '');
        const posTarget = posKey ? targets.positionTargets.get(posKey) : undefined;
        if (posKey) element.setAttribute('href', posTarget ? crossHref(posTarget) : '');
        if (posKey && !posTarget) element.removeAttribute('href');
    }
    return true;
}

function sanitizeSrcset(value: string) {
    return value
        .split(',')
        .map((candidate) => candidate.trim())
        .filter((candidate) => candidate && !isRemoteOrData(candidate.split(/\s+/)[0] ?? ''))
        .join(', ');
}

function sanitizeAttributes(element: Element, tag: string) {
    const link = tag === 'a' || tag === 'area';
    for (const attribute of Array.from(element.attributes)) {
        const name = attribute.name.toLowerCase();
        const value = attribute.value.trim();
        if (name === 'xmlns' || name.startsWith('xmlns:')) continue;
        if (name === 'srcset' || name === 'imagesrcset') {
            const kept = sanitizeSrcset(attribute.value);
            if (kept) element.setAttribute(attribute.name, kept);
            else element.removeAttribute(attribute.name);
            continue;
        }
        const compact = value.replace(/[\u0000-\u0020]+/g, '');
        const bad =
            name.startsWith('on') ||
            name === 'filepos' ||
            name === 'ping' ||
            isScriptUrl(value) ||
            (link && name === 'href' && /^(?:data|blob):/i.test(compact)) ||
            ((RESOURCE_ATTRIBUTES.has(name) || (name === 'href' && !link)) &&
                isRemoteOrData(value)) ||
            (tag === 'use' &&
                name === 'href' &&
                !value.startsWith('#') &&
                !value.startsWith('../res/'));
        if (bad) element.removeAttribute(attribute.name);
    }
}

export async function processDocuments(
    ctx: ConversionContext,
    docs: readonly (Document | null)[],
    targets: AnchorTargets,
) {
    for (const doc of docs) {
        const root = doc?.documentElement;
        if (!root) continue;
        const elements = Array.from(root.querySelectorAll('*'));
        if (!elements.includes(root)) elements.unshift(root);
        const attached = (element: Element) => element === root || root.contains(element);
        for (const element of elements) {
            if (!attached(element)) continue;
            const tag = (element.localName || element.tagName).toLowerCase();
            if (!(await prepareElement(ctx, element, tag, targets))) continue;
            for (const { name, value } of Array.from(element.attributes)) {
                if (!CSS_ATTRIBUTES.test(name)) continue;
                const rewritten = await rewriteCss(ctx, value, 'text');
                if (rewritten.trim()) element.setAttribute(name, rewritten);
                else element.removeAttribute(name);
            }
            sanitizeAttributes(element, tag);
        }
        for (const element of Array.from(root.querySelectorAll('style'))) {
            if (attached(element)) {
                element.textContent = await rewriteCss(ctx, element.textContent ?? '', 'text');
            }
        }
        for (const element of Array.from(root.querySelectorAll('img, image'))) {
            if (!attached(element)) continue;
            const src =
                element.getAttribute('src') ??
                element.getAttribute('xlink:href') ??
                element.getAttribute('href');
            const ok =
                src &&
                !isRemoteOrData(src) &&
                !src.toLowerCase().startsWith('kindle:') &&
                (src.startsWith('../res/') ||
                    (element.localName === 'image' && src.startsWith('#')));
            if (!ok) removeNode(element);
        }
    }
}

function xhtmlShell(language: string, head: string, body: string | null, bodyAttrs = '') {
    const lang = escapeAttribute(language);
    const bodyPart =
        body === null ? `<body${bodyAttrs}></body>` : `<body${bodyAttrs}>\n${body}\n</body>`;
    return (
        `<?xml version="1.0" encoding="utf-8"?>\n<!DOCTYPE html>\n` +
        `<html xmlns="${XHTML_NS}" xmlns:epub="${EPUB_NS}" xml:lang="${lang}" lang="${lang}">\n` +
        `<head>\n<meta charset="utf-8"/>\n${head}\n</head>\n${bodyPart}\n</html>\n`
    );
}

function buildSectionXhtml(
    doc: Document,
    language: string,
    fallbackTitle: string,
    viewport: string | null,
) {
    const html = doc.documentElement;
    if (!html) failUnreadable();
    let head: Element | null = doc.querySelector('head');
    if (!head) head = html.insertBefore(doc.createElementNS(XHTML_NS, 'head'), html.firstChild);
    let body: Element | null = doc.querySelector('body');
    if (!body) body = html.appendChild(doc.createElementNS(XHTML_NS, 'body'));
    const title =
        collapseWhitespace(doc.querySelector('title')?.textContent ?? '') || fallbackTitle;
    const headElements = Array.from(head.children)
        .filter((element) => element.localName === 'link' || element.localName === 'style')
        .map((element) => serializeNode(element));
    const headHtml =
        `<title>${escapeText(title)}</title>` +
        (viewport ? `\n<meta name="viewport" content="${escapeAttribute(viewport)}"/>` : '') +
        (headElements.length ? `\n${headElements.join('\n')}` : '');
    const bodyAttributes = body.namespaceURI === XHTML_NS ? serializeAttributes(body) : '';
    const bodyContent = Array.from(body.childNodes)
        .map((child) => serializeNode(child))
        .join('');
    return xhtmlShell(language, headHtml, bodyContent, bodyAttributes);
}

export function buildSectionFiles(
    docs: readonly (Document | null)[],
    sections: readonly (MobiSection | undefined)[],
    title: string,
    language: string,
    viewport: string | null,
) {
    return {
        files: docs.map((doc, index) => ({
            path: `text/${pad5(index + 1)}.xhtml`,
            text: doc
                ? buildSectionXhtml(doc, language, `${title} - ${index + 1}`, viewport)
                : xhtmlShell(language, '<title></title>', null),
        })),
        linear: docs.map((_, index) => sections[index]?.linear !== 'no'),
    };
}
