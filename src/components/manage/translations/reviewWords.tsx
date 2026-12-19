/**
 * The screens' words: the contract's shared wording by its English text (the generated
 * SINGLE and PLURAL maps, context `translation review`, domain `free-library`), the
 * few words of the Library's own, and dates and language names in the interface
 * language. Every shared string is looked up by its exact msgid, which TypeScript checks.
 */
import { Fragment, createElement } from '@wordpress/element';
import type { ReactNode } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { PLURAL, SINGLE } from '../reviewWording';
import type { ReviewPassage, ReviewPerson, ReviewVia } from './reviewTypes';

export type SingleId = keyof typeof SINGLE;
export type PluralId = keyof typeof PLURAL;

/** A shared string, filled with plain values. */
export function word(msgid: SingleId, ...values: (string | number)[]): string {
    const template: string = SINGLE[msgid]();
    return values.length ? fillText(template, values) : template;
}

/** sprintf over a template whose placeholders are known only at run time. */
function fillText(template: string, values: (string | number)[]): string {
    return (sprintf as (format: string, ...args: (string | number)[]) => string)(
        template,
        ...values,
    );
}

/** A shared plural string for `count`, filled with `values` or with the count. */
export function n(msgid: PluralId, count: number, ...values: (string | number)[]): string {
    return fillText(PLURAL[msgid](count), values.length ? values : [count]);
}

/** A template whose placeholders take elements: cut at each `%s`, `%d` or `%1$s`. */
export function fill(template: string, ...values: ReactNode[]): ReactNode {
    const parts: ReactNode[] = [];
    let next = 0;
    let last = 0;
    template.replace(
        /%(?:(\d+)\$)?([sd])/g,
        (match: string, position: string | undefined, _type: string, offset: number) => {
            parts.push(template.slice(last, offset));
            parts.push(values[position ? Number(position) - 1 : next++]);
            last = offset + match.length;
            return match;
        },
    );
    parts.push(template.slice(last));
    return createElement(
        Fragment,
        null,
        ...parts
            .filter((part) => part !== '' && part !== null && part !== undefined)
            .map((part, index) =>
                typeof part === 'string' ? part : createElement(Fragment, { key: index }, part),
            ),
    );
}

/** A shared string whose values are elements (a title in its own language). */
export function tx(msgid: SingleId, ...values: ReactNode[]): ReactNode {
    return fill(SINGLE[msgid](), ...values);
}

/** The passage editor's own words, translated; `lineBreaks` in the plural form for the passage. */
export function editorStrings(lineBreaks: number | null) {
    return {
        part: SINGLE['%1$s, part %2$d of %3$d'](),
        changed: word('Changed'),
        mismatch: word(
            'The formatting of the earlier text did not match the English, so it was put in one place. Check this passage.',
        ),
        added: word('added'),
        removed: word('removed'),
        lineBreaks: PLURAL['Keep %d line break.'](lineBreaks || 0),
        incomplete: word('A link or formatted part is empty. Fill it in, or it will be lost.'),
    };
}

/** The Library's own words on these screens, beside the shared wording. */
export const own = {
    loadFailed: () => __('This page could not be loaded.', 'free-library'),
    failed: () =>
        /* translators: After an action on translations that the site refused for an unexpected reason or could not receive. */
        __('That did not work. Please try again.', 'free-library'),
    leave: () =>
        /* translators: Asked before leaving a translation whose corrections are not saved. */
        __('Leave without saving your changes?', 'free-library'),
    lose: () =>
        /* translators: Asked before sending back, withdrawing or deleting the draft of a translation while corrections typed on it are not saved. */
        __('Your changes are not saved and will be lost. Go on?', 'free-library'),
    discardChanges: () => __('Discard changes', 'free-library'),
    replaceDraft: () =>
        /* translators: Asked before restoring an earlier version of a translation over a draft that is waiting. */
        __('A draft is waiting. Restoring this version replaces it. Go on?', 'free-library'),
    deleteDraft: () =>
        /* translators: A button: delete the saved draft of a translation, keeping the text that is on the site. */
        __('Delete the draft', 'free-library'),
    deleteDraftQuestion: () =>
        /* translators: Asked before deleting the saved draft of a translation. */
        __('Delete the saved draft? The text on the site stays as it is.', 'free-library'),
    draftDeleted: () =>
        /* translators: In the status line after the saved draft of a translation was deleted. */
        __('Draft deleted.', 'free-library'),
    courseLine: () => __('Course items are reviewed in the course workspace.', 'free-library'),
    rolesOnCommandLine: () =>
        /* translators: Under the list of who reviews translations. %s: a command, wp free-library review, shown as code. */
        __('Roles are given and withdrawn on the server’s command line: %s.', 'free-library'),
    moreWaiting: (count: number) =>
        sprintf(
            /* translators: %d: how many more readers' suggestions wait on this translation beyond those shown beside its passages. They are not shown here, and some may belong to passages that no longer exist. */
            _n(
                '%d more suggestion is waiting, but it cannot be shown here. It may belong to a passage that no longer exists.',
                '%d more suggestions are waiting, but they cannot be shown here. They may belong to passages that no longer exist.',
                count,
                'free-library',
            ),
            count,
        ),
};

