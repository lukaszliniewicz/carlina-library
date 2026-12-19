import { afterEach, expect, test } from '@jest/globals';
import { closestAcrossShadow, getDeepActiveElement, queryAppRoot, rootOf } from '../shadowDom';

afterEach(() => {
    document.body.innerHTML = '';
});

const shadowHost = (parent: ParentNode, mode: ShadowRootMode = 'open') => {
    const host = document.createElement('div');
    parent.append(host);
    return host.attachShadow({ mode });
};

test('finds the focused element inside nested shadow roots', () => {
    const outer = shadowHost(document.body);
    const inner = shadowHost(outer);
    const button = document.createElement('button');
    inner.append(button);
    button.focus();

    expect(button.ownerDocument.activeElement).toBe(document.body.querySelector('div'));
    expect(getDeepActiveElement(document)).toBe(button);
});

test('queries within the node own shadow root, where the document sees nothing', () => {
    const shadow = shadowHost(document.body);
    const input = document.createElement('input');
    input.id = 'inside-shadow';
    shadow.append(input);

    expect(document.querySelector('#inside-shadow')).toBeNull();
    expect(rootOf(input)).toBe(shadow);
    expect(queryAppRoot(input, '#inside-shadow')).toBe(input);
    expect(queryAppRoot(null, '#inside-shadow')).toBeNull();
});

test('closest continues through shadow hosts to the outer page', () => {
    const region = document.createElement('section');
    region.dataset.appRoot = 'true';
    document.body.append(region);
    const shadow = shadowHost(region);
    const button = document.createElement('button');
    shadow.append(button);

    expect(button.closest('[data-app-root]')).toBeNull();
    expect(closestAcrossShadow(button, '[data-app-root]')).toBe(region);
    expect(closestAcrossShadow(null, '[data-app-root]')).toBeNull();
});
