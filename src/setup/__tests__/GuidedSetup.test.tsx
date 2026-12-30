/** The guided setup against a stand-in that keeps the server's rules: revisions, tokens and the order of the stages. */
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import type {
    AdoptionConfirmationCommand,
    AdoptionOperation,
    AdoptionOperationAny,
    AdoptionOperationV3,
    PresetDescriptor,
    PresetSchema,
    SetupApiClient,
    SetupRun,
    SetupState,
    Visibility,
} from '../types';
import { GuidedSetup } from '../wizard/GuidedSetup';

const mockConfirm = jest.fn<(asked: { message: string }) => Promise<boolean>>();
const mockSettings: Record<string, unknown> = {
    can_manage_settings: true,
    can_manage_sources: false,
    settings_url: 'http://localhost/site/?free_library_manage=1&tab=settings',
    // As the page was loaded after the first two changes.
    catalogue_visibility: 'public',
    access_visibility: 'members_only',
};
jest.mock('../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../contexts/NotificationsContext', () => {
    const value = {
        notify: () => undefined,
        confirm: (asked: { message: string }) => mockConfirm(asked),
    };
    return { useNotifications: () => value };
});

const ROLES = [
    { role_slug: 'administrator', role_name: 'Administrator' },
    { role_slug: 'editor', role_name: 'Editor' },
    { role_slug: 'subscriber', role_name: 'Subscriber' },
];
const PAGES = [
    { page_id: 12, title: 'Reading room' },
    { page_id: 15, title: 'Shelves' },
];
const TEMPLATES: Record<string, [string, string][]> = {
    personal_vault: [['owner', 'administrator']],
    private_circle: [
        ['owner', 'administrator'],
        ['members', 'subscriber'],
    ],
    family_library: [
        ['owner', 'administrator'],
        ['members', 'subscriber'],
    ],
    personal_publisher: [
        ['owner', 'administrator'],
        ['contributors', 'editor'],
    ],
    organization_library: [
        ['administrators', 'administrator'],
        ['managers', 'editor'],
        ['members', 'subscriber'],
    ],
};
const preset = (id: string, visibility: Visibility | null): PresetDescriptor => {
    const intent = {
        kind: visibility ? ('explicit_default' as const) : ('choice_required' as const),
        catalogue_visibility: visibility,
        access_visibility: visibility,
    };
    return {
        preset_id: id,
        label: id,
        identity_kind: id === 'organization_library' ? 'organization' : 'personal',
        compatibility_profile: 'neutral',
        application_posture: 'preview_only',
        accounts: { model: '', owner_policy: '' },
        collaboration: { model: '', sharing: '' },
        configuration_intent: intent,
        exposure_intent: intent,
        role_template_intent: { posture: '', templates: {} },
        deferred_capabilities: [],
        deferred_features: [],
    };
};
const PRESETS: PresetSchema = {
    schema_version: 1,
    metadata_only: true,
    application_posture: 'preview_only',
    preset_ids: Object.keys(TEMPLATES),
    presets: {
        personal_vault: preset('personal_vault', 'members_only'),
        private_circle: preset('private_circle', null),
        family_library: preset('family_library', 'members_only'),
        personal_publisher: preset('personal_publisher', 'public'),
        organization_library: preset('organization_library', null),
    },
};
const refuse = (code: string, status = 409) => Object.assign(new Error(code), { code, status });
const clean = { status: 'not_started' as const, reason_codes: [] };
const verified = { status: 'verified' as const, reason_codes: [] };

/** One site, with what the setup may change on it. */
class Site {
    state: SetupState = {
        schema_version: 1,
        command_version: 1,
        revision: 0,
        configuration_source: 'legacy',
        installation: {
            setup_status: 'legacy',
            compatibility_profile: 'legacy',
            identity: { kind: null, name: '', slug: '' },
        },
    };
    presentation: { catalogue_name: string; catalogue_summary: string } | null = null;
    operation: AdoptionOperationAny | null = null;
    exposure: unknown = 'as it was';
    roles: unknown = 'as they were';
    page: unknown = 'none';
    calls: string[] = [];
    /** Pages that show the catalogue already. */
    pages: { page_id: number; title: string }[] = [];
    /** The one that is set as the catalogue. */
    catalogue: number | null = null;
    /** Thrown by the call of this name, once. */
    fail: { call: string; error: Error } | null = null;
    private token = '';
    /** What was confirmed last and not carried out: the server takes nothing else then. */
    private issued: string | null = null;
    private made = 0;

