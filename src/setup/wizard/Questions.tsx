/** The questions of the guided setup, one screen each. */
import { useId } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import Icon from '../../components/Icon';
import { LoadingStatus } from '../../components/ui/LoadingStatus';
import SelectField from '../../components/ui/SelectField';
import type { CataloguePageCandidates, PresetSchema, RoleCapabilityCandidates } from '../types';
import {
    AUDIENCES,
    audienceOf,
    audienceWords,
    fixedAudience,
    KINDS,
    kindWords,
    presetOf,
    roleWords,
    type Answers,
    type Audience,
    type Kind,
    type SettledAnswers,
    type SourceKind,
} from './answers';
import { inputClass, Option, Options } from './fields';

interface QuestionProps {
    answers: SettledAnswers;
    presets: PresetSchema;
    change: (answers: Partial<Answers>) => void;
}

const KIND_ICONS: Record<Kind, string> = {
    personal_vault: 'lock',
    private_circle: 'groups',
    personal_publisher: 'book',
    organization_library: 'portfolio',
};

export function KindQuestion({ answers, presets, change }: QuestionProps) {
    return (
        <Options legend={__('Library type', 'free-library')}>
            <div className="grid auto-rows-fr gap-3 sm:grid-cols-2">
                {KINDS.filter((kind) => presetOf(presets, kind)).map((kind) => (
                    <Option
                        key={kind}
                        group="fl-setup-kind"
                        icon={KIND_ICONS[kind]}
                        {...kindWords(kind)}
                        checked={answers.kind === kind}
                        // Another type has other roles to fill.
                        onChange={() => change({ kind, roles: {} })}
                    />
                ))}
            </div>
        </Options>
    );
}

/** One book, as somebody finds it. */
function Example({ who, children }: { who: string; children: React.ReactNode }) {
    return (
        <div>
            <p className="m-0 mb-2 text-sm fl-text-muted">{who}</p>
            <div className="flex min-h-[7.5rem] items-center gap-4 rounded-md border fl-border-border fl-bg-surface p-4">
                {children}
            </div>
        </div>
    );
}

function Book({ read }: { read: boolean }) {
    return (
        <>
            <div
                aria-hidden="true"
                className="h-24 w-16 shrink-0 rounded-sm bg-[#1e3a5f] p-2 text-[0.625rem] leading-tight text-white"
            >
                {__('A Letter Concerning Toleration', 'free-library')}
            </div>
            <div className="min-w-0">
                <p className="m-0 font-bold fl-text-text">
                    {__('A Letter Concerning Toleration', 'free-library')}
                </p>
                <p className="m-0 text-sm fl-text-muted">John Locke</p>
                {read ? (
                    <span className="mt-2 inline-block rounded-md fl-bg-action px-3 py-1 text-sm font-bold fl-text-on-action">
                        {__('Read', 'free-library')}
                    </span>
                ) : (
                    <span className="mt-2 flex items-center gap-1.5 text-sm fl-text-muted">
                        <Icon name="lock" />
                        {__('Sign in to read', 'free-library')}
                    </span>
                )}
            </div>
        </>
    );
}

function Preview({ audience }: { audience: Audience }) {
    return (
        <section aria-labelledby="fl-setup-preview" className="mt-8 rounded-lg fl-bg-sunken p-5">
            <h3 id="fl-setup-preview" className="m-0 mb-4 text-base font-bold fl-text-text">
                {__('How a book looks', 'free-library')}
            </h3>
            <div className="grid gap-5 sm:grid-cols-2">
                <Example who={__('To a visitor', 'free-library')}>
                    {audience === 'members' ? (
                        <p className="m-0 flex items-center gap-3 text-sm fl-text-text">
                            <Icon name="lock" className="text-xl fl-text-muted" />
                            {__('Sign in to see the books.', 'free-library')}
                        </p>
                    ) : (
                        <Book read={audience === 'everyone'} />
                    )}
                </Example>
                <Example who={__('To somebody who is signed in', 'free-library')}>
                    <Book read />
                </Example>
            </div>
            <p className="m-0 mt-4 text-sm fl-text-muted">
                {__('You can keep any single book private.', 'free-library')}
            </p>
        </section>
    );
}

