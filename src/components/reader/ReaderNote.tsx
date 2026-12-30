import { useCallback, useContext, useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import Icon from '../Icon';
import { ReaderNoteDismissContext } from './ReaderNoteDismiss';
import { isApplePlatform } from '../../utils/platform';
import { insertSpoken } from '../../speech/insertSpoken';
import { rememberLanguage, speechHere, usualLanguage } from '../../speech/speechOffer';
import { useSpokenNote } from '../../speech/useSpokenNote';
import { VoiceNoteButton, VoiceNoteLine } from '../../speech/VoiceNote';

type ReaderNoteFormat = 'bold' | 'italic' | 'bullet-list' | 'numbered-list';

interface ReaderNoteTextEdit {
    value: string;
    selectionStart: number;
    selectionEnd: number;
}

interface ReaderNoteComposerProps {
    value: string;
    onChange: (value: string) => void;
    onSubmit: () => void;
    onCancel: () => void;
    isSaving?: boolean;
    isSubmitDisabled?: boolean;
    focusOnMount?: boolean;
    compact?: boolean;
    placeholder?: string;
    ariaLabel?: string;
    submitLabel?: string;
    allowEmpty?: boolean;
    className?: string;
    /** The last saved text; cancelling with different text asks before discarding. */
    savedValue?: string;
}

interface ReaderNoteBlock {
    type: 'paragraph' | 'bullet-list' | 'numbered-list';
    lines: string[];
    /** First number of a numbered list, so its original numbering survives. */
    start?: number;
}

interface ReaderNoteListLine {
    type: 'bullet-list' | 'numbered-list';
    marker: string;
    content: string;
    continuationMarker: string;
    ordinal?: number;
}

const normalizeReaderNote = (value: string) => value.replace(/\r\n?/g, '\n');

const getLineRange = (value: string, selectionStart: number, selectionEnd: number) => {
    const lineStart = selectionStart > 0 ? value.lastIndexOf('\n', selectionStart - 1) + 1 : 0;
    const nextLineBreak = value.indexOf('\n', selectionEnd);
    const lineEnd = nextLineBreak === -1 ? value.length : nextLineBreak;
    return { lineStart, lineEnd };
};

const readReaderNoteListLine = (line: string): ReaderNoteListLine | null => {
    const bullet = line.match(/^(\s*[-+]\s+)(.*)$/);
    const marker = bullet?.[1];
    const content = bullet?.[2];
    if (marker !== undefined && content !== undefined) {
        return { type: 'bullet-list', marker, content, continuationMarker: marker };
    }

    const numbered = line.match(/^(\s*)(\d+)([.)]\s+)(.*)$/);
    const indent = numbered?.[1];
    const number = numbered?.[2];
    const suffix = numbered?.[3];
    const numberedContent = numbered?.[4];
    if (
        indent === undefined ||
        number === undefined ||
        suffix === undefined ||
        numberedContent === undefined
    )
        return null;
    const ordinal = Number(number);
    return {
        type: 'numbered-list',
        marker: `${indent}${number}${suffix}`,
        content: numberedContent,
        continuationMarker: `${indent}${ordinal + 1}${suffix}`,
        ...(Number.isSafeInteger(ordinal) ? { ordinal } : {}),
    };
};