    private called(name: string) {
        this.calls.push(name);
        if (this.fail?.call !== name) return;
        const { error } = this.fail;
        this.fail = null;
        throw error;
    }
    private bound(command: {
        expected_journal_revision: number;
        expected_operation_revision: number;
        operation_id: string;
    }): AdoptionOperationAny {
        const { operation } = this;
        if (
            !operation ||
            operation.operation_id !== command.operation_id ||
            operation.journal_revision !== command.expected_journal_revision ||
            operation.operation_revision !== command.expected_operation_revision
        )
            throw refuse('free_library_setup_adoption_operation_stale');
        return operation;
    }
    private next<T extends AdoptionOperationAny>(operation: T): T {
        const written = {
            ...operation,
            journal_revision: operation.journal_revision + 1,
            operation_revision: operation.operation_revision + 1,
        };
        this.operation = written;
        return written;
    }
    private step(operation: AdoptionOperationAny, id: string) {
        return operation.steps.map((each) =>
            each.step_id === id ? { ...each, status: 'verified' as const } : each,
        );
    }
    private spend(command: Parameters<SetupApiClient['applyAdoptionVisibility']>[0] | any) {
        const operation = this.bound(command);
        if (command.confirmation_token !== this.token) throw refuse('token');
        this.token = '';
        this.issued = null;
        const spent = { ...operation, status: 'awaiting_next_step' as const };
        return spent.command_version === 3 ? { ...spent, issued_action: null } : spent;
    }

    /** Whether the setup was finished, or is in a state nobody knows. */
    end: 'finished' | 'stuck' | null = null;
    /** What was asked of the setup in one go. */
    asked: unknown[] = [];
    /** Until when the setup in one go takes. */
    busy: Promise<void> = Promise.resolve();

    private standing(): SetupRun {
        const begun = this.operation || this.state.installation.setup_status === 'configured';
        const pages = this.pages.map(({ page_id: id, title }) => ({ id, title }));
        return {
            status: this.end ?? (begun ? 'begun' : 'open'),
            type: this.operation?.preset_id ?? null,
            name: this.presentation?.catalogue_name ?? null,
            page: this.end === 'finished' ? { id: 40, title: 'Catalogue' } : null,
            defaultPage: pages.find(({ id }) => id === this.catalogue) ?? pages[0] ?? null,
        };
    }

