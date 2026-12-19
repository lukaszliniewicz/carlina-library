import { act, useState } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import AuthorRepeater, { type Author } from '../AuthorRepeater';

interface NameDialog {
    canonicalName: string;
    onSave: (name: string) => void;
    onClose: () => void;
}
let mockDialog: NameDialog | null = null;
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: jest.fn() }),
}));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../../modals/EditAuthorModal', () => ({ __esModule: true, default: () => null }));
jest.mock('../../modals/AuthorPickerModal', () => ({ __esModule: true, default: () => null }));
jest.mock('../../modals/EditItemAuthorNameModal', () => ({
    __esModule: true,
    default: (props: NameDialog) => {
        mockDialog = props;
        return <section data-name-dialog>{props.canonicalName}</section>;
    },
}));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
let mount: HTMLDivElement;
let root: Root | null;
let currentAuthors: Author[];
let replaceRows: ((rows: Author[]) => void) | null;
const changed = jest.fn();
const author = (name: string, id = 0): Author => ({ id, name, role: 'Author' });
beforeEach(() => {
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
    mockDialog = null;
    replaceRows = null;
    changed.mockReset();
});
afterEach(() => {
    act(() => root?.unmount());
    mount.remove();
});
const render = (initial: Author[]) => {
    const Editor = () => {
        const [rows, setRows] = useState(initial);
        currentAuthors = rows;
        replaceRows = setRows;
        return (
            <AuthorRepeater
                authors={rows}
                onChange={(next) => {
                    changed(next);
                    setRows(next);
                }}
            />
        );
    };
    act(() => root?.render(<Editor />));
};
const replace = (rows: Author[]) => {
    const setRows = replaceRows;
    if (!setRows) throw new Error('Missing editor fixture');
    act(() => setRows(rows));
};
const open = (index: number) => {
    const button = mount
        .querySelectorAll<HTMLButtonElement>('button[title="Change Display Name / Pseudonym"]')
        .item(index);
    if (!button) throw new Error('Missing contributor button');
    act(() => button.click());
    const dialog = mockDialog;
    if (!dialog) throw new Error('Missing name dialog');
    return dialog;
};

test('reordering ID-zero twins applies a delayed name to the exact selected object', () => {
    const first = author('First'),
        second = author('Second');
    render([first, second]);
    const dialog = open(0);
    replace([second, first]);
    act(() => dialog.onSave('First printed name'));
    expect(currentAuthors).toEqual([second, { ...first, display_name: 'First printed name' }]);
    expect(changed).toHaveBeenCalledTimes(1);
});

test('removal cannot resurrect a row or close a replacement dialog', () => {
    const first = author('First'),
        second = author('Second');
    render([first, second]);
    const old = open(0);
    replace([second]);
    expect(mount.querySelector('[data-name-dialog]')).toBeNull();
    open(0);
    act(() => {
        old.onSave('Late name');
        old.onClose();
    });
    expect(currentAuthors).toEqual([second]);
    expect(changed).not.toHaveBeenCalled();
    expect(mount.querySelector('[data-name-dialog]')?.textContent).toBe('Second');
});

test('returning the same object requires a new dialog generation', () => {
    const first = author('First');
    render([first]);
    const old = open(0);
    replace([]);
    replace([first]);
    expect(mount.querySelector('[data-name-dialog]')).toBeNull();
    const next = open(0);
    act(() => {
        old.onSave('Obsolete name');
        old.onClose();
    });
    expect(changed).not.toHaveBeenCalled();
    expect(mount.querySelector('[data-name-dialog]')?.textContent).toBe('First');
    act(() => next.onSave('Current name'));
    expect(currentAuthors).toEqual([{ ...first, display_name: 'Current name' }]);
});

test('replacement with the same bibliographic identity does not inherit an old completion', () => {
    const first = author('First', 41);
    render([first]);
    const old = open(0);
    const replacement = { ...first };
    replace([replacement]);
    expect(mount.querySelector('[data-name-dialog]')).toBeNull();
    open(0);
    act(() => old.onSave('Obsolete name'));
    expect(currentAuthors).toEqual([replacement]);
    expect(changed).not.toHaveBeenCalled();
});

test('unmounted editors ignore delayed callbacks', () => {
    render([author('First')]);
    const old = open(0);
    act(() => root?.unmount());
    root = null;
    act(() => {
        old.onSave('Late name');
        old.onClose();
    });
    expect(changed).not.toHaveBeenCalled();
});

test('a positive ID and an unsaved row ordinal cannot collide as React keys', () => {
    const errors = jest.spyOn(console, 'error').mockImplementation(() => undefined);
    try {
        render([author('Saved', 1), author('Draft')]);
        expect(errors).not.toHaveBeenCalled();
    } finally {
        errors.mockRestore();
    }
});
