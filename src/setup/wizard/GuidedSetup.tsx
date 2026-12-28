/**
 * The guided setup: seven questions in the order somebody new thinks of them. Nothing on the site changes before the
 * last one, where each change is applied by itself. The server keeps what was applied, so the page can be left at any time.
 * A library for one person needs two of them, and one button.
 */
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
    quietButtonClass,
    primaryButtonClass,
    secondaryButtonClass,
} from '../../components/ui/buttonStyles';
import { LoadingStatus } from '../../components/ui/LoadingStatus';
import Icon from '../../components/Icon';
import { useNotifications } from '../../contexts/NotificationsContext';
import { useSettings } from '../../contexts/SettingsContext';
import { useManagementOwner } from '../../hooks/useManagementOwner';
import {
    validatePublicPresentationDraft,
    type CataloguePageCandidates,
    type PresetSchema,
    type RoleCapabilityCandidates,
    type SetupApiClient,
} from '../types';
import {
    audienceFrom,
    audienceOf,
    bytes,
    forgetAnswers,
    keepAnswers,
    KINDS,
    NAME_BYTES,
    noAnswers,
    readAnswers,
    STEPS,
    settled,
    SUMMARY_BYTES,
    type Answers,
    type Step,
} from './answers';
import { Apply } from './Apply';
import {
    applyChange,
    closeSetup,
    interrupted,
    isQuick,
    progressOf,
    readSnapshot,
    undoChanges,
    type Snapshot,
    type Work,
} from './changes';
import { Done } from './Done';
import { Quick } from './Quick';
import {
    AudienceQuestion,
    BooksQuestion,
    KindQuestion,
    NameQuestion,
    PageQuestion,
    RolesQuestion,
} from './Questions';
import { failureSentence } from './failures';
import { quickName, stepName } from './stepNames';

const question = (step: Step): { title: string; line: string } =>
    ({
        kind: {
            title: __('What kind of library is this?', 'free-library'),
            line: __(
                'Choose the one that comes closest. It decides what is asked next.',
                'free-library',
            ),
        },
        audience: {
            title: __('Who can see it?', 'free-library'),
            line: __('You can change this later in Settings.', 'free-library'),
        },
        name: {
            title: __('What is it called?', 'free-library'),
            line: __('The name stands at the top of the catalogue.', 'free-library'),
        },
        books: {
            title: __('Do you have books already?', 'free-library'),
            line: __(
                'Tick what applies, or nothing if you start with an empty library.',
                'free-library',
            ),
        },
        page: {
            title: __('Where does the catalogue live?', 'free-library'),
            line: __('People browse and search the books on a page of your site.', 'free-library'),
        },
        roles: {
            title: __('Who looks after it?', 'free-library'),
            line: __(
                'People keep their accounts. The role they have on this site gains what it may do in the library.',
                'free-library',
            ),
        },
        apply: {
            title: __('Check and apply', 'free-library'),
            line: '',
        },
    })[step];

const quickQuestion = (): { title: string; line: string } => ({
    title: __('Your library', 'free-library'),
    line: __('Two questions, and it is ready.', 'free-library'),
});

interface Server {
    snapshot: Snapshot;
    presets: PresetSchema;
}

