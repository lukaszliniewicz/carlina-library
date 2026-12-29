import { createContext, useContext, useEffect, useId, useRef, useState } from '@wordpress/element';
import type { ReactNode, RefObject } from 'react';
import { __ } from '@wordpress/i18n';
import type {} from '../../utils/appearanceBoundary';
import { Monitor, Moon, Sun } from 'lucide-react';
import Icon, { type IconSource } from '../Icon';
import { getDisplayStore } from '../../display/displayRuntime';
import { useLibraryDisplay } from '../../display/useLibraryDisplay';
import { ReaderOverlayPanel } from './ReaderOverlayPanel';

/**
 * One Display panel for the whole reader. The panel owns the theme and E-ink choices;
 * each engine keeps its own settings and renders its sections into the panel's slot, so
 * the panel only ever shows what applies to the open book.
 */
export interface ReaderDisplaySlot {
    slot: HTMLElement | null;
    compact: boolean;
    registerReset: (reset: (() => void) | null) => void;
    /** Phones: the engine's page turns, for the arrows beside the place line. */
    registerPager: (pager: ReaderPager | null) => void;
}

/** Page turns as the engine offers them. Sides are physical in a right-to-left book. */
export interface ReaderPager {
    previous: () => void;
    next: () => void;
    canGoPrevious: boolean;
    canGoNext: boolean;
    rightToLeft: boolean;
    /** Documents with numbered pages: the current page and a way to go to one. */
    page?: {
        value: number;
        count: number;
        onGoTo: (page: number) => void;
    };
}

export const ReaderDisplayContext = createContext<ReaderDisplaySlot>({
    slot: null,
    compact: false,
    registerReset: () => undefined,
    registerPager: () => undefined,
});

export const useReaderDisplaySlot = () => useContext(ReaderDisplayContext);

/**
 * On phones the place bar is the shell's, under the page: give it this engine's page turns.
 * The functions are read through a ref, so only a change in what is possible re-registers.
 */
export const useReaderPager = (pager: ReaderPager) => {
    const { compact, registerPager } = useReaderDisplaySlot();
    const current = useRef(pager);
    current.current = pager;
    const { canGoPrevious, canGoNext, rightToLeft } = pager;
    const pageValue = pager.page?.value;
    const pageCount = pager.page?.count;
    useEffect(() => {
        if (!compact) return undefined;
        registerPager({
            previous: () => current.current.previous(),
            next: () => current.current.next(),
            canGoPrevious,
            canGoNext,
            rightToLeft,
            ...(pageValue !== undefined && pageCount !== undefined
                ? {
                      page: {
                          value: pageValue,
                          count: pageCount,
                          onGoTo: (page: number) => current.current.page?.onGoTo(page),
                      },
                  }
                : {}),
        });
        return () => registerPager(null);
    }, [compact, registerPager, canGoPrevious, canGoNext, rightToLeft, pageValue, pageCount]);
};

export const DisplaySection = ({ title, children }: { title: string; children: ReactNode }) => (
    <section className="border-t fl-border-border px-5 py-4">
        <h3 className="m-0 mb-3 text-xs font-semibold fl-text-muted">{title}</h3>
        <div className="flex flex-col gap-3">{children}</div>
    </section>
);

export const DisplayRow = ({ label, children }: { label: string; children: ReactNode }) => (
    <div className="grid grid-cols-[5.75rem_minmax(0,1fr)] items-center gap-3">
        <span className="text-sm font-medium fl-text-text">{label}</span>
        {children}
    </div>
);

export interface DisplayOption<T extends string> {
    value: T;
    label: string;
    icon?: IconSource;
    disabled?: boolean;
    title?: string;
}