export function AudienceQuestion({ answers, presets, change }: QuestionProps) {
    const fixed = fixedAudience(presetOf(presets, answers.kind));
    const audience = audienceOf(answers, presets);
    return (
        <>
            {fixed ? (
                <p className="m-0 fl-text-text">
                    {fixed === 'everyone'
                        ? __(
                              'What you publish is open: anyone can find and read the books. For anything else, choose another library type.',
                              'free-library',
                          )
                        : __(
                              'A library just for you is private: visitors are asked to sign in and see no titles. For anything else, choose another library type.',
                              'free-library',
                          )}
                </p>
            ) : (
                <Options legend={__('Who can see it', 'free-library')}>
                    <div className="grid gap-3">
                        {AUDIENCES.map((each) => (
                            <Option
                                key={each}
                                group="fl-setup-audience"
                                {...audienceWords(each)}
                                checked={answers.audience === each}
                                onChange={() => change({ audience: each })}
                            />
                        ))}
                    </div>
                </Options>
            )}
            {audience && <Preview audience={audience} />}
        </>
    );
}

export function NameQuestion({
    answers,
    change,
    errors,
}: QuestionProps & { errors: { name: string; summary: string } }) {
    const id = useId();
    return (
        <div className="max-w-xl space-y-6">
            <div>
                <label htmlFor={`${id}-name`} className="mb-1.5 block font-bold fl-text-text">
                    {__('Name', 'free-library')}
                </label>
                <input
                    id={`${id}-name`}
                    type="text"
                    className={inputClass}
                    value={answers.name}
                    required
                    aria-invalid={errors.name !== ''}
                    aria-describedby={errors.name ? `${id}-name-error` : undefined}
                    onChange={(event) => change({ name: event.target.value })}
                />
                {errors.name && (
                    <p id={`${id}-name-error`} className="m-0 mt-1.5 text-sm fl-text-danger">
                        {errors.name}
                    </p>
                )}
            </div>
            <div>
                <label htmlFor={`${id}-summary`} className="mb-1.5 block font-bold fl-text-text">
                    {__('Short description', 'free-library')}
                </label>
                <textarea
                    id={`${id}-summary`}
                    rows={3}
                    required
                    className={`${inputClass} py-2`}
                    value={answers.summary}
                    aria-invalid={errors.summary !== ''}
                    aria-describedby={`${id}-summary-help`}
                    // It is one line for the server.
                    onChange={(event) =>
                        change({ summary: event.target.value.replace(/\s*\n\s*/g, ' ') })
                    }
                />
                <p
                    id={`${id}-summary-help`}
                    className={`m-0 mt-1.5 text-sm ${errors.summary ? 'fl-text-danger' : 'fl-text-muted'}`}
                >
                    {errors.summary ||
                        __('One or two sentences for visitors: what is in it?', 'free-library')}
                </p>
            </div>
        </div>
    );
}

export function BooksQuestion({ answers, change }: QuestionProps) {
    const toggle = (source: SourceKind) => (checked: boolean) =>
        change({
            sources: checked
                ? [...answers.sources, source]
                : answers.sources.filter((each) => each !== source),
        });
    return (
        <>
            <p className="m-0 mb-5 max-w-2xl fl-text-text">
                {__(
                    'Books that you add one by one are kept on this site, in a folder that the library looks after.',
                    'free-library',
                )}
            </p>
            <Options legend={__('Where you have books already', 'free-library')}>
                <div className="grid auto-rows-fr gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <Option
                        type="checkbox"
                        group="fl-setup-sources"
                        icon="folder"
                        title={__('Folders on this server', 'free-library')}
                        line={__(
                            'The library reads the files where they are and suggests what to add.',
                            'free-library',
                        )}
                        checked={answers.sources.includes('folder')}
                        onChange={toggle('folder')}
                    />
                    <Option
                        type="checkbox"
                        group="fl-setup-sources"
                        icon="share"
                        title={__('A Nextcloud', 'free-library')}
                        line={__(
                            'You sign in to it and choose folders. The books stay there.',
                            'free-library',
                        )}
                        checked={answers.sources.includes('server')}
                        onChange={toggle('server')}
                    />
                    <Option
                        type="checkbox"
                        group="fl-setup-sources"
                        icon="database"
                        title={__('S3 storage', 'free-library')}
                        line={__(
                            'A bucket at Amazon, Backblaze, Hetzner or another provider, or on your own server.',
                            'free-library',
                        )}
                        checked={answers.sources.includes('bucket')}
                        onChange={toggle('bucket')}
                    />
                </div>
            </Options>
            {answers.sources.length > 0 && (
                <p className="m-0 mt-5 max-w-2xl text-sm fl-text-muted">
                    {__('You choose the folders right after the setup.', 'free-library')}
                </p>
            )}
        </>
    );
}

