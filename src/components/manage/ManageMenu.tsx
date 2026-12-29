/** The sections of Manage: a sidebar beside the content, and a menu above it where there is no room. */
import { Fragment, useId, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import Icon from '../Icon';

export interface ManageSection {
    id: string;
    label: string;
    icon: string;
    /** Sections of one group stand together. */
    group: 'work' | 'catalogue' | 'library';
}

interface Props {
    sections: readonly ManageSection[];
    selected: string;
    onSelect: (id: string) => void;
    /** The parts of the selected section, below it. */
    parts?: ReadonlyArray<readonly [id: string, label: string]>;
    part?: string;
    onSelectPart?: (id: string) => void;
}

const GROUPS = ['work', 'catalogue', 'library'] as const;

export default function ManageMenu({
    sections,
    selected,
    onSelect,
    parts = [],
    part = '',
    onSelectPart,
}: Props) {
    const [open, setOpen] = useState(false);
    const listId = useId();
    const now = sections.find(({ id }) => id === selected);
    const partName = parts.find(([id]) => id === part)?.[1];
    const choose = (act: () => void) => () => {
        act();
        setOpen(false);
    };
    return (
        <div className="mb-8 lg:sticky lg:top-6 lg:mb-0 lg:self-start">
            <button
                type="button"
                aria-expanded={open}
                aria-controls={listId}
                onClick={() => setOpen((before) => !before)}
                className="flex min-h-[44px] w-full items-center gap-3 rounded-lg border fl-border-control-border fl-bg-surface px-4 text-sm font-semibold fl-text-text lg:hidden"
            >
                {now && <Icon name={now.icon} className="text-lg fl-text-link" />}
                <span className="min-w-0 flex-1 truncate text-start">
                    {[now?.label, partName].filter(Boolean).join(': ')}
                </span>
                <Icon name={open ? 'arrow-up-alt2' : 'arrow-down-alt2'} className="fl-text-muted" />
            </button>
            <nav
                id={listId}
                aria-label={__('Manage', 'free-library')}
                className={`${open ? 'mt-2' : 'hidden'} rounded-lg border fl-border-border p-2 lg:mt-0 lg:block lg:max-h-[calc(100vh-3rem)] lg:overflow-y-auto lg:border-0 lg:p-0`}
            >
                {GROUPS.map((group) => {
                    const members = sections.filter((each) => each.group === group);
                    if (!members.length) return null;
                    return (
                        <ul
                            key={group}
                            className="m-0 list-none space-y-0.5 border-t fl-border-border p-0 py-2.5 first:border-t-0 first:pt-0 last:pb-0"
                        >
                            {members.map(({ id, label, icon }) => (
                                <Fragment key={id}>
                                    <li>
                                        <button
                                            type="button"
                                            aria-current={selected === id ? 'page' : undefined}
                                            onClick={choose(() => onSelect(id))}
                                            className={`flex min-h-[44px] w-full items-center gap-3 rounded-md px-3 text-start text-sm lg:min-h-[36px] ${
                                                selected === id
                                                    ? 'fl-bg-sunken font-semibold fl-text-link'
                                                    : 'font-medium fl-text-muted hover:fl-bg-sunken hover:fl-text-text'
                                            }`}
                                        >
                                            <Icon name={icon} className="flex-shrink-0 text-lg" />
                                            {label}
                                        </button>
                                    </li>
                                    {selected === id && parts.length > 0 && (
                                        <li>
                                            <ul className="m-0 mb-1 ms-[1.35rem] list-none border-s fl-border-border p-0 ps-2">
                                                {parts.map(([partId, partLabel]) => (
                                                    <li key={partId}>
                                                        <button
                                                            type="button"
                                                            aria-current={
                                                                part === partId ? 'true' : undefined
                                                            }
                                                            onClick={choose(() =>
                                                                onSelectPart?.(partId),
                                                            )}
                                                            className={`flex min-h-[44px] w-full items-center rounded-md px-3 text-start text-sm lg:min-h-[32px] ${
                                                                part === partId
                                                                    ? 'font-semibold fl-text-text'
                                                                    : 'fl-text-muted hover:fl-bg-sunken hover:fl-text-text'
                                                            }`}
                                                        >
                                                            {partLabel}
                                                        </button>
                                                    </li>
                                                ))}
                                            </ul>
                                        </li>
                                    )}
                                </Fragment>
                            ))}
                        </ul>
                    );
                })}
            </nav>
        </div>
    );
}