/** A row of mutually exclusive choices, named in words. */
export function DisplayChoice<T extends string>({
    label,
    options,
    value,
    onChange,
    disabled = false,
}: {
    label: string;
    options: readonly DisplayOption<T>[];
    /** Null shows no option as pressed, for a choice paused by another mode. */
    value: T | null;
    onChange: (value: T) => void;
    disabled?: boolean;
}) {
    return (
        <div
            role="group"
            data-display-segmented=""
            aria-label={label}
            className="grid auto-cols-[minmax(min-content,1fr)] grid-flow-col gap-0.5 rounded-lg border fl-border-control-border p-0.5"
        >
            {options.map((option) => {
                const selected = option.value === value;
                return (
                    <button
                        key={option.value}
                        type="button"
                        aria-pressed={selected}
                        disabled={disabled || option.disabled}
                        title={option.title}
                        onClick={() => onChange(option.value)}
                        className={`inline-flex min-h-9 min-w-0 items-center justify-center gap-1.5 rounded-md px-1 text-sm leading-none disabled:cursor-not-allowed disabled:opacity-45 pointer-coarse:min-h-11 ${
                            selected
                                ? 'fl-bg-selection font-semibold fl-text-link'
                                : 'fl-text-text hover:fl-bg-sunken'
                        }`}
                    >
                        {option.icon && <Icon name={option.icon} className="h-4 w-4" />}
                        <span className="truncate">{option.label}</span>
                    </button>
                );
            })}
        </div>
    );
}

export interface DisplaySwatch<T extends string> {
    value: T;
    label: string;
    /** One colour, or two for a choice that follows the theme. */
    colours: readonly [string] | readonly [string, string];
}

export function DisplaySwatches<T extends string>({
    label,
    options,
    value,
    onChange,
    extra,
}: {
    label: string;
    options: readonly DisplaySwatch<T>[];
    value: T | null;
    onChange: (value: T) => void;
    extra?: ReactNode;
}) {
    return (
        <div role="group" aria-label={label} className="flex flex-wrap gap-x-1.5 gap-y-2">
            {options.map((option) => {
                const selected = option.value === value;
                const [first, second] = option.colours;
                return (
                    <button
                        key={option.value}
                        type="button"
                        data-display-swatch=""
                        aria-pressed={selected}
                        onClick={() => onChange(option.value)}
                        className="flex w-14 flex-col items-center gap-1 rounded-lg py-1 text-xs leading-tight fl-text-text hover:fl-bg-sunken"
                    >
                        <span
                            className={`rounded-full border-2 p-0.5 ${selected ? 'fl-border-action' : 'border-transparent'}`}
                        >
                            <span
                                className="block h-9 w-9 rounded-full border fl-border-control-border"
                                style={{
                                    background: second
                                        ? `linear-gradient(135deg, ${first} 50%, ${second} 50%)`
                                        : first,
                                }}
                            />
                        </span>
                        <span className={selected ? 'font-semibold fl-text-link' : ''}>
                            {option.label}
                        </span>
                    </button>
                );
            })}
            {extra}
        </div>
    );
}

/** A value between two buttons, for settings that are a size rather than a choice. */
export const DisplayStepper = ({
    label,
    value,
    decrease,
    increase,
}: {
    label: string;
    value: string;
    decrease: { label: string; content: ReactNode; disabled?: boolean; onClick: () => void };
    increase: { label: string; content: ReactNode; disabled?: boolean; onClick: () => void };
}) => {
    const button = (control: typeof decrease) => (
        <button
            type="button"
            onClick={control.onClick}
            disabled={control.disabled}
            aria-label={control.label}
            title={control.label}
            className="inline-flex h-9 w-11 items-center justify-center rounded-lg border fl-border-control-border fl-bg-surface fl-text-text hover:fl-bg-sunken disabled:cursor-not-allowed disabled:opacity-40 pointer-coarse:h-11"
        >
            {control.content}
        </button>
    );
    return (
        <div role="group" aria-label={label} className="flex items-center justify-between gap-2">
            {button(decrease)}
            <output aria-live="polite" className="text-sm font-semibold tabular-nums fl-text-text">
                {value}
            </output>
            {button(increase)}
        </div>
    );
};

