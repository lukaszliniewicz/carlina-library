import { editorType } from '../../form/test-fixtures/editorTypeFixtures';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';

jest.mock('@wordpress/i18n', () => ({
    __: (text: string) => `translated:${text}`,
}));
jest.mock('../../Icon', () => ({
    __esModule: true,
    default: ({ name }: { name: string }) => <span data-icon={name} />,
}));

import TypeStep from '../TypeStep';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
let mount: HTMLDivElement;
let root: Root;
const selected = jest.fn<(id: string | number) => void>();
const recommendation = jest.fn<(enabled: boolean) => void>();
beforeEach(() => {
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
    selected.mockReset();
    recommendation.mockReset();
});
afterEach(() => {
    act(() => root.unmount());
    mount.remove();
});
const render = (configuration: unknown, slug = 'book', isRecommendation = false) => {
    act(() =>
        root.render(
            <TypeStep
                types={[
                    editorType({ id: 7, slug, name: 'A resource', type_config: configuration }),
                    editorType({ id: 8, slug: 'course', name: 'A course' }),
                    editorType({ id: 9, slug: 'chapter', name: 'A child', is_subsidiary: '1' }),
                ]}
                selectedTypeId="7"
                onSelect={selected}
                isRecommendation={isRecommendation}
                setIsRecommendation={recommendation}
            />,
        ),
    );
};
const card = () => {
    const button = Array.from(mount.querySelectorAll('button')).find((node) =>
        node.textContent?.includes('A resource'),
    );
    if (!button) throw new Error('Missing type card');
    return button;
};

test.each([
    { label: 'JSON null', value: 'null' },
    { label: 'JSON scalar', value: '42' },
    { label: 'JSON array', value: '[]' },
    { label: 'invalid JSON', value: '{broken' },
    { label: 'invalid fields', value: { icon: {}, group: 3, desc: [] } },
    { label: 'empty fields', value: { icon: '', group: '', desc: '' } },
])('falls back for $label configuration', ({ value }) => {
    render(value);
    expect(card().querySelector('[data-icon]')?.getAttribute('data-icon')).toBe('book');
    expect(card().textContent).toContain('translated:Single volume books or ebooks.');
    expect(mount.textContent).toContain('translated:Written Works');
});

test.each([
    { icon: 'custom-icon', group: 'Custom group', desc: 'Custom description' },
    JSON.stringify({ icon: 'custom-icon', group: 'Custom group', desc: 'Custom description' }),
])('preserves valid appearance overrides %p', (configuration) => {
    render(configuration);
    expect(card().querySelector('[data-icon]')?.getAttribute('data-icon')).toBe('custom-icon');
    expect(card().textContent).toContain('Custom description');
    expect(mount.textContent).toContain('Custom group');
});

test.each(['constructor', '__proto__'])(
    'retains a configured %s group as an ordinary label',
    (group) => {
        render({ group });
        expect(mount.querySelector('h4')?.textContent).toBe(group);
        expect(card().textContent).toContain('A resource');
    },
);

test.each(['custom-kind', 'constructor', '__proto__', 'default'])(
    'retains the %s fallback, native selection and recommendation filtering',
    (slug) => {
        render(undefined, slug, true);
        expect(card().querySelector('[data-icon]')?.getAttribute('data-icon')).toBe(
            'media-default',
        );
        expect(card().textContent).toContain('translated:General resource.');
        expect(mount.textContent).toContain('translated:Other');
        expect(mount.textContent).not.toContain('A child');
        expect(mount.textContent).not.toContain('A course');
        act(() => card().click());
        expect(selected).toHaveBeenCalledWith(7);
        const toggle = mount.querySelector<HTMLButtonElement>('button[aria-pressed="true"]');
        if (!toggle) throw new Error('Missing recommendation toggle');
        act(() => toggle.click());
        expect(recommendation).toHaveBeenCalledWith(false);
    },
);

test('a stored group and description are shown exactly as the editor wrote them', () => {
    render({ group: 'Livres', desc: 'Monographies' });
    expect(mount.textContent).toContain('Livres');
    expect(mount.textContent).toContain('Monographies');
    expect(mount.textContent).not.toContain('translated:Written Works');
});

test('where the library has no recommendations, none is offered', () => {
    render(null);
    expect(mount.textContent).toContain('This is a Recommendation');
    act(() =>
        root.render(
            <TypeStep
                types={[editorType({ id: 7, slug: 'book', name: 'A resource' })]}
                selectedTypeId="7"
                onSelect={selected}
                isRecommendation={false}
            />,
        ),
    );
    expect(mount.textContent).not.toContain('This is a Recommendation');
    expect(mount.textContent).toContain('A resource');
});
