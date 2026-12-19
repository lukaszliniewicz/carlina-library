/** Decode ordinary metadata entities once, without parsing or executing HTML. */
export const decodeCitationEntities = (value: unknown): string =>
    String(value ?? '').replace(
        /&(#x[\da-f]+|#\d+|amp|lt|gt|quot|apos|nbsp);/gi,
        (entity, key: string) => {
            const named: Record<string, string> = {
                amp: '&',
                lt: '<',
                gt: '>',
                quot: '"',
                apos: "'",
                nbsp: ' ',
            };
            if (!key.startsWith('#')) return named[key.toLowerCase()] || entity;
            const code =
                key.charAt(1).toLowerCase() === 'x'
                    ? parseInt(key.slice(2), 16)
                    : parseInt(key.slice(1), 10);
            return code > 0 && code <= 0x10ffff && !(code >= 0xd800 && code <= 0xdfff)
                ? String.fromCodePoint(code)
                : entity;
        },
    );

/** Generated citation HTML contains only escaped text and emphasis elements. */
export const citationHtmlToText = (html: string): string =>
    decodeCitationEntities(String(html || '').replace(/<\/?em>/gi, ''));
