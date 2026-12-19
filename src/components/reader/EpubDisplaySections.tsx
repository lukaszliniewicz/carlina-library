import { useEffect, useId, useState } from 'react';
import { __, _x } from '@wordpress/i18n';
import { EPUB_FONT_NAMES, type EpubFont } from './epubFonts';
import { resolveEpubLayout, type EpubColumnMode, type EpubReadingWidth } from './epubLayout';
import type { ReaderSurfaceTone } from './epubAppearance';
import Icon from '../Icon';
import {
    LINE_SPACING_STEPS,
    marginSteps,
    nearestStep,
    type LineSpacingStep,
    type MarginStep,
} from './readerDisplaySteps';
import {
    DisplayChoice,
    DisplayRow,
    DisplaySection,
    DisplayStepper,
    DisplaySwatches,
} from './ReaderDisplayPanel';

const EPUB_FONT_SIZE = { min: 80, max: 180, step: 10 } as const;

interface Props {
    compact: boolean;
    eink: boolean;
    appearanceMode: 'light' | 'dark';
    backgroundColors: Record<ReaderSurfaceTone, string>;
    surfaceTone: ReaderSurfaceTone;
    customBackground: string | null;
    onSurfaceToneChange: (tone: ReaderSurfaceTone) => void;
    onCustomBackgroundChange: (colour: string) => void;
    fontSize: number;
    onFontSizeChange: (size: number) => void;
    font: EpubFont;
    fontLoading: boolean;
    fontError: string;
    onFontChange: (font: EpubFont) => void;
    lineHeight: number;
    onLineHeightChange: (value: number) => void;
    marginStep: MarginStep;
    onMarginStepChange: (step: MarginStep) => void;
    pageMode: EpubColumnMode;
    onPageModeChange: (mode: EpubColumnMode) => void;
    readingWidth: EpubReadingWidth;
    onReadingWidthChange: (width: EpubReadingWidth) => void;
    availableWidth: number;
}