    client(): SetupApiClient {
        const served: Partial<SetupApiClient> = {
            isCurrent: () => true,
            getRun: async () => this.standing(),
            runSetup: async (answers) => {
                this.asked.push(answers);
                await this.busy;
                this.state = {
                    ...this.state,
                    installation: { ...this.state.installation, setup_status: 'configured' },
                };
                this.presentation = { catalogue_name: answers.name, catalogue_summary: 'Private.' };
                this.called('run');
                this.end = 'finished';
                return this.standing();
            },
            getState: async () => this.state,
            getPresets: async () => PRESETS,
            getPresentation: async () => ({
                schema_version: 1,
                command_version: 1,
                configured: this.presentation !== null,
                revision: this.presentation ? 1 : 0,
                presentation: this.presentation,
            }),
            getAdoptionStatus: async () => ({
                command_version: 1,
                journal_revision: 0,
                schema_version: 1,
                active_operation: this.operation,
                terminal_summaries: [],
            }),
            getCataloguePageCandidates: async () => ({
                schema_version: 1,
                candidates: this.pages,
                truncated: false,
            }),
            getRoleCapabilityCandidates: async (id) => ({
                schema_version: 1,
                preset_id: id,
                assignments: (TEMPLATES[id] ?? []).map(([key, role]) => ({
                    assignment_key: key,
                    template: role,
                    suggested_role_slug: role,
                    roles: ROLES,
                })),
                truncated: false,
                summary: { assignments: TEMPLATES[id]?.length ?? 0, roles: ROLES.length },
            }),
            replaceState: async (command) => {
                this.called('details');
                if (this.operation) throw refuse('operation_active');
                if (command.expected_revision !== this.state.revision) throw refuse('revision');
                this.state = {
                    ...this.state,
                    revision: this.state.revision + 1,
                    installation: command.installation,
                };
                return this.state;
            },
            replacePresentation: async ({ presentation }) => {
                if (!presentation.catalogue_name || !presentation.catalogue_summary)
                    throw refuse('invalid', 400);
                // The server tidies what it is sent.
                this.presentation = {
                    ...presentation,
                    catalogue_name: presentation.catalogue_name.replace(/ +/g, ' '),
                };
                return {
                    schema_version: 1,
                    command_version: 1,
                    configured: true,
                    revision: 1,
                    presentation: this.presentation,
                };
            },
            previewAdoption: async (command) => {
                this.called('preview');
                if (this.operation) throw refuse('free_library_setup_adoption_operation_busy');
                if (command.expected_setup_revision !== this.state.revision)
                    throw refuse('free_library_setup_adoption_setup_revision_conflict');
                this.made += 1;
                this.pending = command.exposure_choices;
                const operation: AdoptionOperation = {
                    apply_ready: false,
                    before_fingerprint: 'a'.repeat(64),
                    command_version: 1,
                    confirmation_posture: 'not_issued_preview_only',
                    expected_setup_revision: this.state.revision,
                    journal_revision: 1,
                    operation_id: `fl_adopt_${this.made}`,
                    operation_revision: 1,
                    plan_fingerprint: 'c'.repeat(64),
                    preset_id: command.preset_id,
                    reason_codes: [],
                    rollback: { status: 'not_available', reason_codes: [] },
                    schema_version: 1,
                    status: 'previewed',
                    steps: [
                        'installation_identity',
                        'exposure_visibility',
                        'role_capability_adoption',
                        'catalogue_page_configuration',
                    ].map((id) => ({ step_id: id, status: 'planned', reason_codes: [] })),
                    target_fingerprint: 'd'.repeat(64),
                    verification: clean,
                };
                this.operation = operation;
                return operation;
            },
            abandonAdoption: async (command) => {
                this.called('abandon');
                this.bound(command);
                this.issued = null;
                this.operation = null;
                return {} as never;
            },
            confirmAdoption: async (command: AdoptionConfirmationCommand) => {
                this.called(`confirm ${command.action}`);
                const operation = this.bound(command);
                if (this.issued && this.issued !== command.action) throw refuse('order');
                this.token = `token ${this.calls.length}`;
                this.issued = command.action;
                const issued = { ...operation, status: 'confirmation_issued' as const };
                return {
                    ...this.next(
                        issued.command_version === 3
                            ? { ...issued, issued_action: command.action }
                            : issued,
                    ),
                    confirmation_token: this.token,
                } as never;
            },
            applyAdoptionVisibility: async (command) => {
                this.called('apply visibility');
                const operation = this.spend(command);
                this.exposure = this.pending;
                return this.next({
                    ...operation,
                    steps: this.step(operation, 'exposure_visibility'),
                    rollback: { status: 'available', reason_codes: [] },
                    verification: verified,
                }) as AdoptionOperation;
            },
            rollbackAdoptionVisibility: async (command) => {
                this.called('undo visibility');
                const operation = this.spend(command);
                if (operation.rollback.status !== 'available') throw refuse('order');
                if (
                    operation.command_version === 3 &&
                    operation.role_capability.status !== 'rolled_back'
                )
                    throw refuse('order');
                this.exposure = 'as it was';
                return this.next({
                    ...operation,
                    rollback: { status: 'rolled_back', reason_codes: [] },
                });
            },
            prepareAdoptionRoleCapabilities: async (command) => {
                this.called('prepare roles');
                const operation = this.bound(command);
                if (operation.command_version !== 1 || this.issued) throw refuse('order');
                return this.next({
                    ...operation,
                    command_version: 3,
                    issued_action: null,
                    role_capability: {
                        assignments: command.role_assignments.map((each) => ({
                            ...each,
                            role_name:
                                ROLES.find((role) => role.role_slug === each.role_slug)
                                    ?.role_name ?? '',
                            template: each.assignment_key,
                            additions: ['read_books'],
                            progress: {
                                completed: 0,
                                changed: 0,
                                restored: 0,
                                pending: 1,
                                in_flight: false,
                            },
                            summary: { additions: 1 },
                            status: 'planned',
                            verification: clean,
                        })),
                        rollback: { status: 'not_available', reason_codes: [] },
                        status: 'planned',
                        summary: {
                            assignments: command.role_assignments.length,
                            additions: command.role_assignments.length,
                        },
                        verification: clean,
                    },
                } as AdoptionOperationV3);
            },
            applyAdoptionRoleCapabilities: async (command) => {
                this.called('apply roles');
                return this.roleStage(command, 'verified');
            },
            rollbackAdoptionRoleCapabilities: async (command) => {
                this.called('undo roles');
                return this.roleStage(command, 'rolled_back');
            },
            prepareAdoptionCataloguePage: async (command) => {
                this.called('prepare page');
                const operation = this.bound(command) as AdoptionOperationV3;
                if (
                    operation.role_capability?.status !== 'verified' ||
                    operation.catalogue_page ||
                    this.issued
                )
                    throw refuse('order');
                this.pending = command.page_choice;
                return this.next({
                    ...operation,
                    catalogue_page: {
                        choice: { kind: command.page_choice.kind },
                        page:
                            this.pages.find(
                                (each) =>
                                    command.page_choice.kind === 'use_existing' &&
                                    each.page_id === command.page_choice.page_id,
                            ) ?? null,
                        rollback: { status: 'not_available', reason_codes: [] },
                        status: 'planned',
                        verification: clean,
                    },
                });
            },
            applyAdoptionCataloguePage: async (command) => {
                this.called('apply page');
                const operation = this.spend(command) as AdoptionOperationV3;
                this.page = this.pending;
                const stage = operation.catalogue_page!;
                // The page that is the catalogue already is checked, and there is nothing to take back.
                const same = stage.page !== null && stage.page.page_id === this.catalogue;
                return this.next({
                    ...operation,
                    steps: this.step(operation, 'catalogue_page_configuration'),
                    rollback: { status: same ? 'available' : 'not_available', reason_codes: [] },
                    catalogue_page: {
                        choice: stage.choice,
                        page: stage.page ?? { page_id: 40, title: 'Catalogue' },
                        rollback: { status: same ? 'rolled_back' : 'available', reason_codes: [] },
                        status: 'verified',
                        verification: verified,
                    },
                });
            },
            rollbackAdoptionCataloguePage: async (command) => {
                this.called('undo page');
                const operation = this.spend(command) as AdoptionOperationV3;
                if (operation.catalogue_page?.rollback.status !== 'available')
                    throw refuse('order');
                this.page = 'none';
                return this.next({
                    ...operation,
                    rollback: { status: 'available', reason_codes: [] },
                    catalogue_page: {
                        ...(operation.catalogue_page as NonNullable<
                            AdoptionOperationV3['catalogue_page']
                        >),
                        rollback: { status: 'rolled_back', reason_codes: [] },
                        status: 'rolled_back',
                    },
                });
            },
            finalizeAdoption: async (command) => {
                this.called('close');
                this.bound(command);
                this.operation = null;
                return {} as never;
            },
        };
        return served as SetupApiClient;
    }
    private pending: unknown = null;
    private roleStage(command: any, status: 'verified' | 'rolled_back'): AdoptionOperationV3 {
        const operation = this.spend(command) as AdoptionOperationV3;
        const stage = operation.role_capability;
        const back = status === 'rolled_back';
        if (back && operation.catalogue_page?.rollback.status === 'available')
            throw refuse('order');
        this.roles = back
            ? 'as they were'
            : Object.fromEntries(
                  stage.assignments.map((each) => [each.assignment_key, each.role_slug]),
              );
        return this.next({
            ...operation,
            steps: this.step(operation, 'role_capability_adoption'),
            role_capability: {
                ...stage,
                status,
                rollback: { status: back ? 'rolled_back' : 'available', reason_codes: [] },
                verification: verified,
                assignments: stage.assignments.map((each) => ({
                    ...each,
                    status,
                    verification: verified,
                    progress: {
                        completed: 1,
                        changed: 1,
                        restored: back ? 1 : 0,
                        pending: 0,
                        in_flight: false,
                    },
                })),
            },
        });
    }
}

