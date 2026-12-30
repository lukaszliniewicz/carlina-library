// Stands in for react-pdf's <Document> for a DjVu file. It reads the bytes
// through the reader's source, opens them in one worker and provides the
// react-pdf document context.
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import type { ReactNode } from 'react';
import type { PDFDocumentProxy } from 'pdfjs-dist';
import DocumentContext from 'react-pdf/dist/DocumentContext.js';
import LinkService from 'react-pdf/dist/LinkService.js';
import type { ReaderPdfFile } from '../useReaderPdfFile';
import { openDjvu, type DjvuDocumentProxy, type DjvuWorkerLike } from './djvuDocument';
import { readDjvuFile, wasReported, type LoadProgress } from './djvuSource';

interface Props {
    file?: ReaderPdfFile | null;
    options?: unknown;
    noData?: ReactNode;
    loading?: ReactNode;
    error?: ReactNode;
    className?: string;
    onLoadProgress?: (progress: LoadProgress) => void;
    onLoadSuccess?: (pdf: PDFDocumentProxy) => void;
    onLoadError?: (error: Error) => void;
    onSourceError?: (error: Error) => void;
    onItemClick?: (args: { pageIndex: number; pageNumber: number; dest?: unknown }) => void;
    children?: ReactNode;
}

interface Handlers {
    onLoadProgress?: ((progress: LoadProgress) => void) | undefined;
    onLoadSuccess?: ((pdf: PDFDocumentProxy) => void) | undefined;
    onLoadError?: ((error: Error) => void) | undefined;
    onSourceError?: ((error: Error) => void) | undefined;
    onItemClick?:
        ((args: { pageIndex: number; pageNumber: number; dest?: unknown }) => void) | undefined;
}

interface HandlersRef {
    current: Handlers;
}

const makeWorker = (): DjvuWorkerLike =>
    new Worker(new URL('./djvu.worker', import.meta.url)) as unknown as DjvuWorkerLike;

const asError = (value: unknown) => (value instanceof Error ? value : new Error(String(value)));

const openBook = async (
    file: ReaderPdfFile,
    signal: AbortSignal,
    handlers: Handlers,
    cancelled: () => boolean,
    onFailed: () => void,
): Promise<DjvuDocumentProxy | null> => {
    let bytes: Uint8Array;
    try {
        bytes = await readDjvuFile(file, signal, (progress) => {
            if (!cancelled()) handlers.onLoadProgress?.(progress);
        });
    } catch (value) {
        if (!cancelled() && !signal.aborted) {
            onFailed();
            if (!wasReported(value))
                (handlers.onSourceError ?? handlers.onLoadError)?.(asError(value));
        }
        return null;
    }
    if (cancelled()) return null;
    try {
        const document = await openDjvu(makeWorker(), bytes, { signal });
        if (cancelled()) {
            await document.destroy();
            return null;
        }
        return document;
    } catch (value) {
        if (!cancelled() && !signal.aborted) {
            onFailed();
            handlers.onLoadError?.(asError(value));
        }
        return null;
    }
};

const useLoadedDocument = (file: ReaderPdfFile | null | undefined, handlers: HandlersRef) => {
    const [pdf, setPdf] = useState<DjvuDocumentProxy | null>(null);
    const [failed, setFailed] = useState(false);
    useEffect(() => {
        const controller = new AbortController();
        let cancelled = false;
        let current: DjvuDocumentProxy | null = null;
        setPdf(null);
        setFailed(false);
        if (!file) return;
        void openBook(
            file,
            controller.signal,
            handlers.current,
            () => cancelled,
            () => setFailed(true),
        ).then((document) => {
            if (!document) return;
            if (cancelled) {
                void document.destroy();
                return;
            }
            current = document;
            setPdf(document);
            handlers.current.onLoadSuccess?.(document as unknown as PDFDocumentProxy);
        });
        return () => {
            cancelled = true;
            controller.abort();
            if (current) void current.destroy();
        };
    }, [file, handlers]);
    return { pdf, failed };
};

const useDocumentContext = (pdf: DjvuDocumentProxy | null, handlers: HandlersRef) =>
    useMemo(() => {
        if (!pdf) return null;
        const proxy = pdf as unknown as PDFDocumentProxy;
        const linkService = new LinkService();
        linkService.setDocument(proxy);
        return {
            linkService,
            onItemClick: (args: { dest?: unknown; pageIndex: number; pageNumber: number }) =>
                handlers.current.onItemClick?.(args),
            pdf: proxy,
            registerPage: () => undefined,
            unregisterPage: () => undefined,
            renderMode: 'canvas' as const,
            rotate: null,
            scale: 1,
        };
    }, [handlers, pdf]);

export default function DjvuDocument({
    file,
    noData,
    loading,
    error,
    className,
    onLoadProgress,
    onLoadSuccess,
    onLoadError,
    onSourceError,
    onItemClick,
    children,
}: Props) {
    const handlers = useRef<Handlers>({
        onLoadProgress,
        onLoadSuccess,
        onLoadError,
        onSourceError,
        onItemClick,
    });
    handlers.current = { onLoadProgress, onLoadSuccess, onLoadError, onSourceError, onItemClick };
    const { pdf, failed } = useLoadedDocument(file, handlers);
    const contextValue = useDocumentContext(pdf, handlers);
    const rootClassName = ['react-pdf__Document', className].filter(Boolean).join(' ');
    const content = !file ? noData : failed ? error : pdf && contextValue ? children : loading;
    return (
        <div className={rootClassName}>
            {pdf && contextValue ? (
                <DocumentContext.Provider value={contextValue}>{content}</DocumentContext.Provider>
            ) : (
                content
            )}
        </div>
    );
}
