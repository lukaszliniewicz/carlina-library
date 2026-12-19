import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test } from '@jest/globals';
import { EpubDisplaySections } from '../EpubDisplaySections';

Reflect.set(globalThis, 'IS_REACT_ACT_ENVIRONMENT', true);

let host: HTMLDivElement;
let root: Root | null = null;

beforeEach(() => {
    host = document.createElement('div');
    document.body.appendChild(host);
});

afterEach(() => {
    act(() => root?.unmount());
    root = null;
    host.remove();
});

const renderSections = (appearanceMode: 'light' | 'dark') => {
    const noop = () => undefined;
    root = createRoot(host);
    act(() =>
        root?.render(
            <EpubDisplaySections
                compact={false}
                eink={false}
                appearanceMode={appearanceMode}
                backgroundColors={{
                    neutral: appearanceMode === 'dark' ? '#1b1f24' : '#ffffff',
                    warm: '#f4ecd8',
                    cool: '#e8eef4',
                    dark: '#0e1116',
                }}
                surfaceTone="neutral"
                customBackground={null}
                onSurfaceToneChange={noop}
                onCustomBackgroundChange={noop}
                fontSize={100}
                onFontSizeChange={noop}
                font="system"
                fontLoading={false}
                fontError=""
                onFontChange={noop}
                lineHeight={1.5}
                onLineHeightChange={noop}
                marginStep="normal"
                onMarginStepChange={noop}
                pageMode="auto"
                onPageModeChange={noop}
                readingWidth="comfortable"
                onReadingWidthChange={noop}
                availableWidth={1000}
            />,
        ),
    );
};

const pageColourNames = () =>
    Array.from(host.querySelectorAll('button'))
        .map((button) => button.textContent?.trim() ?? '')
        .filter((name) => /^(White|Default|Warm|Cool|Night)$/.test(name));

test('the optional custom colour control shows focus on its swatch', () => {
    renderSections('light');
    const input = host.querySelector<HTMLInputElement>('input[type="color"]');
    expect(input).not.toBeNull();
    expect(input!.closest('label')?.className).toContain('focus-within:fl-ring-focus');
});

test('the plain page is White in light mode and Default in dark mode, beside Night', () => {
    renderSections('light');
    expect(pageColourNames()).toEqual(['White', 'Warm', 'Cool', 'Night']);
    act(() => root?.unmount());
    root = null;
    renderSections('dark');
    expect(pageColourNames()).toEqual(['Default', 'Warm', 'Cool', 'Night']);
});
