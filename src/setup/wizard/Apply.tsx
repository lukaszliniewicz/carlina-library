/** The last page: the answers to look over, and the changes to the site, each applied by itself. */
import { __, sprintf } from '@wordpress/i18n';
import type { ReactNode } from 'react';
import Icon from '../../components/Icon';
import { primaryButtonClass, secondaryButtonClass } from '../../components/ui/buttonStyles';
import { useSettings } from '../../contexts/SettingsContext';
import type {
    AdoptionOperationAny,
    CataloguePageCandidates,
    PresetSchema,
    RoleCapabilityCandidates,
} from '../types';
import {
    audienceOf,
    audienceWords,
    kindWords,
    roleWords,
    type SettledAnswers,
    type Step,
} from './answers';
import { canFinish, CHANGES, type Change, type Progress, type Work } from './changes';
import { stepName } from './stepNames';

interface Props {
    answers: SettledAnswers;
    presets: PresetSchema;
    pages: CataloguePageCandidates | null;
    candidates: RoleCapabilityCandidates | null;
    progress: Progress;
    operation: AdoptionOperationAny | null;
    /** The first question without an answer, or null. */
    incomplete: Step | null;
    working: Work | null;
    go: (step: Step) => void;
    onApply: (change: Change) => void;
    onUndo: () => void;
    onFinish: () => void;
    onAdvanced: () => void;
}

