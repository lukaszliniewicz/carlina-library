import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import AIModeModal from '../AIModeModal';
import { editorType } from '../../form/test-fixtures/editorTypeFixtures';
import { readCategoryRegistry } from '../../../utils/categoryRegistry';

jest.mock('../../Modal', () => ({
    __esModule: true,
    default: ({
        isOpen,
        children,
        trapFocus,
    }: {
        isOpen: boolean;
        children: ReactNode;
        trapFocus?: boolean;
    }) => (isOpen ? <section data-trap-focus={String(trapFocus)}>{children}</section> : null),
}));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../../form/ItemAutocomplete', () => ({ __esModule: true, default: () => null }));
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: jest.fn() }),
}));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const types = [editorType({ id: 5, name: 'Book', slug: 'book', media_type: 'document' })];
const categories = readCategoryRegistry([
    { id: 2, name: 'History', slug: 'history', description: null, parent: 0, item_count: 0 },
]).rows;
const parsed = jest.fn(),
    closed = jest.fn();
let root: Root, host: HTMLDivElement;
beforeEach(() => {
    jest.useFakeTimers();
    parsed.mockReset();
    closed.mockReset();
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    jest.useRealTimers();
});
const render = (open = true) =>
    act(async () =>
        root.render(
            <AIModeModal
                isOpen={open}
                onClose={closed}
                onDataParsed={parsed}
                types={types}
                categories={categories}
            />,
        ),
    );
const click = (label: string) =>
    act(async () => {
        const button = Array.from(host.querySelectorAll('button')).find(
            (el) => el.textContent?.trim() === label,
        );
        if (!button) throw new Error('Missing ' + label);
        button.click();
    });
const paste = (value: string) =>
    act(async () => {
        const input = host.querySelector('textarea');
        if (!input) throw new Error('Missing paste field');
        Object.getOwnPropertyDescriptor(HTMLTextAreaElement.prototype, 'value')?.set?.call(
            input,
            value,
        );
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
const setup = async () => {
    await render();
    await act(async () => {
        const select = host.querySelector('select');
        if (!select) throw new Error('Missing type');
        select.value = '5';
        select.dispatchEvent(new Event('change', { bubbles: true }));
    });
    await click('Generate Instructions →');
};
test('instructions contain current category identities; imported context comes from the selected type', async () => {
    await setup();
    expect(host.querySelector('textarea')?.value).toContain('ID: 2 | Name: History');
    expect(host.querySelector('textarea')?.value).toContain('Never invent a month or day.');
    expect(host.querySelector('textarea')?.value).toContain('BCP 47 tag');
    expect(host.querySelector('textarea')?.value).not.toContain('YYYY-01-01');
    await click('I have the JSON →');
    await paste('{"title":"A book","authors":["A. Writer"],"category_ids":[2],"type_term_id":99}');
    await click('Import Data');
    expect(parsed).toHaveBeenCalledTimes(1);
    expect(parsed).toHaveBeenCalledWith(
        expect.objectContaining({
            title: 'A book',
            type_term_id: '5',
            parent_id: '',
            selectedCategories: [2],
            authors: [{ name: 'A. Writer', role: 'Author', type: 'custom' }],
        }),
    );
    act(() => jest.advanceTimersByTime(1000));
    expect(closed).toHaveBeenCalledTimes(1);
});
test('traps focus and moves it to the new step heading or first control', async () => {
    await render();
    expect(host.querySelector('section')?.getAttribute('data-trap-focus')).toBe('true');
    await act(async () => {
        const select = host.querySelector('select');
        if (!select) throw new Error('Missing type');
        select.value = '5';
        select.dispatchEvent(new Event('change', { bubbles: true }));
    });
    await click('Generate Instructions →');
    expect(host.querySelector(':focus')?.textContent).toContain('1. Copy Instructions');
    await click('I have the JSON →');
    expect(host.querySelector(':focus')?.textContent).toContain('2. Paste AI Response');
    await click('Back to Instructions');
    expect(host.querySelector(':focus')?.textContent).toContain('1. Copy Instructions');
    await click('Back');
    expect(host.querySelector(':focus')?.id).toBe('ai-resource-type');
});

test.each([
    '{"title":"Good","authors":{}}',
    '{"title":{},"authors":[]}',
    '{"category_ids":[99]}',
    'not JSON',
])('invalid pasted metadata is retryable and never reaches the root draft %#', async (value) => {
    await setup();
    await click('I have the JSON →');
    await paste(value);
    await click('Import Data');
    expect(parsed).not.toHaveBeenCalled();
    expect(host.textContent).toContain('Could not import this JSON.');
    await paste('{"title":"Corrected"}');
    await click('Import Data');
    expect(parsed).toHaveBeenCalledTimes(1);
});
test.each(['reopen', 'back', 'unmount'] as const)(
    'an old success timer cannot close the modal after %s',
    async (change) => {
        await setup();
        await click('I have the JSON →');
        await paste('{"title":"A"}');
        await click('Import Data');
        if (change === 'reopen') {
            await render(false);
            await render(true);
        } else if (change === 'back') await click('Back to Instructions');
        else await act(async () => root.render(null));
        act(() => jest.advanceTimersByTime(1000));
        expect(closed).not.toHaveBeenCalled();
        expect(jest.getTimerCount()).toBe(0);
    },
);