const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
let host: HTMLDivElement;
let root: ReturnType<typeof createRoot>;
let site: Site;
const advanced = jest.fn();
const finished = jest.fn();

const open = async () => {
    const client = site.client();
    await act(async () =>
        root.render(<GuidedSetup client={client} onAdvanced={advanced} onFinished={finished} />),
    );
};
const reopen = async () => {
    await act(async () => root.unmount());
    root = createRoot(host);
    await open();
};
const title = () => host.querySelector('h2')?.textContent;
const alerts = () => host.querySelector('[role="alert"]')?.textContent ?? '';
const buttons = () => [...host.querySelectorAll('button')];
const press = async (name: string) => {
    const button = buttons().find(
        (each) => (each.getAttribute('aria-label') ?? each.textContent) === name,
    );
    if (!button)
        throw new Error(`No button "${name}" among: ${buttons().map((b) => b.textContent)}`);
    await act(async () => button.click());
};
const pick = async (label: string) => {
    const found = [...host.querySelectorAll('label')].find((each) => each.textContent === label);
    if (!found) throw new Error(`No answer "${label}"`);
    await act(async () => found.click());
};
const type = async (label: string, value: string) => {
    const found = [...host.querySelectorAll('label')].find((each) => each.textContent === label);
    const field = host.querySelector<HTMLInputElement>(`[id="${found?.htmlFor}"]`)!;
    const setter = Object.getOwnPropertyDescriptor(Object.getPrototypeOf(field), 'value')!.set!;
    await act(async () => {
        setter.call(field, value);
        field.dispatchEvent(
            new Event(field instanceof HTMLSelectElement ? 'change' : 'input', { bubbles: true }),
        );
    });
};
/** Answer everything, up to the last page. */
const answerAll = async (kind = 'For an organisation') => {
    await pick(kind);
    await press('Continue');
    await pick('Anyone can find the books, and people who sign in read them');
    await press('Continue');
    await type('Name', 'The  Reading Room');
    await type('Short description', 'Books on groups.');
    await press('Continue');
    await press('Continue');
    await press('Continue');
    await press('Continue');
};
const APPLY = [
    'Apply: Save the name and the library type',
    'Apply: Set who can see it',
    'Apply: Give the roles their permissions in the library',
    'Apply: Publish the page “Catalogue”',
];
const offered = () =>
    buttons()
        .map((each) => each.getAttribute('aria-label') ?? '')
        .filter((label) => label.startsWith('Apply'));

beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    window.sessionStorage.clear();
    advanced.mockReset();
    finished.mockReset();
    delete mockSettings.invitations;
    mockConfirm.mockReset().mockResolvedValue(true);
    host = document.body.appendChild(document.createElement('div'));
    root = createRoot(host);
    site = new Site();
});
afterEach(async () => {
    await act(async () => root.unmount());
    host.remove();
});

test('every answer is asked for before anything changes, and each change is applied by itself', async () => {
    await open();
    await press('Continue');
    expect(alerts()).toBe('Choose a library type.');
    await answerAll();
    expect(title()).toBe('Check and apply');
    expect(site.calls).toEqual([]);
    expect(host.textContent).toContain('Who looks after the catalogue: Editor');

    expect(offered()).toEqual([APPLY[0]]);
    await press(APPLY[0]!);
    // Written as the server tidied it, and still recognised as saved.
    expect(site.presentation?.catalogue_name).toBe('The Reading Room');
    expect(site.state.installation.identity.kind).toBe('organization');
    expect(site.exposure).toBe('as it was');

    expect(offered()).toEqual([APPLY[1]]);
    await press(APPLY[1]!);
    expect(site.exposure).toEqual({
        catalogue_visibility: 'public',
        access_visibility: 'members_only',
    });
    expect(site.roles).toBe('as they were');

    expect(offered()).toEqual([APPLY[2]]);
    await press(APPLY[2]!);
    expect(site.roles).toEqual({
        administrators: 'administrator',
        managers: 'editor',
        members: 'subscriber',
    });
    expect(buttons().some((each) => each.textContent === 'Finish')).toBe(false);

    await press(APPLY[3]!);
    expect(site.page).toEqual({ kind: 'create_new' });
    expect(offered()).toEqual([]);
    expect(finished).not.toHaveBeenCalled();
    mockConfirm.mockResolvedValueOnce(false);
    await press('Finish');
    expect(site.operation).not.toBeNull();
    await press('Finish');
    expect(finished).toHaveBeenCalled();
    expect(title()).toBe('The Reading Room is ready');
    expect(site.operation).toBeNull();
    expect([...host.querySelectorAll('a')].map((each) => each.getAttribute('href'))).toEqual([
        'http://localhost/site/?page_id=40',
    ]);
    expect(window.sessionStorage.length).toBe(0);
});

