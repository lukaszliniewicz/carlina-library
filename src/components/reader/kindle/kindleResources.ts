import type { MOBI, MobiBook } from '../../../vendor/foliate-js/mobi.js';
import { plainCss, plainSvg } from './kindlePlain';
import { pad5 } from './kindleXhtml';

interface PackagedFile {
    path: string;
    id: string;
}

export interface OutputResource extends PackagedFile {
    mediaType: string;
    bytes: Uint8Array;
}

export interface StyleSheetFile extends PackagedFile {
    text: string;
}

export interface ConversionContext {
    mobi: MOBI;
    book: MobiBook;
    isKf8: boolean;
    resources: Map<string, OutputResource>;
    recordResources: Map<number, Promise<OutputResource | null>>;
    flowResources: Map<number, Promise<OutputResource | null>>;
    stylesheets: Map<number, StyleSheetFile>;
}

const MEDIA_TYPES: Record<string, string> = Object.fromEntries(
    'png:image/png jpg:image/jpeg gif:image/gif webp:image/webp svg:image/svg+xml ttf:font/ttf otf:font/otf woff:font/woff woff2:font/woff2 css:text/css bin:application/octet-stream'
        .split(' ')
        .map((pair) => pair.split(':') as [string, string]),
);
const MAGIC: [string, number[]][] = [
    ['png', [0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]],
    ['jpg', [0xff, 0xd8, 0xff]],
    ['gif', [0x47, 0x49, 0x46, 0x38]],
    ['webp', [0x52, 0x49, 0x46, 0x46]],
];

function startsWithBytes(bytes: Uint8Array, expected: readonly number[]) {
    return (
        bytes.length >= expected.length && expected.every((byte, index) => bytes[index] === byte)
    );
}

function asciiPrefix(bytes: Uint8Array, length: number) {
    return Array.from(bytes.subarray(0, Math.min(length, bytes.length)), (byte) =>
        String.fromCharCode(byte),
    ).join('');
}

function sniffResource(bytes: Uint8Array, hint?: string): { ext: string; mediaType: string } {
    const result = (ext: string) => ({
        ext,
        mediaType: MEDIA_TYPES[ext] ?? 'application/octet-stream',
    });
    const p4 = asciiPrefix(bytes, 4);
    for (const [ext, signature] of MAGIC) {
        if (startsWithBytes(bytes, signature)) {
            if (ext !== 'webp' || asciiPrefix(bytes.slice(8, 12), 4) === 'WEBP') return result(ext);
        }
    }
    const asciiTypes: Record<string, string> = { OTTO: 'otf', wOFF: 'woff', wOF2: 'woff2' };
    if (asciiTypes[p4]) return result(asciiTypes[p4]);
    if (startsWithBytes(bytes, [0, 1, 0, 0]) || p4 === 'true' || p4 === 'ttcf')
        return result('ttf');
    if (asciiPrefix(bytes, 512).toLowerCase().includes('<svg')) return result('svg');
    const mime = hint?.trim().toLowerCase().split(';')[0]?.trim() ?? '';
    const hinted = Object.keys(MEDIA_TYPES).find((key) => MEDIA_TYPES[key] === mime);
    return result(hinted ?? 'bin');
}

function hrefFrom(resource: { path: string } | null, directory: 'styles' | 'text') {
    if (!resource) return null;
    return resource.path.startsWith(`${directory}/`)
        ? resource.path.slice(directory.length + 1)
        : `../${resource.path}`;
}

async function cachedResource(
    ctx: ConversionContext,
    key: number,
    cache: Map<number, Promise<OutputResource | null>>,
    load: () => Promise<ArrayBuffer | Uint8Array>,
    prefix: string,
    hint?: string,
) {
    const existing = cache.get(key);
    if (existing) return existing;
    const pending = (async (): Promise<OutputResource | null> => {
        const raw = await load().catch(() => null);
        if (!raw) return null;
        let bytes: Uint8Array = new Uint8Array(raw as ArrayBuffer);
        if (bytes.length === 0) return null;
        const sniffed = sniffResource(bytes, hint);
        if (sniffed.ext === 'svg') {
            const drawing = plainSvg(bytes);
            if (!drawing) return null;
            bytes = drawing;
        }
        const path = `${prefix}${sniffed.ext}`;
        const id = path.replace('/', '-').replace(/\.[^.]+$/, '');
        const resource = { path, id, mediaType: sniffed.mediaType, bytes };
        ctx.resources.set(path, resource);
        return resource;
    })();
    cache.set(key, pending);
    return pending;
}

function recordResource(ctx: ConversionContext, index: number) {
    const prefix = `res/${pad5(index + 1)}.`;
    const load = () => ctx.mobi.loadResource(index);
    return cachedResource(ctx, index, ctx.recordResources, load, prefix);
}

function flowResource(ctx: ConversionContext, flowId: number, hint?: string) {
    const prefix = `res/flow-${pad5(flowId)}.`;
    const load = async () => {
        if (!ctx.book.loadFlow) throw new Error('kindle_unreadable');
        return await ctx.book.loadFlow(flowId);
    };
    return cachedResource(ctx, flowId, ctx.flowResources, load, prefix, hint);
}