export function GuidedSetup({
    client,
    onAdvanced,
    onFinished,
}: {
    client: SetupApiClient;
    onAdvanced: () => void;
    onFinished?: (() => void) | undefined;
}) {
    const { confirm } = useNotifications();
    const { catalogue_visibility: catalogueNow, access_visibility: accessNow } = useSettings();
    const owner = useManagementOwner(client);
    const isCurrent = owner.current;
    const [kept] = useState(readAnswers);
    const [answers, setAnswers] = useState<Answers>(kept?.answers ?? noAnswers);
    const [step, setStep] = useState<Step>(kept?.step ?? 'kind');
    const [server, setServer] = useState<Server | null>(null);
    const [pages, setPages] = useState<CataloguePageCandidates | null>(null);
    const [candidates, setCandidates] = useState<RoleCapabilityCandidates | null>(null);
    const [error, setError] = useState('');
    const [working, setWorking] = useState<Work | null>(null);
    const [checked, setChecked] = useState(false);
    const [refused, setRefused] = useState(0);
    const section = useRef<HTMLElement>(null);
    /** The pages or roles of the site did not load. */
    const [missed, setMissed] = useState(false);
    const [attempt, setAttempt] = useState(0);
    /** The catalogue's page once everything is applied and closed. */
    const [done, setDone] = useState<{ pageId: number | null } | null>(null);
    const heading = useRef<HTMLHeadingElement>(null);
    const moved = useRef(false);

    const change = (next: Partial<Answers>) => {
        setAnswers((before) => ({ ...before, ...next }));
        setError('');
    };
    useEffect(() => {
        if (!done) keepAnswers(answers, step);
    }, [answers, step, done]);

    const read = useCallback(async () => {
        const [snapshot, presets] = await Promise.all([readSnapshot(client), client.getPresets()]);
        if (!isCurrent()) return;
        setServer({ snapshot, presets });
        const { operation, presentation, state } = snapshot;
        // A library that was set up before starts from what it is.
        if (state.installation.setup_status === 'configured')
            setAnswers((before) => ({
                ...before,
                name: before.name || (presentation.presentation?.catalogue_name ?? ''),
                summary: before.summary || (presentation.presentation?.catalogue_summary ?? ''),
                audience: before.audience ?? audienceFrom(catalogueNow, accessNow),
            }));
        // Begun in another tab or browser: what was applied there is known from the server.
        const began = operation && KINDS.find((kind) => kind === operation.preset_id);
        if (began && progressOf(snapshot, { ...noAnswers(), kind: began }, presets).applied) {
            setStep('apply');
            setAnswers((before) => ({
                ...before,
                kind: began,
                // This tab may have an answer that is not the one another tab applied.
                audience:
                    before.setIn === operation.operation_id
                        ? before.audience
                        : (audienceFrom(catalogueNow, accessNow) ?? before.audience),
                name: presentation.presentation?.catalogue_name ?? before.name,
                summary: presentation.presentation?.catalogue_summary ?? before.summary,
            }));
        }
    }, [client, isCurrent, catalogueNow, accessNow]);

    const load = useCallback(async () => {
        setError('');
        try {
            await read();
        } catch (reason) {
            if (isCurrent()) setError(failureSentence(reason));
        }
    }, [read, isCurrent]);
    useEffect(() => {
        void load();
    }, [load]);

    // The pages and roles of the site, once a question is about them.
    const needsPages = (step === 'page' || step === 'apply') && !pages;
    const needsRoles =
        (step === 'roles' || step === 'apply') &&
        answers.kind !== null &&
        candidates?.preset_id !== answers.kind;
    useEffect(() => {
        if (!server || (!needsPages && !needsRoles)) return undefined;
        let wanted = true;
        void (async () => {
            try {
                if (needsPages) {
                    const found = await client.getCataloguePageCandidates();
                    if (wanted && isCurrent()) setPages(found);
                }
                if (needsRoles && answers.kind) {
                    const found = await client.getRoleCapabilityCandidates(answers.kind);
                    if (wanted && isCurrent()) setCandidates(found);
                }
            } catch (reason) {
                if (!wanted || !isCurrent()) return;
                setError(failureSentence(reason));
                setMissed(true);
            }
        })();
        return () => {
            wanted = false;
        };
    }, [server, needsPages, needsRoles, answers.kind, client, isCurrent, attempt]);

    useEffect(() => {
        if (!moved.current) return;
        moved.current = false;
        heading.current?.focus();
    }, [step, done]);

    // The first field that has to be put right.
    useEffect(() => {
        if (refused) section.current?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus();
    }, [refused]);

    const go = (next: Step) => {
        moved.current = true;
        setError('');
        setChecked(false);
        setStep(next);
    };

    if (!owner.valid)
        return (
            <p role="alert">
                {__('The session changed. Reload before managing setup.', 'free-library')}
            </p>
        );
    if (done) return <Done answers={answers} pageId={done.pageId} heading={heading} />;
    const failure = error && (
        <p
            role="alert"
            className="m-0 mb-5 rounded-md fl-bg-danger-surface p-4 text-sm fl-text-danger"
        >
            {error}
        </p>
    );
    if (!server)
        return error ? (
            <div>
                {failure}
                <button type="button" className={secondaryButtonClass} onClick={() => void load()}>
                    {__('Try again', 'free-library')}
                </button>
            </div>
        ) : (
            <LoadingStatus label={__('Loading…', 'free-library')} />
        );
    const { snapshot, presets } = server;
    const given = settled(answers, candidates, pages);
    const progress = progressOf(snapshot, answers, presets);
    const nameErrors = validatePublicPresentationDraft({
        catalogueName: answers.name,
        catalogueSummary: answers.summary,
    });
    const errors = {
        name: !nameErrors.catalogueName
            ? ''
            : answers.name.trim() === ''
              ? __('Give the library a name.', 'free-library')
              : bytes(answers.name) > NAME_BYTES
                ? __('This name is too long.', 'free-library')
                : __('Use plain text without links.', 'free-library'),
        summary: !nameErrors.catalogueSummary
            ? ''
            : answers.summary.trim() === ''
              ? __('Describe the library in a sentence.', 'free-library')
              : bytes(answers.summary) > SUMMARY_BYTES
                ? __('This description is too long.', 'free-library')
                : __('Use plain text without links.', 'free-library'),
    };
    const chosenRoles = Object.values(given.roles);
    /** What keeps a question from being answered, or nothing. */
    const missing = (of: Step): string => {
        switch (of) {
            case 'kind':
                return answers.kind ? '' : __('Choose a library type.', 'free-library');
            case 'audience':
                return audienceOf(answers, presets)
                    ? ''
                    : __('Choose who can see it.', 'free-library');
            case 'name':
                return errors.name || errors.summary;
            case 'roles':
                if (candidates?.preset_id !== answers.kind) return __('Loading…', 'free-library');
                if (chosenRoles.includes('')) return __('Choose a role for each.', 'free-library');
                return new Set(chosenRoles).size === chosenRoles.length
                    ? ''
                    : __('Choose a different role for each.', 'free-library');
            case 'page':
                return pages ? '' : __('Loading…', 'free-library');
            default:
                return '';
        }
    };
    const position = STEPS.indexOf(step);
    const locked = progress.applied || progress.undoing || progress.stuck;
    const quick = step !== 'kind' && isQuick(snapshot, answers);
    /** The questions this library is asked, with their names. */
    const listed: { step: Step; name: string }[] = isQuick(snapshot, answers)
        ? [
              { step: 'kind', name: stepName('kind') },
              { step: 'name', name: quickName() },
          ]
        : STEPS.map((each) => ({ step: each, name: stepName(each) }));
    const listedAt = quick ? 1 : position;

    const next = () => {
        const problem = missing(step);
        if (problem) {
            setChecked(true);
            if (step !== 'name') setError(problem);
            setRefused((times) => times + 1);
            return;
        }
        if (!isQuick(snapshot, answers)) return go(STEPS[position + 1] as Step);
        if (!answers.name) change({ name: __('My library', 'free-library') });
        go('name');
    };

    /** Do one thing on the server, and show what became of it either way. */
    const work = async (what: Work, task: () => Promise<void>) => {
        if (working) return;
        setWorking(what);
        setError('');
        try {
            await task();
        } catch (reason) {
            if (isCurrent()) setError(failureSentence(reason));
        }
        try {
            const fresh = await readSnapshot(client);
            if (isCurrent()) {
                setServer({ snapshot: fresh, presets });
                // The last page says what to do then.
                if (what === 'run' && fresh.run.status === 'stuck') setStep('apply');
            }
        } catch (reason) {
            if (isCurrent()) {
                setServer(null);
                setError(failureSentence(reason));
            }
        } finally {
            if (isCurrent()) setWorking(null);
        }
    };
    const { operation } = snapshot;
    const run = () => {
        if (errors.name) {
            setChecked(true);
            setRefused((times) => times + 1);
            return;
        }
        void work('run', async () => {
            const made = await client.runSetup({ type: 'personal_vault', name: answers.name });
            if (!isCurrent()) return;
            forgetAnswers();
            moved.current = true;
            setDone({ pageId: made.page?.id ?? null });
            onFinished?.();
        });
    };
    const undo = async () => {
        const what = __(
            'This takes back who can see the library, the permissions of the roles and the catalogue page. A page that was created becomes a draft. The library type, the name and the description stay. You can then change your answers and apply them again.',
            'free-library',
        );
        const agreed = await confirm({
            message: interrupted(operation)
                ? `${what} ${__(
                      'One change was interrupted. It is completed first, and then taken back with the others.',
                      'free-library',
                  )}`
                : what,
            confirmLabel: __('Undo the changes', 'free-library'),
        });
        if (agreed && operation) await work('undo', () => undoChanges(client, operation));
    };
    const finish = async () => {
        const agreed = await confirm({
            message: __(
                'After this the setup can no longer take its changes back. You change them in Settings instead.',
                'free-library',
            ),
            confirmLabel: __('Finish', 'free-library'),
        });
        if (!agreed || !operation) return;
        await work('finish', async () => {
            const pageId =
                (operation.command_version !== 1 && operation.catalogue_page?.page?.page_id) ||
                null;
            await closeSetup(client, operation);
            if (!isCurrent()) return;
            forgetAnswers();
            moved.current = true;
            setDone({ pageId });
            onFinished?.();
        });
    };

    const asked = { answers: given, presets, change };
    const { title, line } = quick ? quickQuestion() : question(step);
    return (
        <div className="flex flex-col gap-8 lg:flex-row lg:gap-12">
            <nav aria-label={__('Setup steps', 'free-library')} className="shrink-0 lg:w-60">
                <ol className="m-0 list-none space-y-1 p-0">
                    {listed.map(({ step: each, name }, index) => {
                        const before = index < listedAt;
                        const here = index === listedAt;
                        return (
                            <li
                                key={each}
                                className={`flex min-h-[44px] items-center gap-3 rounded-md px-3 text-sm ${
                                    here
                                        ? 'fl-bg-selection font-bold fl-text-text'
                                        : 'fl-text-muted'
                                }`}
                            >
                                <span
                                    aria-hidden="true"
                                    className="w-5 shrink-0 text-center tabular-nums"
                                >
                                    {before ? <Icon name="yes" /> : index + 1}
                                </span>
                                {before && !locked ? (
                                    <button
                                        type="button"
                                        className="min-h-[44px] text-start fl-text-link hover:underline"
                                        disabled={working !== null}
                                        onClick={() => go(each)}
                                    >
                                        {name}
                                    </button>
                                ) : (
                                    <span aria-current={here ? 'step' : undefined}>{name}</span>
                                )}
                            </li>
                        );
                    })}
                </ol>
                <button type="button" className={`${quietButtonClass} mt-4`} onClick={onAdvanced}>
                    {__('Advanced setup', 'free-library')}
                </button>
            </nav>
            <section ref={section} aria-labelledby="fl-setup-question" className="min-w-0 flex-1">
                <h2
                    id="fl-setup-question"
                    ref={heading}
                    tabIndex={-1}
                    className="m-0 text-2xl font-bold fl-text-text"
                >
                    {title}
                </h2>
                {line && <p className="m-0 mt-2 mb-6 max-w-2xl fl-text-muted">{line}</p>}
                {failure}
                {missed && (
                    <button
                        type="button"
                        className={`${secondaryButtonClass} mb-5`}
                        onClick={() => {
                            setMissed(false);
                            setError('');
                            setAttempt(attempt + 1);
                        }}
                    >
                        {__('Try again', 'free-library')}
                    </button>
                )}
                {step === 'kind' && <KindQuestion {...asked} />}
                {quick && (
                    <Quick
                        answers={answers}
                        change={change}
                        nameError={checked ? errors.name : ''}
                        page={(snapshot.run.page ?? snapshot.run.pages[0])?.title ?? ''}
                        working={working !== null}
                        onBack={locked ? null : () => go('kind')}
                        onDetails={() => {
                            change({ detailed: true });
                            go(progress.applied ? 'apply' : 'audience');
                        }}
                        onRun={run}
                    />
                )}
                {!quick && step === 'audience' && <AudienceQuestion {...asked} />}
                {!quick && step === 'name' && (
                    <NameQuestion
                        {...asked}
                        errors={checked ? errors : { name: '', summary: '' }}
                    />
                )}
                {!quick && step === 'books' && <BooksQuestion {...asked} />}
                {!quick && step === 'page' && <PageQuestion {...asked} pages={pages} />}
                {!quick && step === 'roles' && (
                    <RolesQuestion
                        {...asked}
                        candidates={candidates?.preset_id === answers.kind ? candidates : null}
                    />
                )}
                {!quick && step === 'apply' && (
                    <Apply
                        answers={given}
                        presets={presets}
                        pages={pages}
                        candidates={candidates}
                        progress={progress}
                        operation={operation}
                        incomplete={STEPS.find((each) => missing(each) !== '') ?? null}
                        working={working}
                        go={go}
                        onApply={(what) =>
                            void work(what, async () => {
                                const written = await applyChange(
                                    client,
                                    what,
                                    snapshot,
                                    given,
                                    presets,
                                );
                                if (isCurrent()) change(written);
                            })
                        }
                        onUndo={() => void undo()}
                        onFinish={() => void finish()}
                        onAdvanced={onAdvanced}
                    />
                )}
                {!quick && step !== 'apply' && (
                    <div className="mt-8 flex flex-wrap gap-3">
                        {position > 0 && (
                            <button
                                type="button"
                                className={secondaryButtonClass}
                                onClick={() => go(STEPS[position - 1] as Step)}
                            >
                                {__('Back', 'free-library')}
                            </button>
                        )}
                        <button type="button" className={primaryButtonClass} onClick={next}>
                            {__('Continue', 'free-library')}
                        </button>
                    </div>
                )}
            </section>
        </div>
    );
}
