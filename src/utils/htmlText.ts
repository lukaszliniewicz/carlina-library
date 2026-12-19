/**
 * Read member-written HTML as one line of plain text: entities decode, tags
 * disappear and block boundaries become spaces, so paragraphs do not run
 * together and tag names never leak into search or display text.
 */
export const htmlToPlainText = (html: string): string => {
    if (!html) return '';
    const body = new DOMParser().parseFromString(html, 'text/html').body;
    body.querySelectorAll('br').forEach((node) => node.replaceWith(' '));
    body.querySelectorAll(
        'p, div, li, h1, h2, h3, h4, h5, h6, blockquote, pre, tr, td, th',
    ).forEach((node) => node.append(' '));
    return (body.textContent || '').replace(/\s+/g, ' ').trim();
};