export function Apply({
    answers,
    presets,
    pages,
    candidates,
    progress,
    operation,
    incomplete,
    working,
    go,
    onApply,
    onUndo,
    onFinish,
    onAdvanced,
}: Props) {
    const { invitations } = useSettings();
    const audience = audienceOf(answers, presets);
    /** Roles as the site calls them: those of the server once they are applied. */
    const applied = operation?.command_version === 3 ? operation.role_capability.assignments : null;
    const roles = applied
        ? applied.map((each) => ({ key: each.assignment_key, name: each.role_name }))
        : (candidates?.assignments ?? []).map((each) => {
              const chosen = answers.roles[each.assignment_key];
              return {
                  key: each.assignment_key,
                  name: each.roles.find((role) => role.role_slug === chosen)?.role_name ?? '',
              };
          });
    // Once it is prepared, the server keeps to the choice from then, whatever the answer is now.
    const prepared =
        operation && operation.command_version !== 1 ? operation.catalogue_page : undefined;
    const newPage = (prepared?.choice.kind ?? answers.page.kind) === 'create_new';
    const answered = answers.page.kind === 'use_existing' ? answers.page.page_id : null;
    const pageTitle = newPage
        ? ''
        : ((prepared
              ? prepared.page?.title
              : pages?.candidates.find((each) => each.page_id === answered)?.title) ?? '');
    const roleList = (
        <ul className="m-0 list-none p-0">
            {roles.map(({ key, name }) => (
                <li key={key}>
                    {sprintf(
                        /* translators: 1: what somebody does, such as "Who runs the library", 2: a role of the site. */
                        __('%1$s: %2$s', 'free-library'),
                        roleWords(key).title,
                        name,
                    )}
                </li>
            ))}
        </ul>
    );
    const sources = [
        ...(answers.sources.includes('folder')
            ? [__('Folders on this server', 'free-library')]
            : []),
        ...(answers.sources.includes('server') ? [__('A Nextcloud', 'free-library')] : []),
        ...(answers.sources.includes('bucket') ? [__('S3 storage', 'free-library')] : []),
    ];
    const given: [Exclude<Step, 'apply'>, ReactNode][] = [
        ['kind', answers.kind && kindWords(answers.kind).title],
        ['audience', audience && audienceWords(audience).title],
        [
            'name',
            answers.name && (
                <>
                    {answers.name}
                    <br />
                    <span className="text-sm fl-text-muted">{answers.summary}</span>
                </>
            ),
        ],
        [
            'books',
            sources.length ? (
                <ul className="m-0 list-none p-0">
                    {sources.map((source) => (
                        <li key={source}>{source}</li>
                    ))}
                </ul>
            ) : (
                __('None yet', 'free-library')
            ),
        ],
        ['page', newPage ? __('A new page', 'free-library') : pageTitle],
        ['roles', roleList],
    ];

    const changes: Record<Change, { title: string; line: ReactNode }> = {
        details: {
            title: __('Save the name and the library type', 'free-library'),
            line: answers.name,
        },
        audience: {
            title: __('Set who can see it', 'free-library'),
            line: audience && (
                <>
                    {audienceWords(audience).title}
                    {answers.kind === 'personal_vault' && (
                        <>
                            <br />
                            {__('Comments are switched off.', 'free-library')}
                        </>
                    )}
                    {(answers.kind === 'private_circle' || answers.kind === 'family_library') &&
                        invitations !== undefined && (
                            <>
                                <br />
                                {__('You can invite people with a link.', 'free-library')}
                            </>
                        )}
                    {answers.kind === 'family_library' && (
                        <>
                            <br />
                            {__('People can keep books of their own.', 'free-library')}
                        </>
                    )}
                </>
            ),
        },
        roles: {
            title: __('Give the roles their permissions in the library', 'free-library'),
            line: roleList,
        },
        page: {
            title: newPage
                ? __('Publish the page “Catalogue”', 'free-library')
                : __('Use this page for the catalogue', 'free-library'),
            line: pageTitle,
        },
    };
    const next = CHANGES.find((each) => !progress.done[each]) ?? null;
    const locked = progress.applied || progress.undoing;

    if (progress.stuck)
        return (
            <div className="mt-4">
                <p className="m-0 mb-5 max-w-2xl fl-text-text">
                    {__(
                        'A change was interrupted, or a setup was begun elsewhere. The advanced setup shows where it stands and can finish it or take it back.',
                        'free-library',
                    )}
                </p>
                <button type="button" className={primaryButtonClass} onClick={onAdvanced}>
                    {__('Open the advanced setup', 'free-library')}
                </button>
            </div>
        );
    if (progress.undoing)
        return (
            <div className="mt-4">
                <p className="m-0 mb-5 max-w-2xl fl-text-text">
                    {__(
                        'The changes were taken back only in part. Undo the rest, then you can change your answers and apply them again.',
                        'free-library',
                    )}
                </p>
                <button
                    type="button"
                    className={primaryButtonClass}
                    disabled={working !== null}
                    onClick={onUndo}
                >
                    {working === 'undo'
                        ? __('Undoing…', 'free-library')
                        : __('Undo the rest', 'free-library')}
                </button>
            </div>
        );
    return (
        <>
            <dl className="m-0 mt-5 divide-y divide-fl-border-border border-y fl-border-border">
                {given.map(([step, answer]) => (
                    <div key={step} className="flex flex-wrap items-baseline gap-x-6 gap-y-1 py-3">
                        <dt className="w-44 text-sm fl-text-muted">{stepName(step)}</dt>
                        <dd className="m-0 min-w-0 flex-1 basis-60 break-words fl-text-text">
                            {answer || __('Not answered', 'free-library')}
                        </dd>
                        {!locked && (
                            <dd className="m-0">
                                <button
                                    type="button"
                                    className="min-h-[44px] text-sm fl-text-link hover:underline"
                                    aria-label={sprintf(
                                        /* translators: %s: a question of the setup, such as "Name". */
                                        __('Change: %s', 'free-library'),
                                        stepName(step),
                                    )}
                                    disabled={working !== null}
                                    onClick={() => go(step)}
                                >
                                    {__('Change', 'free-library')}
                                </button>
                            </dd>
                        )}
                    </div>
                ))}
            </dl>
            <h3 className="m-0 mt-10 text-lg font-bold fl-text-text">
                {__('Changes to your site', 'free-library')}
            </h3>
            <p className="m-0 mt-1 mb-4 max-w-2xl fl-text-muted">
                {__(
                    'Apply them one after the other. You can take them back until you finish.',
                    'free-library',
                )}
            </p>
            <ol className="m-0 list-none space-y-3 p-0">
                {CHANGES.map((each, index) => {
                    const done = progress.done[each];
                    const ready = each === next && incomplete === null;
                    return (
                        <li
                            key={each}
                            className={`flex flex-wrap items-center gap-x-4 gap-y-3 rounded-lg border p-4 ${
                                ready ? 'fl-border-action' : 'fl-border-border'
                            }`}
                        >
                            <span
                                aria-hidden="true"
                                className={`w-6 shrink-0 text-center font-bold tabular-nums ${
                                    done ? 'fl-text-success' : 'fl-text-muted'
                                }`}
                            >
                                {done ? <Icon name="yes" /> : index + 1}
                            </span>
                            <div className="min-w-0 flex-1 basis-64">
                                <p className="m-0 font-bold fl-text-text">{changes[each].title}</p>
                                {changes[each].line && (
                                    <div className="mt-0.5 text-sm break-words fl-text-muted">
                                        {changes[each].line}
                                    </div>
                                )}
                            </div>
                            <div role="status" className="shrink-0 text-sm fl-text-text">
                                {done && __('Done', 'free-library')}
                                {working === each && __('Applying…', 'free-library')}
                            </div>
                            {ready && working !== each && (
                                <button
                                    type="button"
                                    className={primaryButtonClass}
                                    aria-label={sprintf(
                                        /* translators: %s: a change, such as "Set who can see it". */
                                        __('Apply: %s', 'free-library'),
                                        changes[each].title,
                                    )}
                                    disabled={working !== null}
                                    onClick={() => onApply(each)}
                                >
                                    {__('Apply', 'free-library')}
                                </button>
                            )}
                        </li>
                    );
                })}
            </ol>
            {incomplete && (
                <p className="m-0 mt-4 text-sm fl-text-text">
                    {sprintf(
                        /* translators: %s: a question of the setup, such as "Name". */
                        __('First answer the question that is open: %s.', 'free-library'),
                        stepName(incomplete),
                    )}
                </p>
            )}
            <div className="mt-8 flex flex-wrap items-center gap-3">
                {next === null && (
                    <button
                        type="button"
                        className={primaryButtonClass}
                        disabled={working !== null || !canFinish(operation)}
                        onClick={onFinish}
                    >
                        {working === 'finish'
                            ? __('Finishing…', 'free-library')
                            : __('Finish', 'free-library')}
                    </button>
                )}
                {progress.applied && (
                    <button
                        type="button"
                        className={secondaryButtonClass}
                        disabled={working !== null}
                        onClick={onUndo}
                    >
                        {working === 'undo'
                            ? __('Undoing…', 'free-library')
                            : __('Undo the changes', 'free-library')}
                    </button>
                )}
                {next === null && (
                    <p className="m-0 text-sm fl-text-muted">
                        {__(
                            'Once you finish, you change these things in Settings.',
                            'free-library',
                        )}
                    </p>
                )}
            </div>
        </>
    );
}