export const DisplayCheck = ({
    checked,
    onChange,
    label,
    help,
    disabled = false,
}: {
    checked: boolean;
    onChange: (checked: boolean) => void;
    label: string;
    help?: string;
    disabled?: boolean;
}) => {
    const id = useId();
    return (
        <label
            htmlFor={id}
            className="flex min-h-9 cursor-pointer items-start gap-3 pointer-coarse:min-h-11"
        >
            <input
                id={id}
                type="checkbox"
                checked={checked}
                disabled={disabled}
                onChange={(event) => onChange(event.target.checked)}
                className="mt-0.5 h-5 w-5 shrink-0"
                aria-describedby={help ? `${id}-help` : undefined}
            />
            <span className="min-w-0">
                <span className="block text-sm font-semibold leading-5 fl-text-text">{label}</span>
                {help && (
                    <span id={`${id}-help`} className="block text-xs leading-snug fl-text-muted">
                        {help}
                    </span>
                )}
            </span>
        </label>
    );
};

const DisplaySwitch = ({
    checked,
    onChange,
    label,
    help,
}: {
    checked: boolean;
    onChange: (checked: boolean) => void;
    label: string;
    help: ReactNode;
}) => {
    const id = useId();
    return (
        <div className="flex items-center justify-between gap-4">
            <span className="min-w-0">
                <span id={id} className="block text-sm font-semibold fl-text-text">
                    {label}
                </span>
                <span id={`${id}-help`} className="block text-xs leading-snug fl-text-muted">
                    {help}
                </span>
            </span>
            <span data-display-switch-hit-area="" className="inline-flex shrink-0 items-center">
                <button
                    type="button"
                    role="switch"
                    aria-checked={checked}
                    aria-labelledby={id}
                    aria-describedby={`${id}-help`}
                    onClick={() => onChange(!checked)}
                    className="relative inline-flex min-h-9 min-w-11 shrink-0 items-center justify-center rounded-full pointer-coarse:min-h-11"
                >
                    <span
                        data-display-switch-track=""
                        className={`relative inline-flex h-7 w-12 shrink-0 items-center rounded-full border transition-colors ${
                            checked
                                ? 'fl-border-action fl-bg-action'
                                : 'fl-border-control-border fl-bg-sunken'
                        }`}
                    >
                        <span
                            aria-hidden="true"
                            data-display-switch-thumb=""
                            className={`absolute h-5 w-5 rounded-full shadow transition-transform motion-reduce:transition-none ${
                                checked ? 'translate-x-6' : 'translate-x-1'
                            }`}
                            style={{ background: 'var(--iarf-appearance-surface, #fff)' }}
                        />
                    </span>
                </button>
            </span>
        </div>
    );
};

type ThemePreference = 'light' | 'dark' | 'system';

/** The site's shared appearance runtime, when the theme provides it. */
function useSiteAppearance() {
    const runtime = window.IARFAppearanceV1;
    const compatible =
        runtime?.version?.split('.')[0] === '1' &&
        typeof runtime.getState === 'function' &&
        typeof runtime.subscribe === 'function' &&
        typeof runtime.setPreference === 'function';
    const [state, setState] = useState(() => (compatible ? runtime.getState() : null));
    useEffect(() => (compatible ? runtime.subscribe(setState) : undefined), [compatible, runtime]);
    return {
        state,
        setPreference: (value: ThemePreference) => {
            if (compatible) runtime.setPreference(value);
        },
    };
}

