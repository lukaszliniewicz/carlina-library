/** The microphone in the bar of a note, and the line below it that says what is going on. */
import { useId, useRef, type RefObject } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import Icon from '../components/Icon';
import { BY_SERVER, speechLanguages, type SpeechWays } from './speechOffer';
import type { SpokenProblem, SpokenStep } from './useSpokenNote';

const megabytes = (bytes: number) => Math.max(1, Math.round(bytes / 1000000));

const clock = (seconds: number) =>
    `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;

const problemText = (problem: SpokenProblem): string => {
    switch (problem) {
        case 'not-allowed':
            return __(
                'This page may not use the microphone. You can allow it in the settings of your browser.',
                'free-library',
            );
        case 'no-microphone':
            return __(
                'No microphone could be used. Is one connected, and is no other program using it?',
                'free-library',
            );
        case 'elsewhere':
            return __('Another note is being spoken. Finish that one first.', 'free-library');
        case 'unreachable':
            return __(
                'The language pack could not be loaded. Check your connection and try again.',
                'free-library',
            );
        case 'forbidden':
            return __(
                'The settings of this website do not allow speech to be written down.',
                'free-library',
            );
        case 'cut-short':
            return __(
                'Writing broke off. What was understood until then is in your note.',
                'free-library',
            );
        case 'nothing':
            return __(
                'Nothing was understood. Is the right language chosen, and the microphone on?',
                'free-library',
            );
        case 'nothing-heard':
            return __('Nothing was understood. Is the microphone on?', 'free-library');
        case 'server':
            return __(
                'The server could not write it down. What you said is still here.',
                'free-library',
            );
        case 'server-busy':
            return __(
                'The server has too much to do just now. What you said is still here: try again in a moment.',
                'free-library',
            );
        case 'server-spent':
            return __(
                'The server writes down no more for you today. What you said is still here, until you leave the page.',
                'free-library',
            );
        default:
            return __('That did not work. Please try again.', 'free-library');
    }
};

const small =
    'inline-flex min-h-8 items-center justify-center rounded-lg px-3 text-xs font-semibold pointer-coarse:min-h-11';

export function VoiceNoteButton({
    ways,
    step,
    language,
    disabled,
    buttonRef,
    onLanguage,
    onPress,
}: {
    ways: SpeechWays;
    step: SpokenStep;
    language: string;
    disabled: boolean;
    buttonRef: RefObject<HTMLButtonElement>;
    onLanguage: (language: string) => void;
    onPress: () => void;
}) {
    const id = useId();
    const listening = step.is === 'listening';
    const languages = speechLanguages(ways);
    const languageRef = useRef<HTMLSelectElement>(null);
    // Not `disabled` while it waits: the focus would be lost, and with it the way to Stop.
    const waits = !['quiet', 'asking', 'agreeing', 'listening'].includes(step.is);
    let label: string = __('Speak your note', 'free-library');
    if (listening) label = __('Stop, and write it down', 'free-library');
    else if (language === BY_SERVER && ways.server)
        label = sprintf(
            /* translators: %s: address of a server, such as speech.example.org. */
            __('Speak your note, and have %s write it down', 'free-library'),
            ways.server.host,
        );
    return (
        <span className="ml-auto flex min-w-0 items-center gap-1">
            {languages.length > 1 && !listening && (
                <>
                    <label htmlFor={`${id}-language`} className="sr-only">
                        {__('Language you speak', 'free-library')}
                    </label>
                    <span className="relative min-w-0 max-w-28 pointer-coarse:max-w-[6.25rem]">
                        <select
                            ref={languageRef}
                            id={`${id}-language`}
                            value={language}
                            disabled={disabled || step.is !== 'quiet'}
                            onChange={(event) => onLanguage(event.target.value)}
                            className="h-7 w-full min-w-0 truncate rounded border-0 bg-transparent py-0 pl-1.5 pr-6 text-xs fl-text-muted hover:fl-bg-surface hover:fl-text-text pointer-coarse:h-11 pointer-coarse:text-base"
                        >
                            {languages.map(({ code, name }) => (
                                <option key={code} value={code}>
                                    {name}
                                </option>
                            ))}
                        </select>
                        <Icon
                            name="arrow-down-alt2"
                            className="pointer-events-none absolute right-1.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 fl-text-muted"
                        />
                    </span>
                </>
            )}
            {listening && (
                <span role="timer" className="px-1 text-xs tabular-nums fl-text-text">
                    {clock(step.seconds)} / {clock(step.most)}
                </span>
            )}
            <button
                ref={buttonRef}
                type="button"
                onMouseDown={(event) => event.preventDefault()}
                onClick={(event) => {
                    if (waits) return;
                    // The choice of language goes while somebody speaks, and the focus with it.
                    if (languageRef.current?.matches(':focus')) event.currentTarget.focus();
                    onPress();
                }}
                disabled={disabled}
                aria-disabled={waits}
                title={label}
                aria-label={label}
                className={`inline-flex h-7 min-w-7 shrink-0 items-center justify-center rounded px-1.5 disabled:opacity-40 aria-disabled:opacity-40 pointer-coarse:h-11 pointer-coarse:min-w-11 ${
                    listening
                        ? 'fl-bg-action fl-text-on-action hover:fl-bg-action-hover'
                        : 'fl-text-muted hover:fl-bg-surface hover:fl-text-text'
                }`}
            >
                {listening ? (
                    <span
                        aria-hidden="true"
                        className="h-2.5 w-2.5 rounded-[2px] bg-current pointer-coarse:h-3.5 pointer-coarse:w-3.5"
                    />
                ) : (
                    <Icon
                        name="microphone"
                        className="h-3.5 w-3.5 pointer-coarse:h-5 pointer-coarse:w-5"
                    />
                )}
            </button>
        </span>
    );
}

/** Nothing while nobody speaks and nothing went wrong. */
export function VoiceNoteLine({
    step,
    onLoad,
    onAgree,
    onSendAgain,
    onCancel,
}: {
    step: SpokenStep;
    onLoad: () => void;
    onAgree: () => void;
    onSendAgain: () => void;
    onCancel: () => void;
}) {
    const plain = (text: string) => <p className="m-0 min-w-0 flex-1">{text}</p>;
    const notNow = (label: string) => (
        <button
            type="button"
            onClick={onCancel}
            className={`${small} border fl-border-control-border fl-text-text hover:fl-bg-selection`}
        >
            {label}
        </button>
    );
    const goOn = (label: string, onPress: () => void) => (
        <button
            type="button"
            onClick={onPress}
            className={`${small} fl-bg-action fl-text-on-action hover:fl-bg-action-hover`}
        >
            {label}
        </button>
    );
    let content: JSX.Element | null = null;
    if (step.is === 'asking')
        content = (
            <>
                <p className="m-0 w-full">
                    {sprintf(
                        /* translators: %d: size in megabytes. */
                        __(
                            'To write down what you say, this device loads %d MB once and keeps them. What you say stays on your device.',
                            'free-library',
                        ),
                        megabytes(step.bytes),
                    )}
                </p>
                <span className="ml-auto flex gap-2">
                    {notNow(__('Not now', 'free-library'))}
                    {goOn(__('Load', 'free-library'), onLoad)}
                </span>
            </>
        );
    else if (step.is === 'agreeing')
        content = (
            <>
                <p className="m-0 w-full">
                    {sprintf(
                        /* translators: %s: address of a server, such as speech.example.org. */
                        __(
                            'What you say is sent to %s, which writes it down. This library keeps no recording, but whoever runs that server may keep one.',
                            'free-library',
                        ),
                        step.host,
                    )}
                </p>
                <span className="ml-auto flex gap-2">
                    {notNow(__('Not now', 'free-library'))}
                    {goOn(__('Agree and speak', 'free-library'), onAgree)}
                </span>
            </>
        );
    else if (step.is === 'unsent')
        content = (
            <>
                <p className="m-0 w-full">
                    {step.server
                        ? sprintf(
                              /* translators: %s: address of a server, such as speech.example.org. */
                              __(
                                  'The server has changed since you opened this page, so what you said has not been sent. It would go to %s now. This library keeps no recording, but whoever runs that server may keep one.',
                                  'free-library',
                              ),
                              step.server.host,
                          )
                        : problemText(step.problem)}
                    {step.reminded && (
                        <strong className="mt-1 block fl-text-text">
                            {__(
                                'Send this note or throw it away first, then go on.',
                                'free-library',
                            )}
                        </strong>
                    )}
                </p>
                <span className="ml-auto flex gap-2">
                    {notNow(__('Throw it away', 'free-library'))}
                    {goOn(
                        step.server
                            ? __('Agree and send', 'free-library')
                            : __('Try again', 'free-library'),
                        onSendAgain,
                    )}
                </span>
            </>
        );
    else if (step.is === 'loading')
        content = (
            <>
                <progress
                    className="h-1.5 min-w-24 flex-1"
                    max={1}
                    value={step.part}
                    aria-label={__('Loading the language', 'free-library')}
                />
                {/* The bar beside it says the same to a screen reader, when it is asked. */}
                <span aria-hidden="true" className="tabular-nums">
                    {Math.round(step.part * 100)} %
                </span>
                {notNow(__('Cancel', 'free-library'))}
            </>
        );
    else if (step.is === 'waiting' && step.browser)
        content = plain(
            __('Your browser may ask whether you allow the microphone.', 'free-library'),
        );
    else if (step.is === 'listening')
        content = plain(
            step.reminded
                ? __('This note is still listening. Stop it first, then go on.', 'free-library')
                : __('Speak now. Press the button again when you are done.', 'free-library'),
        );
    else if (step.is === 'writing') content = plain(__('Writing it down…', 'free-library'));
    else if (step.is === 'quiet' && step.problem) content = plain(problemText(step.problem));
    else if (step.is === 'quiet' && step.ready)
        content = plain(__('Ready. Press the microphone and speak.', 'free-library'));
    return (
        <div role="status">
            {content && (
                <div className="flex flex-wrap items-center gap-2 border-b fl-border-border px-3 py-2 text-xs leading-5 fl-text-muted">
                    {content}
                </div>
            )}
        </div>
    );
}
