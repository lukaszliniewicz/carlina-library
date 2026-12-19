import { act, type ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, expect, jest, test } from '@jest/globals';
import CreateCollectionDialog from '../CreateCollectionDialog';

jest.mock('../../Modal', () => ({
    __esModule: true,
    default: ({ isOpen, children }: { isOpen: boolean; children: ReactNode }) =>
        isOpen ? <div role="dialog">{children}</div> : null,
}));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

const onClose = jest.fn();
const host = document.createElement('div');
document.body.appendChild(host);
const root = createRoot(host);
afterEach(() => act(() => root.unmount()));

const render = (isOpen: boolean) =>
    act(() =>
        root.render(
            <CreateCollectionDialog
                isOpen={isOpen}
                onClose={onClose}
                title="Poems"
                onTitleChange={() => {}}
                description=""
                onDescriptionChange={() => {}}
                visibility="private"
                onVisibilityChange={() => {}}
                displayMode="items"
                onDisplayModeChange={() => {}}
                canPublish={false}
                seedBooks={[]}
                isCreating={false}
                needsReview={false}
                onCreate={() => {}}
            />,
        ),
    );
const button = (text: string) => {
    const node = [...host.querySelectorAll('button')].find(
        (candidate) => candidate.textContent?.trim() === text,
    );
    if (!node) throw new Error(`Missing dialog button: ${text}`);
    return node;
};

test('Cancel collapses the extra options for the next opening', () => {
    render(true);
    act(() => button('More options').click());
    expect(host.querySelector('#create-collection-display')).not.toBeNull();
    act(() => button('Cancel').click());
    expect(onClose).toHaveBeenCalledTimes(1);
    // The dialog stays mounted; reopening must not show the old expansion.
    render(true);
    expect(host.querySelector('#create-collection-display')).toBeNull();
});