/** The EPUB's part of the Display panel: page colour, text and, on wider screens, layout. */
export const EpubDisplaySections = (props: Props) => {
    const fontId = useId();
    const colourId = useId();
    // Portrait tablets get the phone layout, but at 600px and up their page
    // is wide enough for the line-length choice to mean something.
    const [viewportWide, setViewportWide] = useState(
        () =>
            typeof window !== 'undefined' &&
            typeof window.matchMedia === 'function' &&
            window.matchMedia('(min-width: 600px)').matches,
    );
    useEffect(() => {
        if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') return;
        const query = window.matchMedia('(min-width: 600px)');
        const update = () => setViewportWide(query.matches);
        update();
        query.addEventListener?.('change', update);
        return () => query.removeEventListener?.('change', update);
    }, []);
    const showLineLength = !props.compact || viewportWide;
    const { columns } = resolveEpubLayout(
        {
            pageMode: props.pageMode,
            readingWidth: props.readingWidth,
            fontSize: props.fontSize,
            pageMargin: marginSteps(props.compact)[props.marginStep],
        },
        props.availableWidth,
    );
    const custom = props.customBackground;
    const sizeStep = (direction: -1 | 1) =>
        props.onFontSizeChange(
            Math.min(
                EPUB_FONT_SIZE.max,
                Math.max(EPUB_FONT_SIZE.min, props.fontSize + direction * EPUB_FONT_SIZE.step),
            ),
        );
    return (
        <>
            <DisplaySection title={__('Page colour', 'free-library')}>
                {props.eink ? (
                    <p className="m-0 text-sm fl-text-muted">
                        {__('White paper while E-ink is on.', 'free-library')}
                    </p>
                ) : (
                    <DisplaySwatches<ReaderSurfaceTone>
                        label={__('Page colour', 'free-library')}
                        value={custom ? null : props.surfaceTone}
                        onChange={props.onSurfaceToneChange}
                        options={[
                            {
                                value: 'neutral',
                                // In dark mode the plain page is dark too, so it is not "white".
                                label:
                                    props.appearanceMode === 'dark'
                                        ? __('Default', 'free-library')
                                        : __('White', 'free-library'),
                                colours: [props.backgroundColors.neutral],
                            },
                            {
                                value: 'warm',
                                label: __('Warm', 'free-library'),
                                colours: [props.backgroundColors.warm],
                            },
                            {
                                value: 'cool',
                                label: __('Cool', 'free-library'),
                                colours: [props.backgroundColors.cool],
                            },
                            {
                                value: 'dark',
                                label: __('Night', 'free-library'),
                                colours: [props.backgroundColors.dark],
                            },
                        ]}
                        extra={
                            <label
                                htmlFor={colourId}
                                className="relative flex w-14 cursor-pointer flex-col items-center gap-1 rounded-lg py-1 text-xs leading-tight fl-text-text hover:fl-bg-sunken focus-within:ring-2 focus-within:fl-ring-focus"
                            >
                                <span
                                    className={`rounded-full border-2 p-0.5 ${custom ? 'fl-border-action' : 'border-transparent'}`}
                                >
                                    <span
                                        className={`flex h-9 w-9 items-center justify-center rounded-full border fl-text-muted ${custom ? 'fl-border-control-border' : 'border-dashed fl-border-control-border'}`}
                                        style={custom ? { background: custom } : undefined}
                                        aria-hidden="true"
                                    >
                                        {!custom && '+'}
                                    </span>
                                </span>
                                <span className={custom ? 'font-semibold fl-text-link' : ''}>
                                    {__('Other', 'free-library')}
                                </span>
                                <input
                                    id={colourId}
                                    type="color"
                                    value={custom || props.backgroundColors[props.surfaceTone]}
                                    onInput={(event) =>
                                        props.onCustomBackgroundChange(event.currentTarget.value)
                                    }
                                    onChange={(event) =>
                                        props.onCustomBackgroundChange(event.currentTarget.value)
                                    }
                                    className="absolute inset-0 h-full w-full cursor-pointer opacity-0"
                                    aria-label={__('Choose another page colour', 'free-library')}
                                />
                            </label>
                        }
                    />
                )}
            </DisplaySection>
            <DisplaySection title={__('Text', 'free-library')}>
                <DisplayRow label={__('Text size', 'free-library')}>
                    <DisplayStepper
                        label={__('Text size', 'free-library')}
                        value={`${Math.round(props.fontSize)}%`}
                        decrease={{
                            label: __('Smaller text', 'free-library'),
                            content: <span className="font-serif text-xs font-semibold">A</span>,
                            disabled: props.fontSize <= EPUB_FONT_SIZE.min,
                            onClick: () => sizeStep(-1),
                        }}
                        increase={{
                            label: __('Larger text', 'free-library'),
                            content: <span className="font-serif text-lg font-semibold">A</span>,
                            disabled: props.fontSize >= EPUB_FONT_SIZE.max,
                            onClick: () => sizeStep(1),
                        }}
                    />
                </DisplayRow>
                <div className="grid grid-cols-[5.75rem_minmax(0,1fr)] items-center gap-3">
                    <label htmlFor={fontId} className="text-sm font-medium fl-text-text">
                        {__('Font', 'free-library')}
                    </label>
                    <span className="relative block min-w-0">
                        <select
                            id={fontId}
                            aria-busy={props.fontLoading}
                            value={props.font}
                            className="min-h-9 w-full rounded-lg border fl-border-control-border fl-bg-surface pe-9 ps-2 text-sm fl-text-text pointer-coarse:min-h-11"
                            onChange={(event) => props.onFontChange(event.target.value as EpubFont)}
                        >
                            {Object.entries(EPUB_FONT_NAMES).map(([value, name]) => (
                                <option key={value} value={value}>
                                    {value === 'system'
                                        ? __('System sans-serif', 'free-library')
                                        : name}
                                </option>
                            ))}
                        </select>
                        <Icon
                            name="arrow-down-alt2"
                            className="pointer-events-none absolute end-2.5 top-1/2 -translate-y-1/2 fl-text-muted"
                        />
                    </span>
                </div>
                {props.fontLoading && (
                    <p role="status" className="m-0 text-xs fl-text-muted">
                        {__('Loading font…', 'free-library')}
                    </p>
                )}
                {props.fontError && (
                    <p role="alert" className="m-0 text-xs fl-text-danger">
                        {props.fontError}
                    </p>
                )}
                <DisplayRow label={__('Line spacing', 'free-library')}>
                    <DisplayChoice<LineSpacingStep>
                        label={__('Line spacing', 'free-library')}
                        value={nearestStep(LINE_SPACING_STEPS, props.lineHeight)}
                        onChange={(step) => props.onLineHeightChange(LINE_SPACING_STEPS[step])}
                        options={[
                            { value: 'tight', label: __('Tight', 'free-library') },
                            { value: 'normal', label: __('Normal', 'free-library') },
                            { value: 'loose', label: __('Loose', 'free-library') },
                        ]}
                    />
                </DisplayRow>
                <DisplayRow label={__('Margins', 'free-library')}>
                    <DisplayChoice<MarginStep>
                        label={__('Margins', 'free-library')}
                        value={props.marginStep}
                        onChange={props.onMarginStepChange}
                        options={[
                            { value: 'narrow', label: __('Narrow', 'free-library') },
                            { value: 'normal', label: __('Normal', 'free-library') },
                            {
                                value: 'wide',
                                label: _x('Wide', 'reader setting: margins', 'free-library'),
                            },
                        ]}
                    />
                </DisplayRow>
            </DisplaySection>
            {showLineLength && (
                <DisplaySection title={__('Layout', 'free-library')}>
                    {!props.compact && (
                        <DisplayRow label={__('Columns', 'free-library')}>
                            <DisplayChoice<EpubColumnMode>
                                label={__('Columns', 'free-library')}
                                value={props.pageMode}
                                disabled={props.eink}
                                onChange={props.onPageModeChange}
                                options={[
                                    { value: 'auto', label: __('Automatic', 'free-library') },
                                    { value: 'single', label: __('One', 'free-library') },
                                    { value: 'spread', label: __('Two', 'free-library') },
                                ]}
                            />
                        </DisplayRow>
                    )}
                    <DisplayRow label={__('Line length', 'free-library')}>
                        <DisplayChoice<EpubReadingWidth>
                            label={__('Line length', 'free-library')}
                            value={props.readingWidth}
                            onChange={props.onReadingWidthChange}
                            options={[
                                { value: 'comfortable', label: __('Normal', 'free-library') },
                                {
                                    value: 'wide',
                                    label: _x(
                                        'Wide',
                                        'reader setting: line length',
                                        'free-library',
                                    ),
                                },
                                { value: 'full', label: __('Full', 'free-library') },
                            ]}
                        />
                    </DisplayRow>
                    {props.pageMode === 'spread' && columns === 1 && (
                        <p className="m-0 text-xs fl-text-muted" aria-live="polite">
                            {__('Two columns need a wider window.', 'free-library')}
                        </p>
                    )}
                </DisplaySection>
            )}
        </>
    );
};
