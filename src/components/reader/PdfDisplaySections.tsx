import { __, _x } from '@wordpress/i18n';
import type { ReaderPageMode, ReaderPdfFitMode } from './readerSizing';
import { pdfBackdropColour, type PdfBackdrop } from './readerDisplaySteps';
import {
    DisplayCheck,
    DisplayChoice,
    DisplayRow,
    DisplaySection,
    DisplaySwatches,
} from './ReaderDisplayPanel';

interface Props {
    eink: boolean;
    backdrop: PdfBackdrop;
    onBackdropChange: (backdrop: PdfBackdrop) => void;
    viewMode: ReaderPageMode | 'scroll';
    spreadAvailable: boolean;
    onViewModeChange: (mode: ReaderPageMode | 'scroll') => void;
    fitMode: ReaderPdfFitMode;
    onFitModeChange: (mode: ReaderPdfFitMode) => void;
    highContrast: boolean;
    onHighContrastChange: (value: boolean) => void;
}

/** The PDF's part of the Display panel: the area around the page, then how pages show. */
export const PdfDisplaySections = (props: Props) => {
    return (
        <>
            <DisplaySection title={__('Around the page', 'free-library')}>
                {props.eink ? (
                    <p className="m-0 text-sm fl-text-muted">
                        {__('White while E-ink is on.', 'free-library')}
                    </p>
                ) : (
                    <>
                        <DisplaySwatches<PdfBackdrop>
                            label={__('Around the page', 'free-library')}
                            value={props.backdrop}
                            onChange={props.onBackdropChange}
                            options={[
                                {
                                    value: 'auto',
                                    label: __('Automatic', 'free-library'),
                                    colours: [
                                        pdfBackdropColour('auto', 'light'),
                                        pdfBackdropColour('auto', 'dark'),
                                    ],
                                },
                                {
                                    value: 'grey',
                                    label: __('Light grey', 'free-library'),
                                    colours: [pdfBackdropColour('grey', 'light')],
                                },
                                {
                                    value: 'warm',
                                    label: __('Warm', 'free-library'),
                                    colours: [pdfBackdropColour('warm', 'light')],
                                },
                                {
                                    value: 'dark',
                                    label: __('Dark', 'free-library'),
                                    colours: [pdfBackdropColour('dark', 'light')],
                                },
                            ]}
                        />
                        <p className="m-0 text-xs leading-snug fl-text-muted">
                            {__(
                                'Automatic follows the theme: light grey with Light, near-black with Dark.',
                                'free-library',
                            )}
                        </p>
                    </>
                )}
            </DisplaySection>
            <DisplaySection title={__('Page', 'free-library')}>
                <DisplayRow
                    label={_x(
                        'Pages',
                        'reader setting: one page, two pages or scrolling',
                        'free-library',
                    )}
                >
                    <DisplayChoice<ReaderPageMode | 'scroll'>
                        label={_x(
                            'Pages',
                            'reader setting: one page, two pages or scrolling',
                            'free-library',
                        )}
                        value={props.viewMode}
                        onChange={props.onViewModeChange}
                        options={[
                            { value: 'single', label: __('One page', 'free-library') },
                            {
                                value: 'spread',
                                label: __('Two pages', 'free-library'),
                                // Two pages that would not fit side by side are never offered.
                                disabled: !props.spreadAvailable,
                                ...(props.spreadAvailable
                                    ? {}
                                    : {
                                          title: __(
                                              'Two pages need a wider window.',
                                              'free-library',
                                          ),
                                      }),
                            },
                            { value: 'scroll', label: __('Scroll', 'free-library') },
                        ]}
                    />
                </DisplayRow>
                {!props.spreadAvailable && (
                    <p className="m-0 text-xs leading-snug fl-text-muted">
                        {__('Needs a wider window.', 'free-library')}
                    </p>
                )}
                <DisplayRow label={__('Fit', 'free-library')}>
                    <DisplayChoice<ReaderPdfFitMode>
                        label={__('Fit', 'free-library')}
                        value={props.fitMode}
                        onChange={props.onFitModeChange}
                        options={[
                            { value: 'page', label: __('Page', 'free-library') },
                            { value: 'width', label: __('Width', 'free-library') },
                            { value: 'height', label: __('Height', 'free-library') },
                        ]}
                    />
                </DisplayRow>
                <DisplayCheck
                    checked={props.highContrast}
                    onChange={props.onHighContrastChange}
                    label={__('High contrast', 'free-library')}
                    help={__(
                        'Darkens faint print on this screen. The file is unchanged.',
                        'free-library',
                    )}
                />
            </DisplaySection>
        </>
    );
};