const links = () => [...host.querySelectorAll('a')].map((each) => each.textContent);
/** Every question, for a library that needs only two. */
const decideAll = async () => {
    await pick('Just for me');
    await press('Continue');
    await press('Decide everything myself');
};

test('a library for one person is ready after two questions and one button', async () => {
    await open();
    await pick('Just for me');
    await press('Continue');
    expect(title()).toBe('Your library');
    expect(host.querySelectorAll('nav li')).toHaveLength(2);
    expect(host.textContent).toContain('a page of its own, “Catalogue”');
    await type('Name', '');
    await press('Set up my library');
    expect(host.textContent).toContain('Give the library a name.');
    expect(host.querySelector('input')?.matches(':focus')).toBe(true);
    expect(site.asked).toEqual([]);
    await type('Name', 'Mine');
    await pick('A Nextcloud');
    await press('Set up my library');
    expect(site.asked).toEqual([{ type: 'personal_vault', name: 'Mine' }]);
    expect(site.calls).toEqual(['run']);
    expect(mockConfirm).not.toHaveBeenCalled();
    expect(title()).toBe('Mine is ready');
    expect(buttons().map((each) => each.textContent)).toEqual([
        'Connect your Nextcloud',
        'Connect an assistant',
    ]);
    expect(links()).toEqual(['Open the catalogue']);
    expect(finished).toHaveBeenCalledTimes(1);
    expect(window.sessionStorage.length).toBe(0);
});

test('it has a name to begin with, and says which page the catalogue has', async () => {
    site.pages = PAGES;
    await open();
    await pick('Just for me');
    await press('Continue');
    expect(host.querySelector('input')?.value).toBe('My library');
    expect(host.textContent).toContain(`The catalogue opens on the page “${PAGES[0]!.title}”.`);
    site.catalogue = PAGES[1]!.page_id;
    await reopen();
    expect(host.textContent).toContain(`The catalogue opens on the page “${PAGES[1]!.title}”.`);
});

test('the name stands still while the library is set up', async () => {
    let ready = () => {};
    site.busy = new Promise((resolve) => (ready = resolve));
    await open();
    await pick('Just for me');
    await press('Continue');
    await press('Set up my library');
    expect(buttons().some((each) => each.textContent === 'Setting up…')).toBe(true);
    expect(host.querySelector('input')?.readOnly).toBe(true);
    await act(async () => ready());
    expect(title()).toBe('My library is ready');
});

test('answers from before there was a short way keep all of their questions', async () => {
    await open();
    await pick('Just for me');
    await press('Continue');
    const kept = JSON.parse(window.sessionStorage.getItem('free-library-guided-setup')!);
    delete kept.answers.detailed;
    window.sessionStorage.setItem('free-library-guided-setup', JSON.stringify(kept));
    await reopen();
    expect(host.querySelectorAll('nav li')).toHaveLength(7);
});

test('a setup that broke off goes on with the same button, also after the page was left', async () => {
    await open();
    await pick('Just for me');
    await press('Continue');
    await type('Name', 'Mine');
    site.fail = { call: 'run', error: refuse('down', 503) };
    await press('Set up my library');
    expect(alerts()).toBe('That did not work. Try again in a moment.');
    expect(title()).toBe('Your library');
    await reopen();
    expect(title()).toBe('Your library');
    expect(host.querySelector('input')?.value).toBe('Mine');
    await press('Set up my library');
    expect(site.asked).toHaveLength(2);
    expect(title()).toBe('Mine is ready');
});

test('a state that nobody knows leads to the advanced setup', async () => {
    await open();
    await pick('Just for me');
    await press('Continue');
    site.fail = { call: 'run', error: refuse('free_library_setup_stuck') };
    site.end = 'stuck';
    await press('Set up my library');
    await press('Open the advanced setup');
    expect(advanced).toHaveBeenCalled();
});

test('a library that is set up already is asked everything', async () => {
    site.end = 'finished';
    await open();
    await pick('Just for me');
    await press('Continue');
    expect(title()).toBe('Who can see it?');
    expect(host.querySelectorAll('nav li')).toHaveLength(7);
});

