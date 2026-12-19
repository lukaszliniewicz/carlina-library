import { pdfjs } from 'react-pdf';
import 'react-pdf/dist/Page/AnnotationLayer.css';
import 'react-pdf/dist/Page/TextLayer.css';
export { Document, Page } from 'react-pdf';
// pdf.js accepts a range transport only as an instance of its own class.
export const PdfDataRangeTransport = pdfjs.PDFDataRangeTransport;
pdfjs.GlobalWorkerOptions.workerSrc = new URL(
    'pdfjs-dist/build/pdf.worker.min.mjs',
    import.meta.url,
).toString();