export const applyReaderNoteFormat = (
    value: string,
    selectionStart: number,
    selectionEnd: number,
    format: ReaderNoteFormat,
): ReaderNoteTextEdit => {
    const start = Math.max(0, Math.min(selectionStart, value.length));
    const end = Math.max(start, Math.min(selectionEnd, value.length));

    if (format === 'bold' || format === 'italic') {
        const marker = format === 'bold' ? '**' : '*';
        const selected = value.slice(start, end);
        if (selected.includes('\n')) {
            // The renderer matches markers within one line, so wrap each line.
            const replacement = selected
                .split('\n')
                .map((line) => (line.trim() ? `${marker}${line}${marker}` : line))
                .join('\n');
            return {
                value: `${value.slice(0, start)}${replacement}${value.slice(end)}`,
                selectionStart: start,
                selectionEnd: start + replacement.length,
            };
        }
        const replacement = `${marker}${selected}${marker}`;
        return {
            value: `${value.slice(0, start)}${replacement}${value.slice(end)}`,
            selectionStart: start + marker.length,
            selectionEnd: start + marker.length + selected.length,
        };
    }

    const { lineStart, lineEnd } = getLineRange(value, start, end);
    const selectedLines = value.slice(lineStart, lineEnd).split('\n');
    const markerForLine = (index: number) => (format === 'bullet-list' ? '- ' : `${index + 1}. `);
    const listPattern = format === 'bullet-list' ? /^\s*[-+]\s+/ : /^\s*\d+[.)]\s+/;
    const nonEmptyLines = selectedLines.filter((line) => line.trim());
    const shouldRemove =
        nonEmptyLines.length > 0 && nonEmptyLines.every((line) => listPattern.test(line));
    const replacement = selectedLines
        .map((line, index) => {
            if (shouldRemove) return line.replace(listPattern, '');
            if (!line.trim() && selectedLines.length > 1) return line;
            return `${markerForLine(index)}${line.replace(/^\s*([-+]|\d+[.)])\s+/, '')}`;
        })
        .join('\n');
    if (start === end) {
        const sourceLine = value.slice(lineStart, lineEnd);
        const existingMarkerLength = sourceLine.match(/^\s*([-+]|\d+[.)])\s+/)?.[0].length || 0;
        const nextMarkerLength = shouldRemove ? 0 : markerForLine(0).length;
        const nextCursor = Math.min(
            lineStart + replacement.length,
            Math.max(lineStart, start - existingMarkerLength + nextMarkerLength),
        );
        return {
            value: `${value.slice(0, lineStart)}${replacement}${value.slice(lineEnd)}`,
            selectionStart: nextCursor,
            selectionEnd: nextCursor,
        };
    }

    return {
        value: `${value.slice(0, lineStart)}${replacement}${value.slice(lineEnd)}`,
        selectionStart: lineStart,
        selectionEnd: lineStart + replacement.length,
    };
};

export const getReaderNotePlainText = (value?: string | null) =>
    normalizeReaderNote(value || '')
        .replace(/^\s*[-+]\s+/gm, '• ')
        .replace(/^\s*(\d+)[.)]\s+/gm, '$1. ')
        .replace(/\*\*([^*\n]+)\*\*/g, '$1')
        .replace(/\*([^*\n]+)\*/g, '$1')
        .trim();

const parseReaderNoteBlocks = (value: string): ReaderNoteBlock[] => {
    const lines = normalizeReaderNote(value).split('\n');
    const blocks: ReaderNoteBlock[] = [];
    let currentBlock: ReaderNoteBlock | undefined;

    for (const line of lines) {
        if (!line.trim()) {
            currentBlock = undefined;
            continue;
        }

        const listLine = readReaderNoteListLine(line);
        const type = listLine?.type ?? 'paragraph';
        if (!currentBlock || currentBlock.type !== type) {
            currentBlock = {
                type,
                lines: [],
                ...(type === 'numbered-list' && listLine?.ordinal !== undefined
                    ? { start: listLine.ordinal }
                    : {}),
            };
            blocks.push(currentBlock);
        }
        currentBlock.lines.push(listLine?.content ?? line);
    }

    return blocks;
};

const renderReaderNoteInline = (value: string, keyPrefix: string) => {
    const nodes: Array<string | JSX.Element> = [];
    const pattern = /(\*\*([^*\n]+)\*\*|\*([^*\n]+)\*)/g;
    let cursor = 0;
    let match: RegExpExecArray | null;

    while ((match = pattern.exec(value)) !== null) {
        if (match.index > cursor) nodes.push(value.slice(cursor, match.index));
        if (match[2] !== undefined) {
            nodes.push(<strong key={`${keyPrefix}-${match.index}`}>{match[2]}</strong>);
        } else {
            nodes.push(<em key={`${keyPrefix}-${match.index}`}>{match[3]}</em>);
        }
        cursor = match.index + match[0].length;
    }

    if (cursor < value.length) nodes.push(value.slice(cursor));
    return nodes;
};

export const ReaderNoteContent = ({
    value,
    className = '',
}: {
    value: string;
    className?: string;
}) => {
    const blocks = parseReaderNoteBlocks(value);

    return (
        <div className={`break-words ${className}`.trim()}>
            {blocks.map((block, blockIndex) => {
                if (block.type === 'bullet-list' || block.type === 'numbered-list') {
                    const ListTag = block.type === 'bullet-list' ? 'ul' : 'ol';
                    return (
                        <ListTag
                            key={`${block.type}-${blockIndex}`}
                            {...(block.type === 'numbered-list' &&
                            block.start !== undefined &&
                            block.start !== 1
                                ? { start: block.start }
                                : {})}
                            className={`my-1 space-y-0.5 pl-5 ${block.type === 'bullet-list' ? 'list-disc' : 'list-decimal'}`}
                        >
                            {block.lines.map((line, lineIndex) => (
                                <li key={`${blockIndex}-${lineIndex}`}>
                                    {renderReaderNoteInline(line, `${blockIndex}-${lineIndex}`)}
                                </li>
                            ))}
                        </ListTag>
                    );
                }

                return (
                    <p key={`paragraph-${blockIndex}`} className="my-1 first:mt-0 last:mb-0">
                        {block.lines.map((line, lineIndex) => (
                            <span key={`${blockIndex}-${lineIndex}`}>
                                {lineIndex > 0 && <br />}
                                {renderReaderNoteInline(line, `${blockIndex}-${lineIndex}`)}
                            </span>
                        ))}
                    </p>
                );
            })}
        </div>
    );
};

