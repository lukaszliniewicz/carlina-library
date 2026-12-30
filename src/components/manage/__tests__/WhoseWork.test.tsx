import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';

jest.mock('../../modals/AuthorPickerModal', () => ({
    __esModule: true,
    default: ({
        onSelect,
        onClose,
    }: {
        onSelect: (author: unknown) => void;
        onClose: () => void;
    }) => (
        <div role="dialog">
            <button
                type="button"
                onClick={() => {
                    onSelect({ id: 4, name: 'Ada Example', slug: 'ada', author_type: 'custom' });
                    onClose();
                }}
            >
                Ada
            </button>
            <button
                type="button"
                onClick={() => {
                    onSelect({ id: 0, name: 'New Person', author_type: 'custom' });
                    onClose();
                }}
            >
                New
            </button>
        </div>
    ),
}));

import WhoseWork, { NOBODY, type Presented } from '../WhoseWork';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

let root: Root;
let mount: HTMLDivElement;
beforeEach(() => {
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
});
afterEach(() => {
    act(() => root.unmount());
    mount.remove();
});
const draw = (value: Presented, onChange: (next: Presented) => void) =>
    act(() => root.render(<WhoseWork id="whose" value={value} onChange={onChange} />));
const press = (name: string) => {
    const button = [...mount.querySelectorAll('button')].find((each) => each.textContent === name);
    expect(button).toBeTruthy();
    act(() => button?.click());
};

it('chooses somebody of the catalogue, or a name that is new', () => {
    const onChange = jest.fn<(next: Presented) => void>();
    draw(NOBODY, onChange);
    expect(mount.textContent).toContain('Nobody in particular');
    press('Choose somebody');
    press('Ada');
    expect(onChange).toHaveBeenLastCalledWith({ id: 4, name: 'Ada Example' });
    expect(mount.querySelector('[role="dialog"]')).toBeNull();
    press('Choose somebody');
    press('New');
    expect(onChange).toHaveBeenLastCalledWith({ id: 0, name: 'New Person' });
});

it('leaves somebody out again', () => {
    const onChange = jest.fn<(next: Presented) => void>();
    draw({ id: 4, name: 'Ada Example' }, onChange);
    expect(mount.textContent).toContain('Ada Example');
    press('Nobody');
    expect(onChange).toHaveBeenLastCalledWith(NOBODY);
});
