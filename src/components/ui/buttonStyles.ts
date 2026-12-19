/**
 * The Library's own button styles, shared between the item page and My Library
 * so neither leans on the host theme's WordPress button classes.
 */
export const primaryButtonClass =
    'inline-flex min-h-[44px] items-center justify-center gap-2 rounded-md fl-bg-action px-5 text-sm font-bold fl-text-on-action hover:fl-bg-action-hover disabled:cursor-not-allowed disabled:opacity-60';

export const secondaryButtonClass =
    'inline-flex min-h-[44px] items-center justify-center gap-2 rounded-md border fl-border-control-border fl-bg-surface px-4 text-sm font-semibold fl-text-text hover:fl-bg-sunken disabled:cursor-not-allowed disabled:opacity-60';

export const dangerButtonClass =
    'inline-flex min-h-[44px] items-center justify-center gap-2 rounded-md border fl-border-danger fl-bg-surface px-4 text-sm font-bold fl-text-danger hover:fl-bg-danger-surface disabled:cursor-not-allowed disabled:opacity-60';

/** A borderless action that still carries a full-height hit area. */
export const quietButtonClass =
    'inline-flex min-h-[44px] items-center justify-center gap-1.5 rounded-md px-3 text-sm font-bold fl-text-link hover:underline disabled:cursor-not-allowed disabled:opacity-60';
