import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { expect, jest, test } from '@jest/globals';
import ReaderContents from '../ReaderContents';
import type { ReaderContentEntry } from '../readerNavigationTypes';

function required<T>(value: T | undefined | null): T {
    if (value === undefined || value === null)
        throw new Error('Missing ReaderContents fixture value.');
    return value;
}

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

const nestedEntries = (): ReaderContentEntry[] => [
    {
        id: 'root',
        label: 'Root',
        locator: null,
        children: [
            {
                id: 'child',
                label: 'Child',
                locator: { page: 1 },
                children: [
                    {
                        id: 'leaf',
                        label: 'Leaf',
                        locator: { page: 2 },
                        children: [],
                    },
                ],
            },
            {
                id: 'sibling',
                label: 'Sibling',
                locator: { page: 3 },
                children: [
                    {
                        id: 'sibling-leaf',
                        label: 'Sibling leaf',
                        locator: { page: 4 },
                        children: [],
                    },
                ],
            },
        ],
    },
];

const mount = (
    entries: ReaderContentEntry[],
    options: { currentId?: string; onSelect?: jest.Mock; onShare?: jest.Mock } = {},
) => {
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    const render = (currentId?: string) =>
        act(() =>
            root.render(
                <ReaderContents
                    entries={entries}
                    onSelect={options.onSelect ?? jest.fn()}
                    onShare={options.onShare ?? jest.fn()}
                    {...(currentId !== undefined ? { currentId } : {})}
                />,
            ),
        );
    render(options.currentId);
    return {
        host,
        render,
        unmount: () => {
            act(() => root.unmount());
            host.remove();
        },
    };
};

const chevronFor = (host: HTMLElement, title: string) =>
    required(
        host.querySelector<HTMLButtonElement>(
            `button[aria-label="Show subsections of ${title}"], button[aria-label="Hide subsections of ${title}"]`,
        ),
    );

const childListFor = (host: HTMLElement, title: string) => {
    const controls = chevronFor(host, title).getAttribute('aria-controls');
    return required(controls ? host.ownerDocument.getElementById(controls) : null);
};

test('chevrons start closed, toggle their child list, and never navigate', () => {
    const select = jest.fn();
    const screen = mount(nestedEntries(), { onSelect: select });
    try {
        const { host } = screen;
        const rootChevron = chevronFor(host, 'Root');
        expect(rootChevron.getAttribute('aria-expanded')).toBe('false');
        expect(childListFor(host, 'Root').hidden).toBe(true);
        // Leaf rows carry a spacer instead of a chevron.
        expect(host.querySelector('button[aria-label="Show subsections of Leaf"]')).toBeNull();

        act(() => rootChevron.click());
        expect(chevronFor(host, 'Root').getAttribute('aria-expanded')).toBe('true');
        expect(childListFor(host, 'Root').hidden).toBe(false);
        expect(select).not.toHaveBeenCalled();

        act(() => chevronFor(host, 'Root').click());
        expect(chevronFor(host, 'Root').getAttribute('aria-expanded')).toBe('false');
        expect(childListFor(host, 'Root').hidden).toBe(true);

        // The title stays the navigation target.
        act(() => rootChevron.click());
        const childButton = [...host.querySelectorAll('button')].find(
            (button) => button.textContent === 'Child',
        )!;
        act(() => childButton.click());
        expect(select).toHaveBeenCalledWith(expect.objectContaining({ id: 'child' }));
    } finally {
        screen.unmount();
    }
});

test('seeds open state from the current entry and only ever adds ancestors', () => {
    const screen = mount(nestedEntries(), { currentId: 'leaf' });
    try {
        const { host } = screen;
        expect(chevronFor(host, 'Root').getAttribute('aria-expanded')).toBe('true');
        expect(chevronFor(host, 'Child').getAttribute('aria-expanded')).toBe('true');
        expect(chevronFor(host, 'Sibling').getAttribute('aria-expanded')).toBe('false');

        // Opening Sibling by hand survives moving the current entry elsewhere.
        act(() => chevronFor(host, 'Sibling').click());
        screen.render('sibling-leaf');
        expect(chevronFor(host, 'Sibling').getAttribute('aria-expanded')).toBe('true');
        expect(chevronFor(host, 'Child').getAttribute('aria-expanded')).toBe('true');

        // Closing a branch keeps it closed while the current entry is outside it...
        act(() => chevronFor(host, 'Child').click());
        expect(chevronFor(host, 'Child').getAttribute('aria-expanded')).toBe('false');
        screen.render('sibling-leaf');
        expect(chevronFor(host, 'Child').getAttribute('aria-expanded')).toBe('false');

        // ...until the current entry moves back inside it.
        screen.render('leaf');
        expect(chevronFor(host, 'Child').getAttribute('aria-expanded')).toBe('true');
    } finally {
        screen.unmount();
    }
});

test('Expand all and Collapse all toggle every branch; flat outlines show neither', () => {
    const screen = mount(nestedEntries());
    try {
        const { host } = screen;
        const expand = [...host.querySelectorAll('button')].find(
            (button) => button.textContent === 'Expand all',
        )!;
        act(() => expand.click());
        for (const title of ['Root', 'Child', 'Sibling']) {
            expect(chevronFor(host, title).getAttribute('aria-expanded')).toBe('true');
        }
        const collapse = [...host.querySelectorAll('button')].find(
            (button) => button.textContent === 'Collapse all',
        )!;
        act(() => collapse.click());
        for (const title of ['Root', 'Child', 'Sibling']) {
            expect(chevronFor(host, title).getAttribute('aria-expanded')).toBe('false');
        }
    } finally {
        screen.unmount();
    }

    const flat = mount([{ id: 'flat', label: 'Flat chapter', locator: { page: 1 }, children: [] }]);
    try {
        expect(flat.host.textContent).not.toContain('Expand all');
        expect(flat.host.textContent).not.toContain('Collapse all');
        expect(
            flat.host.querySelector('button[aria-label="Show subsections of Flat chapter"]'),
        ).toBeNull();
    } finally {
        flat.unmount();
    }
});

test('keeps sharing independent of the chevrons', () => {
    const share = jest.fn();
    const screen = mount(nestedEntries(), { onShare: share, currentId: 'leaf' });
    try {
        const { host } = screen;
        const actions = host.querySelector('summary[aria-label="Actions for Child"]')!;
        act(() => (actions as HTMLElement).click());
        expect(actions.closest('details')!.open).toBe(true);
        act(() =>
            host.querySelector<HTMLButtonElement>('button[aria-label="Share from Child"]')!.click(),
        );
        expect(share).toHaveBeenCalledWith(expect.objectContaining({ id: 'child' }));
        expect(actions.closest('details')!.open).toBe(false);
        expect(host.ownerDocument.activeElement).toBe(actions);
    } finally {
        screen.unmount();
    }
});
