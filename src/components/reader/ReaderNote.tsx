import { Fragment, useCallback, useContext, useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import Icon from '../Icon';
import { ReaderNoteDismissContext } from './ReaderNoteDismiss';
import { isApplePlatform } from '../../utils/platform';
import { rememberLanguage, speechHere, usualLanguage } from '../../speech/speechOffer';
import { useSpokenNote } from '../../speech/useSpokenNote';
import { VoiceNoteButton, VoiceNoteLine } from '../../speech/VoiceNote';
import ReaderNotePlainField from './ReaderNotePlainField';
import {
    loadReaderNoteField,
    readerNoteFieldNow,
    type ReaderNoteField,
    type ReaderNoteFieldHandle,
    type ReaderNoteFormat,
} from './readerNoteField';
import {
    isSameReaderNote,
    isSameReaderNoteList,
    readerNoteIndent,
    readReaderNote,
    type ReaderNoteLine,
    type ReaderNoteRun,
} from './readerNoteText';

interface ReaderNoteComposerProps {
    value: string;
    onChange: (value: string) => void;
    onSubmit: () => void;
    onCancel: () => void;
    isSaving?: boolean;
    isSubmitDisabled?: boolean;
    focusOnMount?: boolean;
    /** Take all the height there is, with the text in the middle and the buttons at the bottom. */
    fill?: boolean;
    placeholder?: string;
    ariaLabel?: string;
    submitLabel?: string;
    allowEmpty?: boolean;
    className?: string;
    /** The last saved text; cancelling with different text asks before discarding. */
    savedValue?: string;
}

interface ReaderNoteBlock {
    kind: ReaderNoteLine['kind'];
    lines: ReaderNoteLine[];
}

/** Lines of one kind that follow each other belong together. An empty line parts them. */
const toBlocks = (value: string): ReaderNoteBlock[] => {
    const blocks: ReaderNoteBlock[] = [];
    let current: ReaderNoteBlock | undefined;
    for (const line of readReaderNote(value)) {
        if (line.kind === 'text' && !line.runs.some((run) => run.text.trim())) {
            current = undefined;
            continue;
        }
        const last = current?.lines[current.lines.length - 1];
        const goesOn =
            line.kind === 'text' ? last?.kind === 'text' : isSameReaderNoteList(last, line);
        if (!current || !goesOn) {
            current = { kind: line.kind, lines: [] };
            blocks.push(current);
        }
        current.lines.push(line);
    }
    return blocks;
};

const renderRuns = (runs: ReaderNoteRun[]) =>
    runs.map((run, index) => {
        const text = run.italic ? <em>{run.text}</em> : run.text;
        return <Fragment key={index}>{run.bold ? <strong>{text}</strong> : text}</Fragment>;
    });

export const ReaderNoteContent = ({
    value,
    className = '',
}: {
    value: string;
    className?: string;
}) => (
    <div className={`break-words ${className}`.trim()}>
        {toBlocks(value).map(({ kind, lines }, blockIndex) => {
            if (kind === 'text')
                return (
                    <p key={blockIndex} className="my-1 first:mt-0 last:mb-0">
                        {lines.map((line, lineIndex) => (
                            <span key={lineIndex}>
                                {lineIndex > 0 && <br />}
                                {renderRuns(line.runs)}
                            </span>
                        ))}
                    </p>
                );
            const start = lines[0]?.number ?? 1;
            const ListTag = kind === 'bullet' ? 'ul' : 'ol';
            return (
                <ListTag
                    key={blockIndex}
                    {...(start === 1 ? {} : { start })}
                    className={`my-1 space-y-0.5 pl-5 ${kind === 'bullet' ? 'list-disc' : 'list-decimal'}`}
                >
                    {lines.map((line, lineIndex) => (
                        <li
                            key={lineIndex}
                            {...(line.indent
                                ? {
                                      style: {
                                          marginInlineStart: `${readerNoteIndent(line.indent)}ch`,
                                      },
                                  }
                                : {})}
                        >
                            {renderRuns(line.runs)}
                        </li>
                    ))}
                </ListTag>
            );
        })}
    </div>
);

/** Whether the focus is on something outside this form, here or in the page around the Library. */
const isFocusElsewhere = (form: HTMLFormElement | null | undefined): boolean => {
    const root = form?.getRootNode();
    if (!form || !(root instanceof Document || root instanceof ShadowRoot)) return false;
    const inPage = form.ownerDocument.activeElement;
    const active = root instanceof ShadowRoot && inPage === root.host ? root.activeElement : inPage;
    return !!active && active !== form.ownerDocument.body && !form.contains(active);
};

/** How long somebody waits for the field that shows bold words bold before the plain one takes its place. */
const FIELD_WAIT = 3000;

const useNoteField = () => {
    const [Field, setField] = useState<ReaderNoteField | null>(() => readerNoteFieldNow() ?? null);
    useEffect(() => {
        if (Field) return undefined;
        // Whichever comes first stays: nobody's text changes its field while they write.
        const take = (one: ReaderNoteField) =>
            setField((now: ReaderNoteField | null) => now ?? one);
        const plain = () => take(ReaderNotePlainField);
        const timer = window.setTimeout(plain, FIELD_WAIT);
        loadReaderNoteField().then(take, plain);
        return () => window.clearTimeout(timer);
    }, [Field]);
    return Field;
};

const FIELD =
    'fl-reader-note-input relative w-full overflow-y-auto whitespace-break-spaces break-words bg-transparent px-3 py-2 text-sm leading-6 fl-text-text outline-none pointer-coarse:text-base pointer-coarse:leading-6';

const ACTION =
    'inline-flex min-h-9 items-center justify-center whitespace-nowrap rounded-lg px-4 text-sm font-semibold disabled:cursor-not-allowed disabled:opacity-40 pointer-coarse:min-h-11';

export const ReaderNoteComposer = ({
    value,
    onChange,
    onSubmit,
    onCancel,
    isSaving = false,
    isSubmitDisabled = false,
    focusOnMount = false,
    fill = false,
    placeholder = __('Write a note…', 'free-library'),
    ariaLabel = __('Note', 'free-library'),
    submitLabel = __('Save note', 'free-library'),
    allowEmpty = false,
    className = '',
    savedValue,
}: ReaderNoteComposerProps) => {
    const formRef = useRef<HTMLFormElement>(null);
    const fieldRef = useRef<ReaderNoteFieldHandle>(null);
    const waitingRef = useRef<HTMLDivElement>(null);
    /** Whoever went on to a button while the field was on its way stays there. */
    const [wentOn, setWentOn] = useState(false);
    const Field = useNoteField();
    const [formats, setFormats] = useState<ReaderNoteFormat[]>([]);
    const discardButtonRef = useRef<HTMLButtonElement | null>(null);
    const initialValueRef = useRef(value);
    const savedText = savedValue ?? initialValueRef.current;
    const [confirmingDiscard, setConfirmingDiscard] = useState(false);
    const registerDismiss = useContext(ReaderNoteDismissContext);
    const pendingDismissRef = useRef<(() => void) | null>(null);

    // Whoever types before the field is there must not turn pages or set bookmarks with it.
    useEffect(() => {
        if (focusOnMount) waitingRef.current?.focus();
    }, [focusOnMount]);

    // The cursor brings only its own line into view. The buttons belong to it.
    useEffect(() => {
        if (!focusOnMount || !Field) return undefined;
        const frame = window.requestAnimationFrame(() =>
            formRef.current?.scrollIntoView?.({ block: 'nearest' }),
        );
        return () => window.cancelAnimationFrame(frame);
    }, [focusOnMount, Field]);

    useEffect(() => {
        if (confirmingDiscard) discardButtonRef.current?.focus();
    }, [confirmingDiscard]);

    const valueRef = useRef(value);
    valueRef.current = value;
    const [speech, setSpeech] = useState(speechHere);
    const [spokenLanguage, setSpokenLanguage] = useState(() =>
        speech ? usualLanguage(speech) : '',
    );
    const microphoneRef = useRef<HTMLButtonElement>(null);
    const spoken = useSpokenNote(speech, spokenLanguage, (text) => {
        // Before the field is there, what was said goes behind what is written.
        if (!fieldRef.current) {
            onChange(`${valueRef.current}${valueRef.current ? '\n' : ''}${text}`);
            return;
        }
        // Whoever went on to write somewhere else meanwhile stays there.
        const elsewhere = isFocusElsewhere(formRef.current);
        fieldRef.current.speak(text);
        if (!elsewhere) fieldRef.current.focus();
    });

    // The library named another server than this page knew: the button and the list name it as well.
    const otherServer = spoken.step.is === 'unsent' ? spoken.step.server : undefined;
    useEffect(() => {
        if (otherServer) setSpeech((now) => speechHere() ?? now);
    }, [otherServer]);

    /** A button in the line about speaking: it goes with the press, and the focus would go with it. */
    const fromLine = (action: () => unknown) => () => {
        microphoneRef.current?.focus();
        void action();
    };

    // What somebody is saying is as good as written.
    const isDirty = !isSameReaderNote(value, savedText) || spoken.busy;
    const stateRef = useRef({ isDirty, confirmingDiscard, isSaving });
    stateRef.current = { isDirty, confirmingDiscard, isSaving };

    // The enclosing popover/sheet routes its own Escape, outside press and
    // close controls through the editor, so a dirty note gets the same inline
    // prompt there instead of being discarded unseen.
    const requestDismiss = useCallback((proceed: () => void) => {
        const state = stateRef.current;
        if (state.isSaving || state.confirmingDiscard) return true;
        if (!state.isDirty) return false;
        pendingDismissRef.current = proceed;
        setConfirmingDiscard(true);
        return true;
    }, []);
    useEffect(() => {
        if (!registerDismiss) return undefined;
        return registerDismiss({ requestDismiss });
    }, [registerDismiss, requestDismiss]);

    const requestCancel = () => {
        if (isSaving) return;
        if (isDirty) {
            pendingDismissRef.current = null;
            setConfirmingDiscard(true);
            return;
        }
        onCancel();
    };
    const discardChanges = () => {
        const proceed = pendingDismissRef.current;
        pendingDismissRef.current = null;
        setConfirmingDiscard(false);
        spoken.cancel();
        onCancel();
        proceed?.();
    };
    const keepEditing = () => {
        pendingDismissRef.current = null;
        setConfirmingDiscard(false);
        // While the field is on its way, the box that waits for it stands in for it.
        (fieldRef.current ?? waitingRef.current)?.focus();
    };

    // The field tells at every key press; the buttons are drawn anew when something is different.
    const showFormats = useCallback((next: ReaderNoteFormat[]) => {
        setFormats((now) => (now.join() === next.join() ? now : next));
    }, []);

    const canSubmit =
        !isSaving && !isSubmitDisabled && !spoken.busy && (allowEmpty || !!value.trim());
    const submit = () => {
        if (!canSubmit) return;
        onSubmit();
    };

    const formatButtons: Array<{ format: ReaderNoteFormat; label: string; content: JSX.Element }> =
        [
            {
                format: 'bold',
                label: __('Bold', 'free-library'),
                content: <strong aria-hidden="true">B</strong>,
            },
            {
                format: 'italic',
                label: __('Italic', 'free-library'),
                content: <em aria-hidden="true">I</em>,
            },
            {
                format: 'bullet-list',
                label: __('Bulleted list', 'free-library'),
                content: (
                    <Icon
                        name="editor-ul"
                        className="h-3.5 w-3.5 pointer-coarse:h-5 pointer-coarse:w-5"
                    />
                ),
            },
            {
                format: 'numbered-list',
                label: __('Numbered list', 'free-library'),
                content: (
                    <Icon
                        name="editor-ol"
                        className="h-3.5 w-3.5 pointer-coarse:h-5 pointer-coarse:w-5"
                    />
                ),
            },
        ];

    const actions = `flex flex-wrap items-center gap-2 px-3 py-2 ${fill ? 'border-t fl-border-border' : ''}`;
    // On a phone the two buttons share the whole row, within reach of the thumb.
    const pair = fill ? 'flex w-full gap-2' : 'ml-auto flex shrink-0 gap-2';
    const wide = fill ? 'flex-1' : '';
    const fieldClass = `${FIELD} ${fill ? 'fl-reader-note-fill min-h-0 flex-1' : 'max-h-[min(24rem,45vh)] min-h-28 [field-sizing:content]'}`;

    return (
        <form
            ref={formRef}
            data-reader-note=""
            className={`scroll-my-3 overflow-hidden rounded-lg border fl-border-border fl-bg-surface shadow-sm ${fill ? 'flex min-h-0 flex-1 flex-col' : ''} ${className}`.trim()}
            onSubmit={(event) => {
                event.preventDefault();
                submit();
            }}
        >
            <div className="flex shrink-0 flex-wrap items-center gap-0.5 border-b fl-border-border fl-bg-sunken px-1 py-1">
                {Field !== ReaderNotePlainField &&
                    formatButtons.map((button) => {
                        const isOn = formats.includes(button.format);
                        return (
                            <button
                                key={button.format}
                                type="button"
                                disabled={!Field}
                                onMouseDown={(event) => event.preventDefault()}
                                onClick={() => fieldRef.current?.toggle(button.format)}
                                className={`inline-flex h-7 min-w-7 items-center justify-center rounded px-1.5 text-xs pointer-coarse:h-11 pointer-coarse:min-w-10 pointer-coarse:text-base ${isOn ? 'fl-bg-selection fl-text-text' : 'fl-text-muted hover:fl-bg-surface hover:fl-text-text'}`}
                                title={button.label}
                                aria-label={button.label}
                                aria-pressed={isOn}
                            >
                                {button.content}
                            </button>
                        );
                    })}
                {speech && (
                    <VoiceNoteButton
                        ways={speech}
                        step={spoken.step}
                        language={spokenLanguage}
                        disabled={isSaving}
                        buttonRef={microphoneRef}
                        onLanguage={(language) => {
                            setSpokenLanguage(language);
                            rememberLanguage(language);
                        }}
                        onPress={() => void spoken.press()}
                    />
                )}
            </div>
            {speech && (
                <VoiceNoteLine
                    step={spoken.step}
                    onLoad={fromLine(spoken.load)}
                    onAgree={fromLine(spoken.agree)}
                    onSendAgain={fromLine(spoken.sendAgain)}
                    onCancel={fromLine(spoken.cancel)}
                />
            )}
            {Field ? (
                <Field
                    ref={fieldRef}
                    value={value}
                    onChange={onChange}
                    onSubmit={submit}
                    onEscape={requestCancel}
                    onFormats={showFormats}
                    focusOnMount={focusOnMount && !wentOn}
                    placeholder={placeholder}
                    ariaLabel={ariaLabel}
                    className={fieldClass}
                />
            ) : (
                <div
                    ref={waitingRef}
                    // Already a text field for the keys of the reader, so that an arrow turns no page.
                    role="textbox"
                    tabIndex={-1}
                    aria-multiline="true"
                    aria-readonly="true"
                    aria-label={ariaLabel}
                    aria-busy="true"
                    onFocus={() => setWentOn(false)}
                    onBlur={(event) => setWentOn(!!event.relatedTarget)}
                    className={fieldClass}
                >
                    <ReaderNoteContent value={value} />
                </div>
            )}
            {confirmingDiscard ? (
                <div key="discard-confirm" className={actions}>
                    <span role="alert" className="text-sm font-medium fl-text-text">
                        {__('Discard your changes?', 'free-library')}
                    </span>
                    <span className={pair}>
                        <button
                            ref={discardButtonRef}
                            type="button"
                            onClick={discardChanges}
                            className={`${ACTION} ${wide} border fl-border-control-border fl-text-danger hover:fl-bg-sunken`}
                        >
                            {__('Discard', 'free-library')}
                        </button>
                        <button
                            type="button"
                            onClick={keepEditing}
                            className={`${ACTION} ${wide} fl-bg-action fl-text-on-action hover:fl-bg-action-hover`}
                        >
                            {__('Keep editing', 'free-library')}
                        </button>
                    </span>
                </div>
            ) : (
                <div key="editor-actions" className={actions}>
                    <span className="whitespace-nowrap text-xs fl-text-muted pointer-coarse:hidden">
                        {isApplePlatform()
                            ? __('⌘+Enter to save', 'free-library')
                            : __('Ctrl+Enter to save', 'free-library')}
                    </span>
                    <span className={pair}>
                        <button
                            type="button"
                            onClick={requestCancel}
                            disabled={isSaving}
                            className={`${ACTION} ${wide} border fl-border-control-border fl-bg-surface fl-text-text hover:fl-bg-selection`}
                        >
                            {__('Cancel', 'free-library')}
                        </button>
                        <button
                            type="submit"
                            disabled={!canSubmit}
                            className={`${ACTION} ${wide} fl-bg-action fl-text-on-action hover:fl-bg-action-hover`}
                        >
                            {isSaving ? __('Saving…', 'free-library') : submitLabel}
                        </button>
                    </span>
                </div>
            )}
        </form>
    );
};
