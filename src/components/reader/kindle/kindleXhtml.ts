export const XHTML_NS = 'http://www.w3.org/1999/xhtml';
export const EPUB_NS = 'http://www.idpf.org/2007/ops';
const XLINK_NS = 'http://www.w3.org/1999/xlink';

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

/** A name that XML takes without a prefix. The HTML parser lets others pass, such as `o:p` from Word. */
const PLAIN_NAME = /^[A-Za-z_][\w.-]*$/;

/** The attributes that may be written, with a prefix only where the page declares it. */
function attributesOf(element: Element): [name: string, value: string][] {
    return Array.from(element.attributes).flatMap(({ name, namespaceURI, value }) => {
        if (name === 'xmlns' || name.startsWith('xmlns:')) return [];
        if (PLAIN_NAME.test(name)) return [[name, value]];
        const [written, local = ''] = name.split(':');
        const prefix =
            namespaceURI === EPUB_NS ? 'epub' : namespaceURI === XLINK_NS ? 'xlink' : written;
        return /^(?:epub|xlink|xml)$/.test(prefix ?? '') && PLAIN_NAME.test(local)
            ? [[`${prefix}:${local}`, value]]
            : [];
    });
}

// XMLSerializer varies between engines and adds namespace declarations; this keeps the bytes stable.
export function serializeNode(node: Node, parentNamespace: string = XHTML_NS): string {
    if (node.nodeType === 3 || node.nodeType === 4) return escapeText(node.nodeValue ?? '');
    if (node.nodeType !== 1) return '';
    const element = node as Element;
    const tag = element.localName;
    if (!tag) return '';
    const namespace = element.namespaceURI ?? parentNamespace;
    const children = (within: string) =>
        Array.from(element.childNodes, (child) => serializeNode(child, within)).join('');
    if (!PLAIN_NAME.test(tag)) return children(parentNamespace);
    let extra =
        namespace && namespace !== parentNamespace ? ` xmlns="${escapeAttribute(namespace)}"` : '';
    const own = attributesOf(element);
    if (own.some(([name]) => name.startsWith('xlink:'))) extra += ` xmlns:xlink="${XLINK_NS}"`;
    const attributes = writeAttributes(own);
    if (VOID_ELEMENTS.has(tag) && namespace === XHTML_NS) return `<${tag}${extra}${attributes} />`;
    return `<${tag}${extra}${attributes}>${children(namespace)}</${tag}>`;
}

const writeAttributes = (attributes: readonly [string, string][]) =>
    attributes.map(([name, value]) => ` ${name}="${escapeAttribute(value)}"`).join('');

/** The attributes of the body, whose tag the page's frame writes. */
export function serializeAttributes(element: Element) {
    return writeAttributes(attributesOf(element).filter(([name]) => !name.startsWith('xlink:')));
}

function cleanXml(value: string) {
    return value.replace(/[\u0000-\u0008\u000b\u000c\u000e-\u001f\ufffe\uffff]/g, '');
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
