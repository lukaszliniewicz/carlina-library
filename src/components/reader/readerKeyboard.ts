import { useEffect, useRef } from '@wordpress/element';
import { heldBySpeech } from '../../speech/speaking';
import { readReaderSingleKeys } from './readerPreferences';

export const isReaderKeyboardEventEditable = (event: KeyboardEvent) =>
    (typeof event.composedPath === 'function' ? event.composedPath() : [event.target]).some(
        (target) => {
            const element = target as Element & { isContentEditable?: boolean };
            if (!element || typeof element.matches !== 'function') return false;
            return Boolean(
                element.isContentEditable ||
                element.matches(
                    'input, textarea, select, [contenteditable="true"], [role="textbox"], [role="dialog"]',
                ),
            );
        },
    );

export const isReaderKeyboardEventControl = (event: KeyboardEvent) =>
    (typeof event.composedPath === 'function' ? event.composedPath() : [event.target]).some(
        (target) => {
            const element = target as Element;
            return Boolean(
                element &&
                typeof element.matches === 'function' &&
                element.matches(
                    'button, a, summary, [role="menuitem"], [role="option"], [role="slider"]',
                ),
            );
        },
    );

export const READER_ACTION_SHORTCUT_EVENT = 'free-library-reader-action-shortcut';

/** The keys that do something in the reader by themselves, without Ctrl or ⌘. */
const LETTERS = 'bcdfghmns';
/** On many keyboards a sign stands behind Shift. A letter with Shift is left alone. */
const SIGNS = '/+-?';

const elementsUnder = (event: KeyboardEvent): HTMLElement[] =>
    (typeof event.composedPath === 'function' ? event.composedPath() : [event.target]).filter(
        (target): target is HTMLElement =>
            typeof (target as HTMLElement | null)?.matches === 'function',
    );

/** The key somebody pressed for the reader, or '' when it was meant for something else. */
export const readerActionKey = (event: KeyboardEvent): string => {
    const key = event.key === '=' ? '+' : event.key.toLocaleLowerCase();
    const letter = key.length === 1 && LETTERS.includes(key);
    if (!letter && !(key.length === 1 && SIGNS.includes(key))) return '';
    if (
        event.defaultPrevented ||
        event.isComposing ||
        event.altKey ||
        event.ctrlKey ||
        event.metaKey ||
        (event.shiftKey && letter) ||
        (event.repeat && key !== '+' && key !== '-') ||
        !readReaderSingleKeys()
    )
        return '';
    const under = elementsUnder(event);
    // Beside a note, also on its buttons, nobody means the reader.
    if (under.some((element) => element.matches('[data-reader-note]'))) return '';
    // A key that opens a panel closes it again, also from within.
    const own = under.some((element) => element.dataset.readerKey?.includes(key));
    const typing = own
        ? under.some((element) =>
              element.matches('input:not([type="checkbox"], [type="radio"]), textarea, select'),
          )
        : isReaderKeyboardEventEditable(event);
    return typing ? '' : key;
};

/** Listens for those keys, here and in the frame of a book. `run` says whether it had a use for the key. */
export function useReaderActionKeys(run: (key: string) => boolean) {
    const latest = useRef(run);
    latest.current = run;
    useEffect(() => {
        const pressed = (event: KeyboardEvent) => {
            const key = readerActionKey(event);
            // A key could close the note that somebody is speaking.
            if (key && !heldBySpeech() && latest.current(key)) event.preventDefault();
        };
        const handedOn = (event: Event) => {
            if (!heldBySpeech()) latest.current(String((event as CustomEvent).detail || ''));
        };
        window.addEventListener('keydown', pressed);
        window.addEventListener(READER_ACTION_SHORTCUT_EVENT, handedOn);
        return () => {
            window.removeEventListener('keydown', pressed);
            window.removeEventListener(READER_ACTION_SHORTCUT_EVENT, handedOn);
        };
    }, []);
}

/**
 * Escape, once nobody else had a use for it: whatever is open closes first, one thing at a press.
 * `run` lets go of what the page itself still holds.
 */
export function useReaderEscape(run: () => void, enabled: boolean) {
    const latest = useRef(run);
    latest.current = run;
    useEffect(() => {
        if (!enabled) return undefined;
        let asking = 0;
        const pressed = (event: KeyboardEvent) => {
            if (
                event.key !== 'Escape' ||
                event.isComposing ||
                heldBySpeech() ||
                // Fields and dialogs have a use of their own for it.
                isReaderKeyboardEventEditable(event)
            )
                return;
            // The others listen in many places. By then all of them have been asked.
            window.clearTimeout(asking);
            asking = window.setTimeout(() => {
                if (!event.defaultPrevented) latest.current();
            });
        };
        window.addEventListener('keydown', pressed, true);
        return () => {
            window.clearTimeout(asking);
            window.removeEventListener('keydown', pressed, true);
        };
    }, [enabled]);
}
