/**
 * The reader's styled status over a skeleton page. The status text is
 * visible here (it may carry a percentage), so it is the live region itself.
 *
 * The application entry shows this while the reader's code loads, so it
 * imports nothing: the shared skeleton set stays out of the entry bundle.
 */
export const ReaderLoading = ({
    status,
    overlay = false,
}: {
    status: string;
    overlay?: boolean;
}) => (
    <div
        className={`${overlay ? 'absolute inset-0 z-10' : 'relative h-full min-h-[360px]'} flex w-full items-start justify-center overflow-hidden fl-bg-sunken p-4 sm:p-8`}
    >
        <div
            aria-hidden="true"
            className="w-full max-w-2xl space-y-3 rounded fl-bg-surface p-8 shadow-sm sm:p-12"
            style={{ aspectRatio: '1 / 1.3' }}
        >
            <span className="fl-skeleton mb-8 h-6 w-1/2" />
            {Array.from({ length: 9 }, (_, index) => (
                <span
                    key={index}
                    className={`fl-skeleton ${index % 4 === 3 ? 'w-2/3' : 'w-full'}`}
                />
            ))}
        </div>
        <div className="absolute inset-x-0 top-1/3 flex justify-center px-4">
            <p role="status" className="fl-loading-pill">
                {status}
            </p>
        </div>
    </div>
);
