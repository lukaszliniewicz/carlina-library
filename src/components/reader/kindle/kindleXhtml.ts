export const XHTML_NS = 'http://www.w3.org/1999/xhtml';
export const EPUB_NS = 'http://www.idpf.org/2007/ops';

const VOID_ELEMENTS = new Set(
    'area base br col embed hr img input link meta param source track wbr'.split(' '),
);
const ENTITIES: Record<string, string> = {
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    '\t': '&#9;',
    '\n': '&#10;',
    '\r': '&#13;',
};

// XMLSerializer varies between engines and adds namespace declarations; this keeps the bytes stable.
export function serializeNode(node: Node, parentNamespace: string = XHTML_NS) {
    if (node.nodeType === 3 || node.nodeType === 4) return escapeText(node.nodeValue ?? '');
    if (node.nodeType !== 1) return '';
    const element = node as Element;
    const tag = element.localName;
    if (!tag) return '';
    const namespace = element.namespaceURI ?? parentNamespace;
    let extra =
        namespace && namespace !== parentNamespace ? ` xmlns="${escapeAttribute(namespace)}"` : '';
    if (Array.from(element.attributes).some((attribute) => attribute.name.startsWith('xlink:'))) {
        extra += ' xmlns:xlink="http://www.w3.org/1999/xlink"';
    }
    const attributes = serializeAttributes(element);
    if (VOID_ELEMENTS.has(tag) && namespace === XHTML_NS) return `<${tag}${extra}${attributes} />`;
    let inner = '';
    for (const child of Array.from(element.childNodes)) inner += serializeNode(child, namespace);
    return `<${tag}${extra}${attributes}>${inner}</${tag}>`;
}

export function serializeAttributes(element: Element) {
    return Array.from(element.attributes)
        .filter((a) => a.name !== 'xmlns' && !a.name.startsWith('xmlns:'))
        .map((a) => ` ${a.name}="${escapeAttribute(a.value)}"`)
        .join('');
}

function cleanXml(value: string) {
    return value.replace(/[\u0000-\u0008\u000b\u000c\u000e-\u001f]/g, '');
}

export function escapeAttribute(value: string) {
    return cleanXml(value).replace(/[&<>"\t\n\r]/g, (char) => ENTITIES[char] ?? char);
}

export function escapeText(value: string) {
    return cleanXml(value).replace(/[&<>]/g, (char) => ENTITIES[char] ?? char);
}

export function collapseWhitespace(value: string) {
    return value.replace(/\s+/g, ' ').trim();
}

export function pad5(value: number) {
    return String(value).padStart(5, '0');
}
