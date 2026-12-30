/** The question "Who sees it?", for a new work and for one that is there. */
import { useId, useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import Icon from '../Icon';
import UserAutocomplete from '../form/UserAutocomplete';
import type { Audience, AudiencePerson } from './audience';

const words = (audience: Audience): { title: string; text: string } =>
    ({
        me: {
            title: __('Only me', 'free-library'),
            text: __(
                'Nobody else finds it here, librarians included. An administrator could let themselves in, and you would see their name.',
                'free-library',
            ),
        },
        people: {
            title: __('People I choose', 'free-library'),
            text: __('They can read it. They cannot change it or pass it on here.', 'free-library'),
        },
        library: {
            title: __('Everybody in this library', 'free-library'),
            text: __('Everybody who has an account here.', 'free-library'),
        },
        internet: {
            title: __('Everybody on the internet', 'free-library'),
            text: __('Also people without an account, and search engines.', 'free-library'),
        },
    })[audience];

interface AudienceChoiceProps {
    choices: readonly Audience[];
    value: Audience;
    onChange: (audience: Audience) => void;
    people: readonly AudiencePerson[];
    onPeople: (people: readonly AudiencePerson[]) => void;
    disabled?: boolean;
    /** Left out where a dialog already asks the question in its title. */
    showQuestion?: boolean;
}

const AudienceChoice = ({
    choices,
    value,
    onChange,
    people,
    onPeople,
    disabled = false,
    showQuestion = true,
}: AudienceChoiceProps) => {
    const id = useId();
    const names = useRef<HTMLDivElement>(null);
    /** The button that took somebody away is gone: the next one follows, or the field for another person. */
    const focusNear = (index: number) =>
        window.requestAnimationFrame(() => {
            const buttons = names.current?.querySelectorAll<HTMLElement>('li button') ?? [];
            const near =
                buttons[Math.min(index, buttons.length - 1)] ??
                names.current?.querySelector<HTMLElement>('input');
            near?.focus();
        });
    return (
        <fieldset className="m-0 min-w-0 border-0 p-0" disabled={disabled}>
            <legend
                className={showQuestion ? 'mb-3 p-0 text-base font-bold fl-text-text' : 'sr-only'}
            >
                {__('Who sees it?', 'free-library')}
            </legend>
            <div className="flex flex-col gap-1">
                {choices.map((audience) => {
                    const { title, text } = words(audience);
                    return (
                        <div key={audience}>
                            <label
                                htmlFor={`${id}-${audience}`}
                                aria-label={title}
                                className={`flex cursor-pointer items-start gap-3 rounded border p-3 ${value === audience ? 'fl-border-action fl-bg-selection' : 'border-transparent hover:fl-bg-sunken'}`}
                            >
                                <input
                                    id={`${id}-${audience}`}
                                    type="radio"
                                    name={`${id}-audience`}
                                    className="mt-1 shrink-0"
                                    checked={value === audience}
                                    onChange={() => onChange(audience)}
                                    aria-describedby={`${id}-${audience}-text`}
                                />
                                <span className="min-w-0">
                                    <span className="block font-semibold fl-text-text">
                                        {title}
                                    </span>
                                    <span
                                        id={`${id}-${audience}-text`}
                                        className="block text-sm fl-text-muted"
                                    >
                                        {text}
                                    </span>
                                </span>
                            </label>
                            {audience === 'people' && value === 'people' && (
                                <div ref={names} className="mb-2 ms-9 mt-2">
                                    {people.length > 0 && (
                                        <ul
                                            className="m-0 mb-2 flex list-none flex-wrap gap-2 p-0"
                                            aria-label={__(
                                                'People who can read it',
                                                'free-library',
                                            )}
                                        >
                                            {people.map((person, index) => (
                                                <li
                                                    key={person.id}
                                                    className="m-0 inline-flex items-center gap-1 rounded border py-1 pe-1 ps-3 text-sm fl-border-border fl-bg-surface fl-text-text"
                                                >
                                                    {person.name}
                                                    <button
                                                        type="button"
                                                        className="inline-flex h-7 w-7 items-center justify-center rounded fl-text-muted hover:fl-bg-sunken"
                                                        aria-label={sprintf(
                                                            /* translators: %s: name of a person. */
                                                            __('Remove %s', 'free-library'),
                                                            person.name,
                                                        )}
                                                        onClick={() => {
                                                            onPeople(
                                                                people.filter(
                                                                    ({ id: other }) =>
                                                                        other !== person.id,
                                                                ),
                                                            );
                                                            focusNear(index);
                                                        }}
                                                    >
                                                        <Icon name="no-alt" />
                                                    </button>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                    <UserAutocomplete
                                        onSelect={({ id: chosen, name }) => {
                                            if (!people.some((person) => person.id === chosen))
                                                onPeople([...people, { id: chosen, name }]);
                                        }}
                                    />
                                </div>
                            )}
                        </div>
                    );
                })}
            </div>
        </fieldset>
    );
};

export default AudienceChoice;
