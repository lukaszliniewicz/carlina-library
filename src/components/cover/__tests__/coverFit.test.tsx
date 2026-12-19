import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { describe, expect, it } from '@jest/globals';
import { coverFit } from '../coverFit';
import CoverImage from '../CoverImage';

describe('coverFit', () => {
    it.each([
        [600, 900, 'fill'], // a book jacket
        [595, 842, 'fill'], // an A4 title page
        [750, 1000, 'fill'], // a 3:4 photo
        [800, 800, 'framed'], // a square logo
        [1280, 720, 'framed'], // a video still
        [300, 1000, 'framed'], // a long strip
    ] as const)('places %ix%i as %s', (width, height, fit) => {
        expect(coverFit(width, height)).toBe(fit);
    });

    it.each([
        [undefined, 900],
        [600, undefined],
        [0, 900],
        [600, -1],
        [Number.NaN, 900],
    ])('is null for unusable dimensions %p x %p', (width, height) => {
        expect(coverFit(width, height)).toBeNull();
    });
});

describe('CoverImage', () => {
    const render = (props: Parameters<typeof CoverImage>[0]) => {
        (globalThis as any).IS_REACT_ACT_ENVIRONMENT = true;
        const mount = document.createElement('div');
        const root = createRoot(mount);
        act(() => root.render(<CoverImage {...props} />));
        return { mount, root };
    };

    it('fills the frame with a book-shaped image and adds no backdrop', () => {
        const { mount, root } = render({ src: '/c.jpg', alt: 'Cover', width: 600, height: 900 });
        expect(mount.querySelector('[data-cover-fit="fill"]')).not.toBeNull();
        expect(mount.querySelectorAll('img')).toHaveLength(1);
        expect(mount.querySelector('img')?.getAttribute('loading')).toBe('lazy');
        act(() => root.unmount());
    });

    it('frames a square logo over a hidden, blurred copy of itself', () => {
        const { mount, root } = render({ src: '/logo.png', alt: 'Logo', width: 800, height: 800 });
        expect(mount.querySelector('[data-cover-fit="framed"]')).not.toBeNull();
        const backdrop = mount.querySelector('.fl-cover-image-backdrop');
        expect(backdrop?.getAttribute('aria-hidden')).toBe('true');
        expect(backdrop?.getAttribute('alt')).toBe('');
        expect(mount.querySelector('.fl-cover-image-art')?.getAttribute('alt')).toBe('Logo');
        act(() => root.unmount());
    });

    it('gives the framed backdrop the same responsive sources as the art image', () => {
        const srcSet = '/logo-1x.png 1x, /logo-2x.png 2x';
        const { mount, root } = render({
            src: '/logo.png',
            srcSet,
            sizes: '64px',
            alt: 'Logo',
            width: 800,
            height: 800,
        });
        const backdrop = mount.querySelector('.fl-cover-image-backdrop');
        expect(backdrop?.getAttribute('srcset')).toBe(srcSet);
        expect(backdrop?.getAttribute('sizes')).toBe('64px');
        expect(mount.querySelector('.fl-cover-image-art')?.getAttribute('srcset')).toBe(srcSet);
        act(() => root.unmount());
    });

    it('measures an image delivered without dimensions once it loads', () => {
        const { mount, root } = render({ src: '/still.jpg', alt: 'Still' });
        expect(mount.querySelector('[data-cover-fit="fill"]')).not.toBeNull();
        const art = mount.querySelector<HTMLImageElement>('.fl-cover-image-art')!;
        Object.defineProperty(art, 'naturalWidth', { value: 1280 });
        Object.defineProperty(art, 'naturalHeight', { value: 720 });
        act(() => {
            art.dispatchEvent(new Event('load'));
        });
        expect(mount.querySelector('[data-cover-fit="framed"]')).not.toBeNull();
        act(() => root.unmount());
    });

    it('loads the page cover at once when asked', () => {
        const { mount, root } = render({ src: '/c.jpg', alt: 'Cover', priority: true });
        expect(mount.querySelector('img')?.getAttribute('loading')).toBe('eager');
        act(() => root.unmount());
    });
});
