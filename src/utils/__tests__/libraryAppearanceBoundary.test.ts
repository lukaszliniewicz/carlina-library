import { expect, test } from '@jest/globals';
import { bindLibraryAppearanceBoundary } from '../libraryAppearanceBoundary';

test('portal typography follows its owner, releases ownership and restores its preimage', async () => {
    const owner = document.createElement('div');
    const portal = document.createElement('div');
    owner.dataset.iarfAppearance = 'v1';
    owner.style.fontFamily = 'Georgia, serif';
    owner.style.setProperty('--free-library-font-body', 'Georgia, serif');
    portal.style.setProperty('font-family', 'monospace', 'important');
    portal.style.setProperty('--free-library-font-heading', 'serif');
    portal.style.color = 'red';
    document.body.append(owner, portal);
    const unbind = bindLibraryAppearanceBoundary(portal, owner);
    try {
        expect(portal.style.fontFamily).toBe('Georgia, serif');
        expect(portal.style.getPropertyValue('--free-library-font-body')).toBe('Georgia, serif');

        owner.style.fontFamily = 'Arial, sans-serif';
        owner.style.setProperty('--free-library-font-body', 'Arial, sans-serif');
        await new Promise<void>((resolve) => setTimeout(resolve, 0));
        expect(portal.style.fontFamily).toBe('Arial, sans-serif');
        expect(portal.style.getPropertyValue('--free-library-font-body')).toBe('Arial, sans-serif');

        owner.removeAttribute('data-iarf-appearance');
        await new Promise<void>((resolve) => setTimeout(resolve, 0));
        expect(portal.style.fontFamily).toBe('monospace');
        expect(portal.style.getPropertyPriority('font-family')).toBe('important');
        expect(portal.style.getPropertyValue('--free-library-font-body')).toBe('');
        expect(portal.style.getPropertyValue('--free-library-font-heading')).toBe('serif');

        owner.dataset.iarfAppearance = 'v1';
        await new Promise<void>((resolve) => setTimeout(resolve, 0));
        expect(portal.style.fontFamily).toBe('Arial, sans-serif');
        unbind();
        owner.style.fontFamily = 'Georgia, serif';
        owner.dispatchEvent(new Event('iarf:branding-change:v1'));
        await new Promise<void>((resolve) => setTimeout(resolve, 0));
        expect(portal.style.fontFamily).toBe('monospace');
        expect(portal.style.getPropertyPriority('font-family')).toBe('important');
        expect(portal.style.getPropertyValue('--free-library-font-body')).toBe('');
        expect(portal.style.color).toBe('red');
    } finally {
        unbind();
        owner.remove();
        portal.remove();
    }
});

test('unowned and self-owned surfaces keep their own typography', () => {
    for (const selfOwned of [false, true]) {
        const surface = document.createElement('div');
        surface.dataset.iarfAppearance = 'v1';
        surface.style.setProperty('font-family', 'Georgia, serif', 'important');
        const unbind = bindLibraryAppearanceBoundary(surface, selfOwned ? surface : null);
        expect(surface.style.fontFamily).toBe('Georgia, serif');
        expect(surface.style.getPropertyPriority('font-family')).toBe('important');
        unbind();
        expect(surface.style.fontFamily).toBe('Georgia, serif');
    }
});
