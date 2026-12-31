import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { takeMicrophone } from '../../../speech/speaking';
import {
    READER_ACTION_SHORTCUT_EVENT,
    readerActionKey,
    useReaderActionKeys,
    useReaderEscape,
} from '../readerKeyboard';
import { saveReaderSingleKeys } from '../readerPreferences';
import { ReaderShortcutsDialog } from '../ReaderShortcutsDialog';

jest.mock('../../Modal', () => ({
    __esModule: true,
    default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}));

const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
let host: HTMLDivElement;
let root: ReturnType<typeof createRoot>;
beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    window.localStorage.clear();
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    window.localStorage.clear();
});

/** What the reader makes of a key pressed in an element. */
const pressed = (key: string, part: KeyboardEventInit = {}, markup = '<p></p>', at = 'p') => {
    const page = document.createElement('div');
    page.innerHTML = markup;
    document.body.appendChild(page);
    let read = 'nothing heard';
    const listen = (event: KeyboardEvent) => {
        read = readerActionKey(event);
    };
    window.addEventListener('keydown', listen, { once: true });
    page.querySelector(at)?.dispatchEvent(
        new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true, ...part }),
    );
    page.remove();
    return read;
};

it.each([
    ['d', {}, 'd'],
    ['D', {}, 'd'],
    ['?', { shiftKey: true }, '?'],
    ['/', { shiftKey: true }, '/'],
    ['+', { shiftKey: true, repeat: true }, '+'],
    ['=', {}, '+'],
    ['-', { repeat: true }, '-'],
    // Meant for something else.
    ['D', { shiftKey: true }, ''],
    ['d', { ctrlKey: true }, ''],
    ['c', { metaKey: true }, ''],
    ['d', { altKey: true }, ''],
    ['d', { repeat: true }, ''],
    ['d', { isComposing: true }, ''],
    ['x', {}, ''],
    ['', {}, ''],
    ['ArrowLeft', {}, ''],
    ['Dead', {}, ''],
] as [string, KeyboardEventInit, string][])('reads %j with %j as %j', (key, part, read) => {
    expect(pressed(key, part)).toBe(read);
});

it('leaves typing alone, and closes a panel only with the key that opened it', () => {
    expect(pressed('d', {}, '<input>', 'input')).toBe('');
    expect(pressed('d', {}, '<textarea></textarea>', 'textarea')).toBe('');
    const panel =
        '<div role="dialog" data-reader-key="d"><button></button><input type="radio"><select></select><input type="text"></div>';
    expect(pressed('d', {}, panel, 'button')).toBe('d');
    expect(pressed('d', {}, panel, '[type="radio"]')).toBe('d');
    expect(pressed('d', {}, panel, 'select')).toBe('');
    expect(pressed('d', {}, panel, '[type="text"]')).toBe('');
    expect(pressed('b', {}, panel, 'button')).toBe('');
    expect(pressed('d', {}, '<div role="dialog"><button></button></div>', 'button')).toBe('');
});

it('does nothing with single keys once somebody has turned them off', () => {
    saveReaderSingleKeys(false);
    expect([pressed('d'), pressed('?'), pressed('+')]).toEqual(['', '', '']);
    saveReaderSingleKeys(true);
    expect(pressed('d')).toBe('d');
});

it('keeps that choice on the page where the browser stores nothing', () => {
    const refuse = jest.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
        throw new Error('no storage');
    });
    saveReaderSingleKeys(false);
    refuse.mockRestore();
    expect(pressed('d')).toBe('');
    saveReaderSingleKeys(true);
    expect(pressed('d')).toBe('d');
});

it('hears the keys here and those that the frame of a book hands on', () => {
    const run = jest.fn<(key: string) => boolean>().mockImplementation((key) => key === 'd');
    const Listener = () => {
        useReaderActionKeys(run);
        return null;
    };
    act(() => root.render(<Listener />));
    const press = (key: string) => {
        const event = new KeyboardEvent('keydown', { key, cancelable: true });
        window.dispatchEvent(event);
        return event.defaultPrevented;
    };
    expect([press('d'), press('g'), press('x')]).toEqual([true, false, false]);
    window.dispatchEvent(new CustomEvent(READER_ACTION_SHORTCUT_EVENT, { detail: 'c' }));
    expect(run.mock.calls).toEqual([['d'], ['g'], ['c']]);
    act(() => root.render(null));
    expect(press('d')).toBe(false);
    expect(run).toHaveBeenCalledTimes(3);
});

it('leaves a note alone, and closes nothing that somebody is speaking', () => {
    const run = jest.fn<(key: string) => boolean>().mockReturnValue(true);
    const Listener = () => {
        useReaderActionKeys(run);
        return (
            <form data-reader-note="">
                <button type="button">Microphone</button>
            </form>
        );
    };
    act(() => root.render(<Listener />));
    const press = (target: EventTarget) =>
        target.dispatchEvent(new KeyboardEvent('keydown', { key: 'd', bubbles: true }));
    press(host.querySelector('button') as HTMLButtonElement);
    expect(run).not.toHaveBeenCalled();

    const remind = jest.fn();
    const microphone = takeMicrophone(remind);
    press(window);
    expect(run).toHaveBeenCalledTimes(1);
    microphone?.speaks();
    press(window);
    window.dispatchEvent(new CustomEvent(READER_ACTION_SHORTCUT_EVENT, { detail: 'd' }));
    expect(run).toHaveBeenCalledTimes(1);
    expect(remind).toHaveBeenCalledTimes(2);
    microphone?.giveBack();
    press(window);
    expect(run).toHaveBeenCalledTimes(2);
});

it('lists the keys of a format and lets one do without the single ones', () => {
    const show = (format: 'pdf' | 'epub') =>
        act(() => root.render(<ReaderShortcutsDialog open onClose={() => {}} format={format} />));
    const keys = () => [...host.querySelectorAll('kbd')].map(({ textContent }) => textContent);
    show('pdf');
    expect(keys()).toEqual(expect.arrayContaining(['D', 'G', '/', 'H', '?']));
    expect(host.textContent).toContain('Go to page');
    show('epub');
    expect(host.textContent).toContain('Larger text');
    expect(host.textContent).not.toContain('Go to page');
    act(() => host.querySelector<HTMLInputElement>('input[type="checkbox"]')?.click());
    expect(keys()).toEqual(['←', '→', 'Ctrl', 'F', 'Esc']);
    expect(pressed('d')).toBe('');
});

it('Escape lets go of what is left on the page only when nobody else had a use for it', () => {
    jest.useFakeTimers();
    const run = jest.fn();
    const Page = ({ enabled }: { enabled: boolean }) => {
        useReaderEscape(run, enabled);
        return (
            <div>
                <button>Marker</button>
                <input />
            </div>
        );
    };
    const press = (at: string) => {
        host.querySelector(at)?.dispatchEvent(
            new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }),
        );
        jest.runAllTimers();
        return run.mock.calls.length;
    };
    try {
        act(() => root.render(<Page enabled />));
        expect(press('button')).toBe(1);
        expect(press('input')).toBe(1);
        const search = (event: Event) => event.preventDefault();
        window.addEventListener('keydown', search);
        expect(press('button')).toBe(1);
        window.removeEventListener('keydown', search);
        // Nothing is left to let go of by the time it would be asked.
        host.querySelector('button')?.dispatchEvent(
            new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }),
        );
        act(() => root.render(<Page enabled={false} />));
        jest.runAllTimers();
        expect(run).toHaveBeenCalledTimes(1);
        expect(press('button')).toBe(1);
    } finally {
        jest.useRealTimers();
    }
});