test('a kind that leaves no choice is told, and sent as the default of the server', async () => {
    await open();
    await decideAll();
    expect(host.querySelectorAll('input[type="radio"]')).toHaveLength(0);
    expect(host.textContent).toContain('A library just for you is private');
    expect(host.textContent).toContain('Sign in to see the books.');
    await press('Continue');
    await type('Name', 'Mine');
    await type('Short description', 'Novels.');
    for (let left = 4; left > 0; left -= 1) await press('Continue');
    await press(APPLY[0]!);
    await press(APPLY[1]!);
    expect(site.exposure).toEqual({});
});

test.each([
    ['For me and people I let in', false, true],
    // BuddyPress, a host or a network of sites takes people in there.
    ['For me and people I let in', undefined, false],
    ['For an organisation', false, false],
])('%s, invitations %s: told that people can be invited: %s', async (kind, possible, told) => {
    if (possible !== undefined) mockSettings.invitations = possible;
    await open();
    await answerAll(kind);
    expect(title()).toBe('Check and apply');
    expect(host.textContent?.includes('You can invite people with a link.')).toBe(told);
});

test.each([
    ['false', false, true],
    ['undefined', undefined, false],
])(
    'a family is told who sees it and what it sets, invitations %s',
    async (_name, possible, invited) => {
        if (possible !== undefined) mockSettings.invitations = possible;
        await open();
        expect(host.textContent).toContain('For a family or a household');
        expect(host.textContent).toContain('Some books for all, and everybody can keep their own.');
        await pick('For a family or a household');
        await press('Continue');
        expect(title()).toBe('Who can see it?');
        expect(host.querySelectorAll('input[type="radio"]')).toHaveLength(0);
        expect(host.textContent).toContain('A family’s library is for people with an account');
        expect(host.textContent).not.toContain('just for you');
        expect(host.textContent).toContain('Sign in to see the books.');
        await press('Continue');
        await type('Name', 'Our home');
        await type('Short description', 'Books for all of us.');
        for (let left = 4; left > 0; left -= 1) await press('Continue');
        expect(title()).toBe('Check and apply');
        expect(host.textContent?.includes('You can invite people with a link.')).toBe(invited);
        expect(host.textContent).toContain('People can keep books of their own.');
        await press(APPLY[0]!);
        await press(APPLY[1]!);
        expect(site.exposure).toEqual({});
    },
);

test('a name is needed, in plain text', async () => {
    await open();
    await decideAll();
    await press('Continue');
    await type('Name', '');
    await press('Continue');
    expect(title()).toBe('What is it called?');
    expect(host.textContent).toContain('Give the library a name.');
    expect(host.querySelector('input')?.matches(':focus')).toBe(true);
    await type('Name', 'See https://example.org');
    expect(host.textContent).toContain('Use plain text without links.');
    await type('Name', 'é'.repeat(96));
    expect(host.textContent).toContain('This name is too long.');
    await type('Name', 'Fine');
    await press('Continue');
    expect(host.textContent).toContain('Describe the library in a sentence.');
    await type('Short description', 'Novels and\nplays.');
    expect(host.querySelector('textarea')?.value).toBe('Novels and plays.');
    await press('Continue');
    expect(title()).toBe('Do you have books already?');
});

test('two groups cannot have one role', async () => {
    await open();
    await answerAll();
    await press('Change: Who looks after it');
    await type('Who takes part', 'editor');
    await press('Continue');
    expect(alerts()).toBe('Choose a different role for each.');
    await type('Who takes part', 'subscriber');
    await press('Continue');
    expect(title()).toBe('Check and apply');
});

test('everything is taken back in the reverse order, and can then be applied again with other answers', async () => {
    site.pages = PAGES;
    await open();
    await answerAll();
    // The page that shows the catalogue already is taken unless somebody wants a new one.
    expect(host.textContent).toContain('Reading room');
    await press('Change: Catalogue page');
    await pick('Create a new page');
    await press('Continue');
    await press('Continue');
    for (const label of APPLY) await press(label);
    expect(buttons().some((each) => each.textContent === 'Change')).toBe(false);
    site.calls = [];
    mockConfirm.mockResolvedValueOnce(false);
    await press('Undo the changes');
    expect(site.calls).toEqual([]);
    await press('Undo the changes');
    expect(site.calls.filter((call) => !call.startsWith('confirm'))).toEqual([
        'undo page',
        'undo roles',
        'undo visibility',
        'close',
    ]);
    expect([site.exposure, site.roles, site.page]).toEqual(['as it was', 'as they were', 'none']);
    await press('Change: Catalogue page');
    await pick('Use a page that shows the catalogue already');
    await type('Page', '15');
    await press('Continue');
    await press('Continue');
    expect(offered()).toEqual([APPLY[1]]);
    await press(APPLY[1]!);
    await press(APPLY[2]!);
    await press('Apply: Use this page for the catalogue');
    expect(site.page).toEqual({ kind: 'use_existing', page_id: 15 });
});

test('an undo that fails half way only goes on', async () => {
    await open();
    await answerAll();
    for (const label of APPLY) await press(label);
    site.fail = { call: 'undo roles', error: refuse('broken', 500) };
    await press('Undo the changes');
    expect(alerts()).toBe('That did not work. Try again in a moment.');
    expect(site.page).toBe('none');
    expect(offered()).toEqual([]);
    await press('Undo the rest');
    expect([site.exposure, site.roles, site.operation]).toEqual([
        'as it was',
        'as they were',
        null,
    ]);
    expect(offered()).toEqual([APPLY[1]]);
});

