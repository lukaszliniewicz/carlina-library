export interface MobiPalmdocHeader {
    compression: number;
    numTextRecords: number;
    recordSize: number;
    encryption: number;
}

export interface MobiExthFields {
    coverOffset?: number;
    thumbnailOffset?: number;
    coverURI?: string;
    pageProgressionDirection?: string;
    boundary?: number;
    [key: string]: unknown;
}

export interface MobiBookHeaders {
    palmdoc: MobiPalmdocHeader;
    mobi: {
        version: number;
        encoding: number;
        resourceStart: number;
        indx: number;
        language?: string;
    };
    exth?: MobiExthFields | null;
}

export interface MobiSection {
    id?: number;
    size?: number;
    linear?: string;
    createDocument?: () => Promise<Document>;
}

export interface MobiTocItem {
    label?: string;
    href?: string;
    subitems?: MobiTocItem[];
}

export interface MobiLandmark {
    label?: string;
    type?: string[];
    href?: string;
}

export interface MobiMetadata {
    title?: string;
    author?: string[];
    language?: string | string[];
}

export interface MobiRendition {
    layout?: string;
    viewport?: {
        width?: string;
        height?: string;
    };
}

export interface MobiLocation {
    index: number;
    anchor: (doc: Document) => Element | null;
}

export interface MobiBook {
    sections: MobiSection[];
    metadata: MobiMetadata;
    toc?: MobiTocItem[];
    landmarks?: MobiLandmark[];
    dir?: string;
    rendition?: MobiRendition;
    resolveHref: (
        href: string,
    ) => Promise<MobiLocation | undefined> | MobiLocation | undefined;
    loadFlow?: (index: number) => Promise<Uint8Array> | Uint8Array;
}

export class MOBI {
    constructor(options: { unzlib: (data: Uint8Array) => Promise<Uint8Array> });
    headers: MobiBookHeaders;
    pdb: { numRecords: number };
    open(file: Blob): Promise<MobiBook>;
    loadResource(index: number): Promise<ArrayBuffer | Uint8Array>;
    decode(data: Uint8Array): string;
}