const getListContinuationEdit = (
    value: string,
    selectionStart: number,
    selectionEnd: number,
): ReaderNoteTextEdit | null => {
    if (selectionStart !== selectionEnd) return null;
    const { lineStart, lineEnd } = getLineRange(value, selectionStart, selectionEnd);
    const line = value.slice(lineStart, lineEnd);
    const listLine = readReaderNoteListLine(line);
    if (!listLine) return null;

    if (!listLine.content.trim()) {
        return {
            value: `${value.slice(0, lineStart)}${line.slice(listLine.marker.length)}${value.slice(lineEnd)}`,
            selectionStart: lineStart,
            selectionEnd: lineStart,
        };
    }

    const marker = listLine.continuationMarker;
    return {
        value: `${value.slice(0, selectionStart)}\n${marker}${value.slice(selectionEnd)}`,
        selectionStart: selectionStart + marker.length + 1,
        selectionEnd: selectionStart + marker.length + 1,
    };
};

/** Whether the focus is on something outside this form, here or in the page around the Library. */
const isFocusElsewhere = (form: HTMLFormElement | null | undefined): boolean => {
    const root = form?.getRootNode();
    if (!form || !(root instanceof Document || root instanceof ShadowRoot)) return false;
    const inPage = form.ownerDocument.activeElement;
    const active = root instanceof ShadowRoot && inPage === root.host ? root.activeElement : inPage;
    return !!active && active !== form.ownerDocument.body && !form.contains(active);
};