test.each([
    ['apply roles', 2],
    ['apply page', 3],
])('a confirmed change that never arrived does not block the undo: %s', async (call, before) => {
    await open();
    await answerAll();
    for (const label of APPLY.slice(0, before)) await press(label);
    site.fail = { call, error: refuse('offline', 0) };
    await press(APPLY[before]!);
    expect(alerts()).not.toBe('');
    await press('Undo the changes');
    expect(mockConfirm.mock.lastCall?.[0].message).toContain('One change was interrupted.');
    expect(alerts()).toBe('');
    expect([site.exposure, site.roles, site.page, site.operation]).toEqual([
        'as it was',
        'as they were',
        'none',
        null,
    ]);
});

test.each([
    ['undo visibility', 2],
    ['undo roles', 3],
])('an undo that never arrived is not taken for a setup that goes on: %s', async (call, before) => {
    await open();
    await answerAll();
    for (const label of APPLY.slice(0, before)) await press(label);
    site.fail = { call, error: refuse('offline', 0) };
    await press('Undo the changes');
    expect(offered()).toEqual([]);
    await press('Undo the rest');
    expect(alerts()).toBe('');
    expect([site.exposure, site.roles, site.operation]).toEqual([
        'as it was',
        'as they were',
        null,
    ]);
});

test('going back to the first library type keeps its roles filled', async () => {
    await open();
    await answerAll();
    await press('Library type');
    await pick('Just for me');
    await pick('For an organisation');
    for (let left = 6; left > 0; left -= 1) await press('Continue');
    expect(title()).toBe('Check and apply');
    expect(host.textContent).toContain('Who looks after the catalogue: Editor');
});

test('a library that was set up before starts from what it is', async () => {
    site.pages = PAGES;
    site.state = {
        ...site.state,
        revision: 3,
        installation: {
            setup_status: 'configured',
            compatibility_profile: 'neutral',
            identity: { kind: 'organization', name: 'Before', slug: 'before' },
        },
    };
    site.presentation = { catalogue_name: 'Before', catalogue_summary: 'As it was.' };
    await open();
    await pick('For an organisation');
    for (let left = 6; left > 0; left -= 1) await press('Continue');
    expect(title()).toBe('Check and apply');
    expect(host.textContent).toContain(
        'Anyone can find the books, and people who sign in read them',
    );
    expect(host.textContent).toContain('As it was.');
    // Its own page is kept, and what is right already is not applied again.
    expect(host.textContent).toContain('Reading room');
    expect(offered()).toEqual([APPLY[1]]);
    expect(site.calls).toEqual([]);
});

test.each(['finish', 'undo'])(
    'a page that is the catalogue already is checked, not undone: %s',
    async (end) => {
        site.pages = PAGES;
        site.catalogue = 12;
        await open();
        await answerAll();
        for (const label of APPLY.slice(0, 3)) await press(label);
        await press('Apply: Use this page for the catalogue');
        expect(offered()).toEqual([]);
        expect(host.textContent).not.toContain('taken back only in part');
        await press(end === 'finish' ? 'Finish' : 'Undo the changes');
        expect(alerts()).toBe('');
        expect(site.operation).toBeNull();
        expect(site.roles === 'as they were').toBe(end === 'undo');
        expect(mockConfirm.mock.lastCall?.[0].message).not.toContain('interrupted');
    },
);

test('the page that was recorded is shown and used, whatever this tab answered', async () => {
    site.pages = PAGES;
    await open();
    await answerAll();
    for (const label of APPLY.slice(0, 3)) await press(label);
    site.fail = { call: 'apply page', error: refuse('offline', 0) };
    await press('Apply: Use this page for the catalogue');
    const kept = JSON.parse(window.sessionStorage.getItem('free-library-guided-setup')!);
    kept.answers.page = { kind: 'create_new' };
    window.sessionStorage.setItem('free-library-guided-setup', JSON.stringify(kept));
    await reopen();
    expect(host.textContent).not.toContain('A new page');
    expect(host.textContent).toContain('Reading room');
    await press('Apply: Use this page for the catalogue');
    expect(site.page).toEqual({ kind: 'use_existing', page_id: 12 });
});

test('who can see it is what was applied, also by another tab', async () => {
    const signIn = 'Anyone can find the books, and people who sign in read them';
    const members = 'Only people who sign in can find and read the books';
    await open();
    await answerAll();
    await press('Change: Who can see it');
    await pick(members);
    for (let left = 5; left > 0; left -= 1) await press('Continue');
    await press(APPLY[0]!);
    await press(APPLY[1]!);
    // Applied here, so the answer holds, although this page was loaded before.
    await reopen();
    expect(host.textContent).toContain(members);
    const kept = JSON.parse(window.sessionStorage.getItem('free-library-guided-setup')!);
    kept.answers.setIn = null;
    window.sessionStorage.setItem('free-library-guided-setup', JSON.stringify(kept));
    await reopen();
    expect(host.textContent).toContain(signIn);
    expect(host.textContent).not.toContain(members);
});

