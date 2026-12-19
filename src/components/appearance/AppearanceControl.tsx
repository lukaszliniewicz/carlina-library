import { useEffect, useId, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type {} from '../../utils/appearanceBoundary';
import DisplayControl from '../../display/DisplayControl';
import Icon from '../Icon';
import { useLibraryDisplay } from '../../display/useLibraryDisplay';

/** Shared appearance and Library-local display controls, also available in the reader. */
export default function AppearanceControl() {
    const id = useId();
    const display = useLibraryDisplay();
    const detailsRef = useRef<HTMLDetailsElement>(null);
    useEffect(() => {
        const details = detailsRef.current;
        if (!details) return undefined;
        const handleKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                details.open = false;
                details.querySelector('summary')?.focus();
                event.stopPropagation();
            }
        };
        details.addEventListener('keydown', handleKey);
        return () => details.removeEventListener('keydown', handleKey);
    }, []);
    const runtime = window.IARFAppearanceV1;
    const compatible =
        runtime?.version?.split('.')[0] === '1' &&
        typeof runtime.getState === 'function' &&
        typeof runtime.subscribe === 'function' &&
        typeof runtime.setPreference === 'function';
    const [state, setState] = useState(() => (compatible ? runtime.getState() : null));
    useEffect(() => (compatible ? runtime.subscribe(setState) : undefined), [compatible, runtime]);
    const label = __('Theme', 'free-library');
    const labels = {
        system: __('System', 'free-library'),
        light: __('Light', 'free-library'),
        dark: __('Dark', 'free-library'),
    };
    return (
        <details
            className="iarf-appearance-control"
            data-iarf-appearance="v1"
            data-iarf-product="free-library"
            data-iarf-mode={state?.mode}
            data-free-library-display={display.preference}
            ref={detailsRef}
        >
            <summary title={label} aria-label={label}>
                <Icon name="palette" className="h-4 w-4" />
                <span className="hidden sm:inline">{label}</span>
            </summary>
            <div className="iarf-appearance-panel">
                <DisplayControl />
                <fieldset
                    disabled={!state || display.preference === 'eink'}
                    aria-describedby={`${id}-status`}
                >
                    <legend>{__('Appearance', 'free-library')}</legend>
                    {(['system', 'light', 'dark'] as const).map((value) => (
                        <label key={value} htmlFor={`${id}-${value}`}>
                            <input
                                id={`${id}-${value}`}
                                type="radio"
                                name={id}
                                value={value}
                                checked={(state?.preference ?? 'system') === value}
                                onChange={() => {
                                    if (compatible) runtime.setPreference(value);
                                }}
                            />
                            <span>{labels[value]}</span>
                        </label>
                    ))}
                </fieldset>
                <p id={`${id}-status`} className="iarf-appearance-status" aria-live="polite">
                    {!state
                        ? __(
                              'Appearance follows your system when the controls are unavailable.',
                              'free-library',
                          )
                        : state.mode === 'dark'
                          ? __('Currently dark.', 'free-library')
                          : __('Currently light.', 'free-library')}
                    {state?.persistence === 'consent-required' && (
                        <span>
                            {__(
                                'For this visit only. Allow Usability & UI Preferences cookies to remember your choice.',
                                'free-library',
                            )}
                        </span>
                    )}
                    {state?.persistence === 'unavailable' && (
                        <span>
                            {__(
                                'For this visit only. Browser storage is unavailable.',
                                'free-library',
                            )}
                        </span>
                    )}
                    {state?.persistence === 'denied' && (
                        <span>
                            {__(
                                'For this visit only. This site does not keep appearance choices.',
                                'free-library',
                            )}
                        </span>
                    )}
                </p>
            </div>
        </details>
    );
}