export function PageQuestion({
    answers,
    change,
    pages,
}: QuestionProps & { pages: CataloguePageCandidates | null }) {
    const id = useId();
    if (!pages) return <LoadingStatus label={__('Loading…', 'free-library')} />;
    const existing = answers.page.kind === 'use_existing' ? answers.page.page_id : null;
    const first = pages.candidates[0];
    return (
        <Options legend={__('Catalogue page', 'free-library')}>
            <div className="grid gap-3">
                <Option
                    group="fl-setup-page"
                    title={__('Create a new page', 'free-library')}
                    line={__(
                        'It is called “Catalogue”. You can rename it like any other page.',
                        'free-library',
                    )}
                    checked={existing === null}
                    onChange={() => change({ page: { kind: 'create_new' } })}
                />
                {first && (
                    <Option
                        group="fl-setup-page"
                        title={__('Use a page that shows the catalogue already', 'free-library')}
                        line={
                            pages.candidates.length === 1
                                ? first.title
                                : __('Choose one of your pages.', 'free-library')
                        }
                        checked={existing !== null}
                        onChange={() =>
                            change({ page: { kind: 'use_existing', page_id: first.page_id } })
                        }
                    />
                )}
            </div>
            {existing !== null && pages.candidates.length > 1 && (
                <div className="mt-4 max-w-md">
                    <label htmlFor={id} className="mb-1.5 block font-bold fl-text-text">
                        {__('Page', 'free-library')}
                    </label>
                    <SelectField
                        id={id}
                        className={inputClass}
                        value={existing}
                        onChange={(event) =>
                            change({
                                page: {
                                    kind: 'use_existing',
                                    page_id: Number(event.target.value),
                                },
                            })
                        }
                    >
                        {pages.candidates.map((each) => (
                            <option key={each.page_id} value={each.page_id}>
                                {each.title}
                            </option>
                        ))}
                    </SelectField>
                </div>
            )}
        </Options>
    );
}

export function RolesQuestion({
    answers,
    change,
    candidates,
}: QuestionProps & { candidates: RoleCapabilityCandidates | null }) {
    const id = useId();
    if (!candidates) return <LoadingStatus label={__('Loading…', 'free-library')} />;
    return (
        <div className="divide-y divide-fl-border-border border-y fl-border-border">
            {candidates.assignments.map(({ assignment_key: key, roles }) => {
                const { title, line } = roleWords(key);
                return (
                    <div
                        key={key}
                        className="flex flex-wrap items-center justify-between gap-x-8 gap-y-3 py-4"
                    >
                        <div className="min-w-0 flex-1 basis-72">
                            <label htmlFor={`${id}-${key}`} className="font-bold fl-text-text">
                                {title}
                            </label>
                            <p
                                id={`${id}-${key}-line`}
                                className="m-0 mt-0.5 text-sm fl-text-muted"
                            >
                                {line}
                            </p>
                        </div>
                        <SelectField
                            id={`${id}-${key}`}
                            shellClassName="max-w-xs"
                            className={inputClass}
                            aria-describedby={`${id}-${key}-line`}
                            value={answers.roles[key] ?? ''}
                            onChange={(event) =>
                                change({ roles: { ...answers.roles, [key]: event.target.value } })
                            }
                        >
                            {!answers.roles[key] && (
                                <option value="">{__('Choose a role', 'free-library')}</option>
                            )}
                            {roles.map((role) => (
                                <option key={role.role_slug} value={role.role_slug}>
                                    {role.role_name}
                                </option>
                            ))}
                        </SelectField>
                    </div>
                );
            })}
        </div>
    );
}