async function flowCss(ctx: ConversionContext, flowId: number) {
    const existing = ctx.stylesheets.get(flowId);
    if (existing) return existing;
    const raw = ctx.book.loadFlow
        ? await Promise.resolve(ctx.book.loadFlow(flowId)).catch(() => null)
        : null;
    if (!raw) return null;
    const number = pad5(flowId);
    const stylesheet: StyleSheetFile = {
        path: `styles/flow-${number}.css`,
        id: `style-flow-${number}`,
        text: ctx.mobi.decode(new Uint8Array(raw)),
    };
    ctx.stylesheets.set(flowId, stylesheet);
    stylesheet.text = await rewriteCss(ctx, stylesheet.text, 'styles');
    return stylesheet;
}

function parseKindleResourceUri(value: string) {
    const m = /kindle:(embed|flow):([0-9A-Za-z]+)(?:\?mime=([^"')\s]+))?/i.exec(value.trim());
    const id = parseInt(m?.[2] ?? '', 32);
    if (!m || !Number.isFinite(id)) return null;
    return { kind: m[1]?.toLowerCase() === 'flow' ? 'flow' : 'embed', id, mediaType: m[3] };
}

export function isRemoteOrData(value: string) {
    const v = value
        .trim()
        .replace(/[\u0000-\u0020]+/g, '')
        .replace(/\\/g, '/');
    return !v.startsWith('#') && (v.startsWith('//') || /^[a-z][a-z0-9+.-]*:/i.test(v));
}

export async function resolveResourceUrl(
    ctx: ConversionContext,
    value: string,
    directory: 'styles' | 'text',
    cssContext: boolean,
) {
    const trimmed = value.trim();
    const parsed = parseKindleResourceUri(trimmed);
    if (!parsed) return /^(?:#|\.\.\/(?:res|styles)\/)/.test(trimmed) ? trimmed : null;
    if (parsed.kind === 'embed') {
        return hrefFrom(await recordResource(ctx, parsed.id - 1), directory);
    }
    const isCss = parsed.mediaType?.toLowerCase().split(';')[0]?.trim() === 'text/css';
    if (isCss) return hrefFrom(await flowCss(ctx, parsed.id), directory);
    if (cssContext && !parsed.mediaType) {
        const stylesheet = await flowCss(ctx, parsed.id);
        if (stylesheet) return hrefFrom(stylesheet, directory);
    }
    return hrefFrom(await flowResource(ctx, parsed.id, parsed.mediaType), directory);
}

export async function resolveStylesheetUrl(ctx: ConversionContext, href: string) {
    const parsed = parseKindleResourceUri(href);
    if (parsed) {
        return hrefFrom(
            parsed.kind === 'flow'
                ? await flowCss(ctx, parsed.id)
                : await recordResource(ctx, parsed.id - 1),
            'text',
        );
    }
    if (!href.trim() || isRemoteOrData(href)) return null;
    return href.startsWith('../styles/') || href.startsWith('../res/') ? href : null;
}

export async function resolveRecordHref(ctx: ConversionContext, index: number) {
    return hrefFrom(await recordResource(ctx, index), 'text');
}

async function replaceAsync(
    text: string,
    pattern: RegExp,
    replacer: (m: RegExpExecArray) => Promise<string>,
) {
    const flags = pattern.flags.includes('g') ? pattern.flags : `${pattern.flags}g`;
    let result = '',
        cursor = 0;
    for (const match of text.matchAll(new RegExp(pattern.source, flags))) {
        result += text.slice(cursor, match.index) + (await replacer(match));
        cursor = match.index + match[0].length;
    }
    return result + text.slice(cursor);
}

export async function rewriteCss(
    ctx: ConversionContext,
    css: string,
    directory: 'styles' | 'text',
) {
    // The end of the file closes what is still open, so it counts as an end here too.
    const imports = /@import\s*(?:url\(\s*(['"]?)(.*?)\1\s*(?:\)|$)|(['"])(.*?)(?:\3|$))[^;]*;?/gi;
    const body = await replaceAsync(plainCss(css), imports, async (match) => {
        const parsed = parseKindleResourceUri(match[2] ?? match[4] ?? '');
        if (parsed?.kind !== 'flow') return '';
        const stylesheet = await flowCss(ctx, parsed.id);
        return stylesheet ? `@import url("${hrefFrom(stylesheet, directory)}");` : '';
    });
    const addresses = /url\(\s*(['"]?)(.*?)\1\s*(?:\)|$)/gi;
    const own = await replaceAsync(body, addresses, async (match) => {
        const value = (match[2] ?? '').trim();
        const resolved = value ? await resolveResourceUrl(ctx, value, directory, true) : null;
        return resolved ? `url("${resolved.replace(/"/g, '%22')}")` : 'none';
    });
    // image-set() takes an address without url().
    if (!/image-set\(/i.test(own)) return own;
    return own.replace(/(["'])(.*?)\1/g, (text, _, value: string) =>
        isRemoteOrData(value) ? '""' : text,
    );
}

export async function loadCover(ctx: ConversionContext) {
    const exth = ctx.mobi.headers.exth;
    if (!exth) return null;
    const valid = (n: number | undefined): n is number => typeof n === 'number' && n < 0xffffffff;
    const offset = valid(exth.coverOffset)
        ? exth.coverOffset
        : valid(exth.thumbnailOffset)
          ? exth.thumbnailOffset
          : typeof exth.coverURI === 'string'
            ? (parseKindleResourceUri(exth.coverURI)?.id ?? 0) - 1
            : -1;
    if (offset < 0) return null;
    const resource = await recordResource(ctx, offset);
    return resource?.mediaType.startsWith('image/') ? resource.path : null;
}
