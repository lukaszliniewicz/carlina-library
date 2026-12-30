// What a book brings along, with nothing left in it that runs or that fetches from elsewhere.
import { serializeNode } from './kindleXhtml';

export const FORBIDDEN = new Set(
    'script iframe object embed frame frameset applet base'.split(' '),
);

/** Whether an attribute's value would run as a program. */
export const isScriptUrl = (value: string) =>
    /^(?:javascript|vbscript):/i.test(value.replace(/[\u0000-\u0020]+/g, ''));

/** CSS without comments and with its letters written as letters, so that no address hides from a pattern. */
export function plainCss(css: string) {
    return css
        .replace(
            /("(?:\\[\s\S]|[^"\\\n])*"|'(?:\\[\s\S]|[^'\\\n])*')|\/\*[\s\S]*?(?:\*\/|$)/g,
            (_, text?: string) => text ?? ' ',
        )
        .replace(
            /\\(?:([0-9a-f]{1,6})(?:\r\n|\s)?|([\s\S]))/gi,
            (whole, hex?: string, sign?: string) => {
                const code = hex ? parseInt(hex, 16) : 0;
                const plain = sign ?? (code < 128 ? String.fromCharCode(code) : '');
                if (/^[a-z-]$/i.test(plain)) return plain;
                // The space ends the number, whatever letter stands behind it now.
                return hex ? `\\${hex} ` : whole;
            },
        );
}

/**
 * CSS in which every image-set() is empty. It takes addresses as plain strings, also from a variable that is set
 * elsewhere; no Kindle reads it, and a browser then uses the picture that the book names beside it.
 */
export function withoutImageSets(css: string) {
    let result = '';
    let from = 0;
    let depth = 0;
    const parts = /"(?:\\[\s\S]|[^"\\\n])*"?|'(?:\\[\s\S]|[^'\\\n])*'?|image-set\(|[()]/gi;
    for (const { 0: part, index } of css.matchAll(parts)) {
        if (!depth && part.length > 1 && part.endsWith('(')) {
            result += css.slice(from, index + part.length);
            depth = 1;
        } else if (depth && part.endsWith('(')) {
            depth += 1;
        } else if (depth && part === ')') {
            depth -= 1;
            from = index;
        }
    }
    return depth ? `${result})` : result + css.slice(from);
}

function svgText(bytes: Uint8Array) {
    const [first, second] = bytes;
    const start = new TextDecoder('latin1').decode(bytes.subarray(0, 200));
    const encoding =
        first === 0xfe || first === 0
            ? 'utf-16be'
            : first === 0xff || second === 0
              ? 'utf-16le'
              : (/^[^<]{0,3}<\?xml[^>]*?\sencoding\s*=\s*["']([\w-]+)/.exec(start)?.[1] ?? 'utf-8');
    return new TextDecoder(encoding).decode(bytes);
}

/** A drawing that only draws. Opened on its own it would otherwise run like a page of the library. */
export function plainSvg(bytes: Uint8Array): Uint8Array | null {
    try {
        const doc = new DOMParser().parseFromString(svgText(bytes), 'image/svg+xml');
        const root = doc.documentElement;
        if (root.localName !== 'svg' || doc.querySelector('parsererror')) return null;
        for (const element of [root, ...Array.from(root.querySelectorAll('*'))]) {
            const tag = element.localName.toLowerCase();
            if (
                FORBIDDEN.has(tag) ||
                tag === 'foreignobject' ||
                /href/i.test(element.getAttribute('attributeName') ?? '')
            ) {
                element.remove();
                continue;
            }
            for (const { name, value } of Array.from(element.attributes)) {
                const link = tag === 'a' && /(?:^|:)href$/i.test(name);
                if (/^on/i.test(name) || link || isScriptUrl(value)) element.removeAttribute(name);
            }
        }
        return new TextEncoder().encode(serializeNode(root, ''));
    } catch {
        return null;
    }
}