export const ReaderDisplayPanel = ({
    open,
    sheet,
    onClose,
    triggerRef,
    onSlot,
    onReset,
    controlsHide,
    fullscreen,
}: {
    open: boolean;
    sheet: boolean;
    onClose: () => void;
    triggerRef: RefObject<HTMLElement | null>;
    onSlot: (slot: HTMLElement | null) => void;
    onReset: () => void;
    /** Phones only: whether the controls hide while the reader reads. */
    controlsHide?: { value: boolean; onChange: (value: boolean) => void };
    /** Shown only where the Fullscreen API is available. */
    fullscreen?: { active: boolean; supported: boolean; onToggle: () => void };
}) => {
    const display = useLibraryDisplay();
    const { state, setPreference } = useSiteAppearance();
    const eink = display.preference === 'eink';
    const preference: ThemePreference = state?.preference ?? 'system';
    const saved =
        display.persistence === 'available' && (!state || state.persistence === 'available');
    return (
        <ReaderOverlayPanel
            open={open}
            sheet={sheet}
            title={__('Display', 'free-library')}
            actionKey="d"
            onClose={onClose}
            triggerRef={triggerRef}
            footer={
                <>
                    <button
                        type="button"
                        onClick={onReset}
                        className="inline-flex min-h-9 items-center rounded-md px-0 text-sm font-semibold fl-text-link hover:underline pointer-coarse:min-h-11"
                    >
                        {__('Reset to default', 'free-library')}
                    </button>
                    <span className="text-xs fl-text-muted">
                        {saved
                            ? __('Saved on this device', 'free-library')
                            : __('For this visit only', 'free-library')}
                    </span>
                </>
            }
        >
            <section className="px-5 pb-4 pt-2">
                <h3 className="m-0 mb-3 text-xs font-semibold fl-text-muted">
                    {__('Theme', 'free-library')}
                </h3>
                <div className="flex flex-col gap-3">
                    {/* Only the site's own appearance runtime can change the theme. */}
                    {state && (
                        <>
                            <DisplayChoice<ThemePreference>
                                label={__('Theme', 'free-library')}
                                value={eink ? null : preference}
                                disabled={eink}
                                onChange={setPreference}
                                options={[
                                    {
                                        value: 'light',
                                        label: __('Light', 'free-library'),
                                        icon: Sun,
                                    },
                                    {
                                        value: 'dark',
                                        label: __('Dark', 'free-library'),
                                        icon: Moon,
                                    },
                                    {
                                        value: 'system',
                                        label: __('System', 'free-library'),
                                        icon: Monitor,
                                        title: __('Follow this device’s setting', 'free-library'),
                                    },
                                ]}
                            />
                            {eink && (
                                <p className="m-0 text-xs leading-snug fl-text-muted">
                                    {__('Theme is paused while E-ink mode is on.', 'free-library')}
                                </p>
                            )}
                        </>
                    )}
                    <DisplayCheck
                        checked={eink}
                        onChange={(checked) =>
                            getDisplayStore().setPreference(checked ? 'eink' : 'standard')
                        }
                        label={__('E-ink mode', 'free-library')}
                        help={__(
                            "Black on white with fewer screen updates. Applies to the Library's pages only.",
                            'free-library',
                        )}
                    />
                </div>
            </section>
            <div ref={onSlot} data-reader-display-slot="" />
            {fullscreen?.supported && (
                <DisplaySection title={__('Screen', 'free-library')}>
                    <DisplaySwitch
                        checked={fullscreen.active}
                        onChange={() => fullscreen.onToggle()}
                        label={__('Full screen', 'free-library')}
                        help={
                            <>
                                {__('The book fills the whole screen.', 'free-library')}{' '}
                                <span className="pointer-coarse:hidden">
                                    {__('Press F to toggle.', 'free-library')}
                                </span>
                            </>
                        }
                    />
                </DisplaySection>
            )}
            {controlsHide && (
                <DisplaySection title={__('Controls', 'free-library')}>
                    <DisplaySwitch
                        checked={controlsHide.value}
                        onChange={controlsHide.onChange}
                        label={__('Hide controls while I read', 'free-library')}
                        help={
                            eink
                                ? __(
                                      'In E-ink mode they stay until you tap the middle of the page.',
                                      'free-library',
                                  )
                                : __(
                                      'A tap in the middle of the page brings them back.',
                                      'free-library',
                                  )
                        }
                    />
                </DisplaySection>
            )}
        </ReaderOverlayPanel>
    );
};
