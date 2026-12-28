/** Everything, or only chosen collections and categories. */
import { useEffect, useId, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { useSettings } from '../../contexts/SettingsContext';
import { quietButtonClass } from '../ui/buttonStyles';
import { LoadingStatus } from '../ui/LoadingStatus';
import SearchField from '../ui/SearchField';
import { inputClass } from '../sharing/NewAddress';
import {
    peopleClient,
    type Choice,
    type Choices,
    type Kind,
    type PeopleClient,
    type ReachNumbers,
} from './peopleClient';

/** From this many on, one can look for a name. */
const MANY = 12;

/** The nearest one above that is chosen and brings this one with it. */
function broughtBy(choice: Choice, all: ReadonlyMap<number, Choice>, chosen: ReadonlySet<number>) {
    const seen = new Set([choice.id]);
    let above = all.get(choice.parent);
    while (above && !seen.has(above.id)) {
        if (chosen.has(above.id)) return above;
        seen.add(above.id);
        above = all.get(above.parent);
    }
    return undefined;
}

function ChoiceList({
    title,
    none,
    choices,
    chosen,
    onChange,
}: {
    title: string;
    none: string;
    choices: Choice[];
    chosen: number[];
    onChange: (numbers: number[]) => void;
}) {
    const id = useId();
    const [wanted, setWanted] = useState('');
    const all = new Map(choices.map((choice) => [choice.id, choice]));
    const numbers = new Set(chosen);
    // Deleted since it was chosen. Nothing can be saved with it, so it has to be seen.
    const gone = chosen.filter((each) => !all.has(each));
    const word = wanted.trim().toLocaleLowerCase();
    const shown = word
        ? choices.filter(({ name }) => name.toLocaleLowerCase().includes(word))
        : choices;
    return (
        <fieldset className="mx-0 min-w-0 border-0 p-0">
            <legend className="p-0 text-sm font-semibold fl-text-text">{title}</legend>
            {choices.length >= MANY && (
                <SearchField
                    shellClassName="mt-2"
                    inputClassName={inputClass}
                    value={wanted}
                    onChange={(event) => setWanted(event.target.value)}
                    aria-label={sprintf(
                        /* translators: %s: Collections or Categories. */
                        __('Find a name: %s', 'free-library'),
                        title,
                    )}
                />
            )}
            {!choices.length && <p className="m-0 mt-2 text-sm fl-text-muted">{none}</p>}
            {choices.length > 0 && !shown.length && (
                <p className="m-0 mt-2 text-sm fl-text-muted">
                    {__('No name has this in it.', 'free-library')}
                </p>
            )}
            {shown.length + gone.length > 0 && (
                <ul className="m-0 mt-2 max-h-72 list-none overflow-y-auto rounded-md border fl-border-border p-2">
                    {shown.map((choice) => {
                        const above = broughtBy(choice, all, numbers);
                        return (
                            <li
                                key={choice.id}
                                className="flex items-start gap-2 py-1.5 text-sm"
                                style={{
                                    paddingInlineStart: word
                                        ? 0
                                        : `${Math.min(choice.depth, 6) * 1.25}rem`,
                                }}
                            >
                                <input
                                    id={`${id}-${choice.id}`}
                                    type="checkbox"
                                    className="mt-0.5 shrink-0"
                                    checked={Boolean(above) || numbers.has(choice.id)}
                                    disabled={Boolean(above)}
                                    onChange={(event) =>
                                        onChange(
                                            event.target.checked
                                                ? [...chosen, choice.id]
                                                : chosen.filter((each) => each !== choice.id),
                                        )
                                    }
                                />
                                <label
                                    htmlFor={`${id}-${choice.id}`}
                                    className="min-w-0 break-words fl-text-text"
                                >
                                    {choice.name}
                                    {(above || choice.hidden) && (
                                        <span className="fl-text-muted">
                                            {' '}
                                            (
                                            {[
                                                choice.hidden && __('private', 'free-library'),
                                                above &&
                                                    sprintf(
                                                        /* translators: %s: name of a collection or category. */
                                                        __('comes with %s', 'free-library'),
                                                        above.name,
                                                    ),
                                            ]
                                                .filter(Boolean)
                                                .join(', ')}
                                            )
                                        </span>
                                    )}
                                </label>
                            </li>
                        );
                    })}
                    {gone.map((number) => (
                        <li key={number} className="flex items-start gap-2 py-1.5 text-sm">
                            <input
                                id={`${id}-${number}`}
                                type="checkbox"
                                className="mt-0.5 shrink-0"
                                checked
                                onChange={() => onChange(chosen.filter((each) => each !== number))}
                            />
                            <label htmlFor={`${id}-${number}`} className="fl-text-muted">
                                {__('No longer there', 'free-library')}
                            </label>
                        </li>
                    ))}
                </ul>
            )}
        </fieldset>
    );
}

export default function ReachChoice({
    value,
    onChange,
    client = peopleClient,
}: {
    /** Null for everything. */
    value: ReachNumbers | null;
    onChange: (value: ReachNumbers | null) => void;
    client?: Pick<PeopleClient, 'choices'>;
}) {
    const id = useId();
    const { catalogue_visibility: catalogue } = useSettings();
    const [choices, setChoices] = useState<Choices | null>(null);
    const [unread, setUnread] = useState(false);
    const [asked, setAsked] = useState(0);
    // What was ticked stays while somebody looks at the other answer.
    const [kept, setKept] = useState<ReachNumbers>(value ?? { collections: [], categories: [] });
    const limited = value !== null;

    useEffect(() => {
        if (!limited || choices) return undefined;
        let here = true;
        setUnread(false);
        client.choices().then(
            (answer) => here && setChoices(answer),
            () => here && setUnread(true),
        );
        return () => {
            here = false;
        };
    }, [limited, choices, client, asked]);

    const change = (kind: Kind, numbers: number[]) => {
        const next = { ...kept, [kind]: numbers };
        setKept(next);
        onChange(next);
    };
    const answers = [
        {
            key: 'all',
            limited: false,
            label: __('Everything in the library', 'free-library'),
            says: __(
                'Also what is added later. Private books open only to the people they are shared with.',
                'free-library',
            ),
        },
        {
            key: 'chosen',
            limited: true,
            label: __('Only what I choose', 'free-library'),
            says: __(
                'New books in a chosen collection or category appear by themselves. What you share with somebody by name opens as well.',
                'free-library',
            ),
        },
    ];
    const hiddenChosen = choices?.collections.some(
        (choice) => choice.hidden && kept.collections.includes(choice.id),
    );
    return (
        <div>
            <fieldset className="mx-0 min-w-0 border-0 p-0">
                <legend className="p-0 text-sm font-semibold fl-text-text">
                    {__('What can they see?', 'free-library')}
                </legend>
                {answers.map((answer) => (
                    <div key={answer.key} className="mt-2 flex items-start gap-2 text-sm">
                        <input
                            id={`${id}-${answer.key}`}
                            type="radio"
                            name={`${id}-reach`}
                            className="mt-0.5 shrink-0"
                            aria-describedby={`${id}-${answer.key}-says`}
                            checked={limited === answer.limited}
                            onChange={() => onChange(answer.limited ? kept : null)}
                        />
                        <div>
                            <label
                                htmlFor={`${id}-${answer.key}`}
                                className="font-semibold fl-text-text"
                            >
                                {answer.label}
                            </label>
                            <p id={`${id}-${answer.key}-says`} className="m-0 fl-text-muted">
                                {answer.says}
                            </p>
                        </div>
                    </div>
                ))}
            </fieldset>
            {limited && (
                <div className="mt-4 space-y-3">
                    {!choices && !unread && (
                        <LoadingStatus
                            label={__('Loading collections and categories…', 'free-library')}
                        />
                    )}
                    {unread && (
                        <p role="alert" className="m-0 text-sm fl-text-danger">
                            {__(
                                'The collections and categories could not be read just now.',
                                'free-library',
                            )}
                            <button
                                type="button"
                                className={quietButtonClass}
                                onClick={() => setAsked(asked + 1)}
                            >
                                {__('Try again', 'free-library')}
                            </button>
                        </p>
                    )}
                    {choices && (
                        <div className="grid gap-4 md:grid-cols-2">
                            <ChoiceList
                                title={__('Collections', 'free-library')}
                                none={__('There are no collections yet.', 'free-library')}
                                choices={choices.collections}
                                chosen={kept.collections}
                                onChange={(numbers) => change('collections', numbers)}
                            />
                            <ChoiceList
                                title={__('Categories', 'free-library')}
                                none={__('There are no categories yet.', 'free-library')}
                                choices={choices.categories}
                                chosen={kept.categories}
                                onChange={(numbers) => change('categories', numbers)}
                            />
                        </div>
                    )}
                    {hiddenChosen && (
                        <p className="m-0 text-sm fl-text-muted">
                            {__(
                                'Of a private collection they see the books, but not its name.',
                                'free-library',
                            )}
                        </p>
                    )}
                    {catalogue === 'public' && (
                        <p className="m-0 text-sm fl-text-muted">
                            {__(
                                'Your catalogue is open to everybody, and what everybody sees, this person sees too. The choice counts for what is kept for members.',
                                'free-library',
                            )}
                        </p>
                    )}
                </div>
            )}
        </div>
    );
}
