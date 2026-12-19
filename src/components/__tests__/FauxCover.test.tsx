import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { expect, it } from '@jest/globals';
import FauxCover from '../FauxCover';

it.each(['', undefined])('does not use a retired date when the canonical date is %s', (date) => {
    (globalThis as any).IS_REACT_ACT_ENVIRONMENT = true;
    const mount = document.createElement('div');
    const root = createRoot(mount);
    const item = {
        title: 'A jacket without a publication date',
        date_display: date,
        book_publication_date: '1991-01-02',
        date_created: '1992-01-02',
    };
    act(() => root.render(<FauxCover item={item} />));
    expect(mount.querySelector('.fl-faux-cover-year')).toBeNull();
    expect(mount.textContent).not.toContain('199');
    act(() => root.unmount());
});

it('uses the first actual author even when the flattened byline begins with a translator', () => {
    (globalThis as any).IS_REACT_ACT_ENVIRONMENT = true;
    const mount = document.createElement('div');
    const root = createRoot(mount);
    act(() =>
        root.render(
            <FauxCover
                item={{
                    title: 'A very long title with enough words to require smaller cover typography',
                    item_author: 'Translator, Writer, Second Writer',
                    authors_full: [
                        { name: 'Translator', role: 'translator' },
                        { name: 'Writer', role: 'author' },
                        { name: 'Second Writer', role: 'author' },
                    ],
                    date_display: '2026-09-25',
                }}
            />,
        ),
    );
    const html = mount.innerHTML;
    act(() => root.unmount());
    expect(html).toContain('Writer · 2026');
    expect(html).not.toContain('Translator');
    expect(html).not.toContain('Second Writer');
    expect(html).not.toContain('fl-faux-cover-ornament');
    expect(html).toContain('data-cover-title-length="long"');
});