/** A refused passage's reason in words (contract section 8). */
export function reasonWords(reason: string | null, passage?: Pick<ReviewPassage, 'line_breaks'>) {
    switch (reason) {
        case 'markup_changed':
            return word('Keep the links and formatting as they are.');
        case 'not_plain':
            return word('Use plain text here.');
        case 'line_breaks':
            return passage?.line_breaks !== null && passage?.line_breaks !== undefined
                ? n('Keep %d line break.', passage.line_breaks)
                : word('Use plain text here.');
        case 'empty':
            return word('This cannot be empty.');
        case 'too_long':
            return word('This is too long.');
        case 'invalid_text':
            return word('This contains characters that cannot be saved.');
        case 'unknown_passage':
            return word('This passage is no longer in the English.');
        case 'source_changed':
            return word('The English of this passage changed.');
        case 'moved':
            return word('The English was rearranged, and your text was put where it now belongs.');
        case 'person_passage':
            return word('A person reviewed this version. Ask staff before an agent replaces it.');
        default:
            return word('Something went wrong. Your text is still here.');
    }
}

export const SIGNED_OUT = [
    'review_not_signed_in',
    'rest_cookie_invalid_nonce',
    'rest_not_logged_in',
];

/** The words for a refusal of an act on an item, whose text is kept. */
export function refusalWords(code: string): string {
    switch (code) {
        case 'review_conflict':
            return word(
                'Someone saved this while you were working. Your text is kept under each passage, so you can compare it with theirs.',
            );
        case 'review_source_changed':
            return word(
                'The English changed while you were working. Your text is kept; the passages marked below need a look.',
            );
        case 'review_person_version_present':
            return word('A person reviewed this version. Ask staff before an agent replaces it.');
        case 'review_state_invalid':
            return word('Someone changed it meanwhile');
        case 'review_forbidden':
            return word('You cannot do this.');
        case 'review_requires_person':
            return word(
                'This needs a person’s own sign-in. Open the page in your browser and try again.',
            );
        case 'offline':
            return word('Could not reach the site. Your text is still here.');
        default:
            return SIGNED_OUT.includes(code)
                ? word('Sign in to review translations.')
                : word('Something went wrong. Your text is still here.');
    }
}

/** The words for a refusal with no typed text at stake (lists, versions, decisions). */
export function failureWords(code: string): string {
    if (SIGNED_OUT.includes(code)) return word('Sign in to review translations.');
    if (code === 'review_forbidden' || code === 'review_language_unknown')
        return word('You cannot do this.');
    if (code === 'review_not_found')
        return word('This could not be found. It may have been removed or made private.');
    if (code === 'review_requires_person')
        return word(
            'This needs a person’s own sign-in. Open the page in your browser and try again.',
        );
    if (code === 'review_conflict' || code === 'review_state_invalid')
        return word('Someone changed it meanwhile');
    return own.failed();
}

// ------------------------------------------------------------------
// Names and dates in the interface language
// ------------------------------------------------------------------

/** The interface language's tag, from the Library's own settings, then the page. */
export function interfaceLang(): string {
    const locale = window.freeLibrarySettings?.locale || document.documentElement.lang || 'en';
    return locale.replace('_', '-');
}

const displayNameCache = new Map<string, Intl.DisplayNames | null>();

function displayNames(locale: string) {
    if (!displayNameCache.has(locale)) {
        let names: Intl.DisplayNames | null = null;
        try {
            names = new Intl.DisplayNames([locale], { type: 'language' });
        } catch {
            names = null;
        }
        displayNameCache.set(locale, names);
    }
    return displayNameCache.get(locale) ?? null;
}

/**
 * A language's name as written mid-sentence in the interface language ("Polish" in
 * English, "polski" in Polish), as the shared wording asks.
 */
export function languageName(tag: string): string {
    try {
        return displayNames(interfaceLang())?.of(tag) || tag;
    } catch {
        return tag;
    }
}

/** A language's own name, as a language tab shows it ("Polski"). */
export function ownName(tag: string): string {
    let name = tag;
    try {
        name = displayNames(tag)?.of(tag) || tag;
    } catch {
        name = tag;
    }
    return name.charAt(0).toLocaleUpperCase(tag) + name.slice(1);
}

const formatterCache = new Map<string, Intl.DateTimeFormat>();

function formatter(options: Intl.DateTimeFormatOptions) {
    // The Library writes British English; a browser's American default would put the month first.
    const tag = interfaceLang();
    const locale = /^en(?:-|$)/i.test(tag) ? 'en-GB' : tag;
    const key = `${locale}\u0000${JSON.stringify(options)}`;
    const cached = formatterCache.get(key);
    if (cached) return cached;
    let made: Intl.DateTimeFormat;
    try {
        made = new Intl.DateTimeFormat(locale, options);
    } catch {
        made = new Intl.DateTimeFormat('en-GB', options);
    }
    formatterCache.set(key, made);
    return made;
}

/** A day: "3 December", with the year when it is not this year. */
export function day(value: string | null | undefined): string {
    const date = new Date(value || '');
    if (Number.isNaN(date.getTime())) return '';
    const sameYear = date.getFullYear() === new Date().getFullYear();
    return formatter(sameYear ? { day: 'numeric', month: 'long' } : { dateStyle: 'long' }).format(
        date,
    );
}

/** A day with its year: "3 December 2026". */
export function fullDay(value: string | null | undefined): string {
    const date = new Date(value || '');
    return Number.isNaN(date.getTime()) ? '' : formatter({ dateStyle: 'long' }).format(date);
}

/** A person's name for an act, marked when an agent did it on their instruction. */
export function actor(person: ReviewPerson | null | undefined, via?: ReviewVia | null): string {
    if (!person || !person.name) return '';
    return via === 'agent' ? word('%s (through an agent)', person.name) : person.name;
}
