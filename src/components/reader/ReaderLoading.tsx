/**
 * The reader's status while a book opens, alone on the empty page. The text is
 * visible (it may carry a percentage), so it is the live region itself.
 *
 * The server prints the same before the application runs
 * (free-library-boot-reader.css), and the application entry shows it while the
 * reader's code loads, so this imports nothing.
 */
export const ReaderLoading = ({
    status,
    overlay = false,
}: {
    status: string;
    /** Over the book's surface, in the colour its pages will have. */
    overlay?: boolean;
}) => (
    <div
        className={`${overlay ? 'absolute inset-0 z-10 bg-inherit' : 'h-full min-h-[360px] fl-bg-canvas'} flex w-full items-center justify-center p-4`}
    >
        <p role="status" className="fl-loading-pill">
            {status}
        </p>
    </div>
);
