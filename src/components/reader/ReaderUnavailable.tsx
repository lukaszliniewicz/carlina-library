import { __ } from '@wordpress/i18n';
import Icon from '../Icon';
import { getLoginUrl } from '../../utils/libraryAccess';

interface ReaderUnavailableProps {
    message: string;
    /** What could not be opened, when it is not something to read. */
    heading?: string;
    /** A signed-out visitor is offered the login first: most refusals end there. */
    isSignedIn: boolean;
    onRetry: () => void;
    onBack: () => void;
}

const action =
    'inline-flex min-h-[44px] items-center justify-center rounded-md px-5 text-sm font-bold';
const secondary = `${action} border fl-border-control-border fl-bg-surface fl-text-text hover:fl-bg-sunken`;

/** The reader could not open: say why in the app's own colours, light or dark. */
export function ReaderUnavailable({
    message,
    heading = __('Unable to open reader', 'free-library'),
    isSignedIn,
    onRetry,
    onBack,
}: ReaderUnavailableProps) {
    const loginUrl = isSignedIn
        ? ''
        : getLoginUrl(window.freeLibrarySettings?.login_url, window.location.href);
    return (
        <div className="flex h-full min-h-[360px] w-full items-center justify-center fl-bg-canvas p-4 sm:p-8">
            <section className="w-full max-w-md rounded-xl border fl-border-border fl-bg-surface p-6 text-center shadow-sm sm:p-8">
                <Icon name={loginUrl ? 'lock' : 'warning'} className="text-3xl fl-text-muted" />
                {/* Only the words are announced; the buttons stay ordinary controls. */}
                <div role="alert">
                    <h1 className="mt-3 text-xl font-bold leading-snug fl-text-text">{heading}</h1>
                    <p className="mx-auto mt-2 max-w-sm fl-text-muted">{message}</p>
                </div>
                <div className="mt-6 flex flex-wrap justify-center gap-2.5">
                    {loginUrl ? (
                        <a
                            href={loginUrl}
                            className={`${action} fl-bg-action fl-text-on-action hover:fl-bg-action-hover`}
                        >
                            {__('Log in', 'free-library')}
                        </a>
                    ) : null}
                    <button
                        type="button"
                        onClick={onRetry}
                        className={
                            loginUrl
                                ? secondary
                                : `${action} fl-bg-action fl-text-on-action hover:fl-bg-action-hover`
                        }
                    >
                        {__('Try again', 'free-library')}
                    </button>
                    <button type="button" onClick={onBack} className={secondary}>
                        {__('Go back', 'free-library')}
                    </button>
                </div>
            </section>
        </div>
    );
}