export const ReaderNoteComposer = ({
    value,
    onChange,
    onSubmit,
    onCancel,
    isSaving = false,
    isSubmitDisabled = false,
    focusOnMount = false,
    compact = false,
    placeholder = __('Write a note…', 'free-library'),
    ariaLabel = __('Note', 'free-library'),
    submitLabel = __('Save note', 'free-library'),
    allowEmpty = false,
    className = '',
    savedValue,
}: ReaderNoteComposerProps) => {
    const textareaRef = useRef<HTMLTextAreaElement | null>(null);
    const discardButtonRef = useRef<HTMLButtonElement | null>(null);
    const initialValueRef = useRef(value);
    const savedText = savedValue ?? initialValueRef.current;
    const [confirmingDiscard, setConfirmingDiscard] = useState(false);
    const registerDismiss = useContext(ReaderNoteDismissContext);
    const pendingDismissRef = useRef<(() => void) | null>(null);

    useEffect(() => {
        const field = textareaRef.current;
        if (!focusOnMount || !field) return;
        field.focus();
        // Whoever opens a note that is there goes on where it ends.
        field.setSelectionRange(field.value.length, field.value.length);
    }, [focusOnMount]);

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
        const textarea = textareaRef.current;
        const edit = insertSpoken(
            valueRef.current,
            textarea?.selectionEnd ?? valueRef.current.length,
            text,
        );
        onChange(edit.value);
        // Whoever went on to write somewhere else meanwhile stays there.
        if (isFocusElsewhere(textarea?.form)) return;
        window.requestAnimationFrame(() => {
            textareaRef.current?.focus();
            textareaRef.current?.setSelectionRange(edit.cursor, edit.cursor);
        });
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
    const isDirty = value !== savedText || spoken.busy;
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
        textareaRef.current?.focus();
    };

    const applyFormat = (format: ReaderNoteFormat) => {
        const textarea = textareaRef.current;
        if (!textarea) return;
        const edit = applyReaderNoteFormat(
            value,
            textarea.selectionStart,
            textarea.selectionEnd,
            format,
        );
        onChange(edit.value);
        window.requestAnimationFrame(() => {
            textarea.focus();
            textarea.setSelectionRange(edit.selectionStart, edit.selectionEnd);
        });
    };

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
                content: <Icon name="editor-ul" className="h-3.5 w-3.5" />,
            },
            {
                format: 'numbered-list',
                label: __('Numbered list', 'free-library'),
                content: <Icon name="editor-ol" className="h-3.5 w-3.5" />,
            },
        ];

    return (
        <form
            data-reader-note=""
            className={`overflow-hidden rounded-lg border fl-border-border fl-bg-surface shadow-sm ${className}`.trim()}
            onSubmit={(event) => {
                event.preventDefault();
                submit();
            }}
        >
            <div className="flex items-center gap-0.5 border-b fl-border-border fl-bg-sunken px-1 py-1">
                {formatButtons.map((button) => (
                    <button
                        key={button.format}
                        type="button"
                        onMouseDown={(event) => event.preventDefault()}
                        onClick={() => applyFormat(button.format)}
                        className="inline-flex h-7 min-w-7 items-center justify-center rounded px-1.5 text-xs fl-text-muted hover:fl-bg-surface hover:fl-text-text"
                        title={button.label}
                        aria-label={button.label}
                    >
                        {button.content}
                    </button>
                ))}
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
            <div className="p-1.5 pb-0">
                <textarea
                    ref={textareaRef}
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                    onKeyDown={(event) => {
                        if (event.key === 'Escape') {
                            event.preventDefault();
                            requestCancel();
                            return;
                        }
                        if (event.key !== 'Enter' || event.altKey) return;
                        if (event.ctrlKey || event.metaKey) {
                            event.preventDefault();
                            submit();
                            return;
                        }
                        if (event.shiftKey) return;

                        // Enter starts a new line; lists continue their marker.
                        const continuation = getListContinuationEdit(
                            value,
                            event.currentTarget.selectionStart,
                            event.currentTarget.selectionEnd,
                        );
                        if (continuation) {
                            event.preventDefault();
                            onChange(continuation.value);
                            window.requestAnimationFrame(() => {
                                textareaRef.current?.setSelectionRange(
                                    continuation.selectionStart,
                                    continuation.selectionEnd,
                                );
                            });
                        }
                    }}
                    rows={compact ? 2 : 4}
                    className={`fl-reader-note-input min-h-0 w-full resize-y border-0 bg-transparent px-2 py-1.5 text-sm leading-5 fl-text-text shadow-none outline-none focus:border-0 focus:outline-none focus:ring-0 pointer-coarse:text-base ${compact ? 'max-h-36' : 'min-h-24'}`}
                    placeholder={placeholder}
                    aria-label={ariaLabel}
                    aria-keyshortcuts="Control+Enter Meta+Enter"
                />
            </div>
            {confirmingDiscard ? (
                <div key="discard-confirm" className="flex flex-wrap items-center gap-2 px-3 py-2">
                    <span role="alert" className="text-sm font-medium fl-text-text">
                        {__('Discard your changes?', 'free-library')}
                    </span>
                    <span className="ml-auto flex shrink-0 gap-2">
                        <button
                            ref={discardButtonRef}
                            type="button"
                            onClick={discardChanges}
                            className="inline-flex min-h-9 items-center rounded-lg border fl-border-control-border px-3 text-sm font-semibold fl-text-danger hover:fl-bg-sunken pointer-coarse:min-h-11"
                        >
                            {__('Discard', 'free-library')}
                        </button>
                        <button
                            type="button"
                            onClick={keepEditing}
                            className="inline-flex min-h-9 items-center rounded-lg fl-bg-action px-3 text-sm font-semibold fl-text-on-action hover:fl-bg-action-hover pointer-coarse:min-h-11"
                        >
                            {__('Keep editing', 'free-library')}
                        </button>
                    </span>
                </div>
            ) : (
                <div
                    key="editor-actions"
                    className="flex flex-wrap items-center gap-x-2 gap-y-1.5 px-3 py-2"
                >
                    <span className="whitespace-nowrap text-xs fl-text-muted pointer-coarse:hidden">
                        {isApplePlatform()
                            ? __('⌘+Enter to save', 'free-library')
                            : __('Ctrl+Enter to save', 'free-library')}
                    </span>
                    <span className="ml-auto flex shrink-0 gap-2">
                        <button
                            type="button"
                            onClick={requestCancel}
                            disabled={isSaving}
                            className="inline-flex min-h-9 items-center whitespace-nowrap rounded-lg border fl-border-control-border fl-bg-surface px-4 text-sm font-semibold fl-text-text hover:fl-bg-selection disabled:cursor-not-allowed disabled:opacity-40 pointer-coarse:min-h-11"
                        >
                            {__('Cancel', 'free-library')}
                        </button>
                        <button
                            type="submit"
                            disabled={!canSubmit}
                            className="inline-flex min-h-9 items-center whitespace-nowrap rounded-lg fl-bg-action px-4 text-sm font-semibold fl-text-on-action hover:fl-bg-action-hover disabled:cursor-not-allowed disabled:opacity-40 pointer-coarse:min-h-11"
                        >
                            {isSaving ? __('Saving…', 'free-library') : submitLabel}
                        </button>
                    </span>
                </div>
            )}
        </form>
    );
};
