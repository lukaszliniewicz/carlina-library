import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';
import TypeFilter from '../filters/TypeFilter';

jest.mock('../Icon', () => ({
    __esModule: true,
    default: ({ name }: { name: unknown }) => (
        <span data-icon={typeof name === 'string' ? name : 'invalid'} />
    ),
}));
const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
const originalAct = controls.IS_REACT_ACT_ENVIRONMENT;
let host: HTMLDivElement;
let root: ReturnType<typeof createRoot>;
beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    if (originalAct === undefined) delete controls.IS_REACT_ACT_ENVIRONMENT;
    else controls.IS_REACT_ACT_ENVIRONMENT = originalAct;
});

it.each([
    ['constructor', 'unknown'],
    ['__proto__', 'unknown'],
    ['custom', 'constructor'],
    ['custom', '__proto__'],
])('uses an actual icon for custom type %s and media %s', (slug, mediaType) => {
    act(() =>
        root.render(
            <TypeFilter
                types={[{ slug, name: 'Custom type', media_type: mediaType }]}
                selectedSlug={slug}
                onChange={() => undefined}
            />,
        ),
    );
    expect(
        host.querySelector('button[aria-pressed="true"] [data-icon]')?.getAttribute('data-icon'),
    ).toBe('media-default');
});