test('a page that is gone is not chosen any more', async () => {
    site.pages = PAGES;
    await open();
    await answerAll();
    await press('Change: Catalogue page');
    await pick('Use a page that shows the catalogue already');
    await type('Page', '15');
    const kept = window.sessionStorage.getItem('free-library-guided-setup')!;
    window.sessionStorage.setItem('free-library-guided-setup', kept.replace('15', '99'));
    await reopen();
    expect(host.querySelector('select')?.value).toBe('12');
});

test('roles that did not load can be asked for again, without losing an answer', async () => {
    const client = site.client();
    const { getRoleCapabilityCandidates: read } = client;
    let broken = true;
    client.getRoleCapabilityCandidates = async (id) => {
        if (broken) throw refuse('broken', 500);
        return read(id);
    };
    await act(async () => root.render(<GuidedSetup client={client} onAdvanced={advanced} />));
    await answerAll();
    expect(title()).toBe('Who looks after it?');
    broken = false;
    await press('Try again');
    await press('Continue');
    expect(title()).toBe('Check and apply');
    expect(host.textContent).toContain('Who looks after the catalogue: Editor');
});

test('a finished setup stays finished when the site cannot be read right after', async () => {
    const client = site.client();
    const { getState } = client;
    await act(async () => root.render(<GuidedSetup client={client} onAdvanced={advanced} />));
    await answerAll();
    for (const label of APPLY) await press(label);
    client.getState = async () => {
        if (!site.operation) throw refuse('broken', 500);
        return getState();
    };
    await press('Finish');
    expect(title()).toBe('The Reading Room is ready');
});

test('a change that fails can be tried again, from where the server stands', async () => {
    await open();
    await answerAll();
    await press(APPLY[0]!);
    site.fail = { call: 'apply visibility', error: refuse('broken', 500) };
    await press(APPLY[1]!);
    expect(alerts()).toBe('That did not work. Try again in a moment.');
    await press(APPLY[1]!);
    expect(alerts()).toBe('');
    site.fail = { call: 'confirm apply_role_capabilities', error: refuse('broken', 500) };
    await press(APPLY[2]!);
    await press(APPLY[2]!);
    expect(site.calls.filter((call) => call === 'prepare roles')).toHaveLength(1);
    expect(site.roles).not.toBe('as they were');
});

test('the page can be left at any time: answers stay with the tab, changes with the server', async () => {
    await open();
    await pick('For an organisation');
    await press('Continue');
    await reopen();
    expect(title()).toBe('Who can see it?');
    await press('Back');
    await answerAll();
    await press(APPLY[0]!);
    await press(APPLY[1]!);
    await reopen();
    expect(offered()).toEqual([APPLY[2]]);
    // In another browser the answers are gone, but not what was applied.
    window.sessionStorage.clear();
    await reopen();
    expect(title()).toBe('Check and apply');
    expect(host.textContent).toContain('The Reading Room');
    expect(host.textContent).toContain(
        'Anyone can find the books, and people who sign in read them',
    );
    expect(offered()).toEqual([APPLY[2]]);
});

test('a state it has no answer to is left to the advanced setup', async () => {
    await open();
    await answerAll();
    await press(APPLY[0]!);
    await press(APPLY[1]!);
    site.operation = { ...site.operation!, status: 'applying' };
    await reopen();
    expect(host.textContent).toContain('A change was interrupted');
    expect(offered()).toEqual([]);
    await press('Open the advanced setup');
    expect(advanced).toHaveBeenCalled();
});

test('a page that did not load is told, and loaded on request', async () => {
    const client = site.client();
    let broken = true;
    const { getState } = client;
    client.getState = async () => {
        if (broken) throw refuse('broken', 500);
        return getState();
    };
    await act(async () => root.render(<GuidedSetup client={client} onAdvanced={advanced} />));
    expect(alerts()).not.toBe('');
    broken = false;
    await press('Try again');
    expect(title()).toBe('What kind of library is this?');
});

test('the end leads to the books somebody has, or says what the host has to allow first', async () => {
    const finish = async () => {
        await open();
        await decideAll();
        await press('Continue');
        await type('Name', 'Mine');
        await type('Short description', 'Novels.');
        await press('Continue');
        await pick('A Nextcloud');
        await pick('S3 storage');
        await press('Continue');
        await press('Continue');
        await press('Continue');
        for (const label of APPLY) await press(label);
        await press('Finish');
    };
    await finish();
    for (const connect of ['Connect your Nextcloud', 'Connect S3 storage']) {
        await press(connect);
        expect(host.querySelector('h2')?.textContent).toBe(connect);
        expect(host.querySelector('code')?.textContent).toContain('CARLINA_LIBRARY_SECRETS_KEY');
        await press('Back');
    }
    await act(async () => root.unmount());
    root = createRoot(host);
    site = new Site();
    mockSettings.can_manage_sources = true;
    try {
        await finish();
        expect(host.querySelector('a')?.getAttribute('href')).toBe(
            'http://localhost/site/?free_library_manage=1&tab=sources',
        );
    } finally {
        mockSettings.can_manage_sources = false;
    }
});
