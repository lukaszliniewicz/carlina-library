import type { APIFetchOptions } from '@wordpress/api-fetch';
import {
    captureManagementOwner,
    validateManagementBootstrap,
    type ManagementBootstrap,
} from '../utils/managementSession';
import { isLibraryReadSessionError } from '../utils/libraryReadRequest';
import { libraryRestTransport } from '../utils/libraryRestTransport';
import { isRecord } from './guards';
import type { SetupApiClient } from './types';
import {
    validateAdoptionAbandonCommand,
    validateAdoptionAbandonResult,
    validateAdoptionArchiveResult,
    validateAdoptionConfirmation,
    validateAdoptionFinalizeCommand,
    validateAdoptionFinalizeResult,
    validateAdoptionOperation,
    validateAdoptionStatus,
    validateCataloguePageCandidates,
    validateExposurePreview,
    validatePresetSchema,
    validatePublicPresentationState,
    validateRoleCapabilityCandidates,
    validateSetupRun,
    validateSetupState,
} from './validators';

type SetupFetcher = (options: APIFetchOptions<true>) => Promise<unknown>;

const SETUP_ENDPOINTS = {
    state: 'setup/state',
    presentation: 'setup/presentation',
    presets: 'setup/presets',
    exposurePreview: 'setup/exposure-preview',
    cataloguePageCandidates: 'setup/catalogue-page-candidates',
    roleCapabilityCandidates: 'setup/role-capability-candidates',
    adoptionStatus: 'setup/adoption',
    adoptionPreview: 'setup/adoption/preview',
    adoptionConfirm: 'setup/adoption/confirm',
    adoptionApplyVisibility: 'setup/adoption/apply-visibility',
    adoptionRollbackVisibility: 'setup/adoption/rollback-visibility',
    adoptionPrepareCataloguePage: 'setup/adoption/prepare-catalogue-page',
    adoptionApplyCataloguePage: 'setup/adoption/apply-catalogue-page',
    adoptionRollbackCataloguePage: 'setup/adoption/rollback-catalogue-page',
    adoptionArchiveDrifted: 'setup/adoption/archive-drifted',
    adoptionResumeVisibility: 'setup/adoption/resume-visibility',
    adoptionResumeCataloguePage: 'setup/adoption/resume-catalogue-page',
    adoptionPrepareRoleCapabilities: 'setup/adoption/prepare-role-capabilities',
    adoptionApplyRoleCapabilities: 'setup/adoption/apply-role-capabilities',
    adoptionRollbackRoleCapabilities: 'setup/adoption/rollback-role-capabilities',
    adoptionResumeRoleCapabilities: 'setup/adoption/resume-role-capabilities',
    adoptionFinalize: 'setup/adoption/finalize',
    adoptionAbandon: 'setup/adoption/abandon',
    run: 'setup/run',
} as const;
type SetupEndpoint = (typeof SETUP_ENDPOINTS)[keyof typeof SETUP_ENDPOINTS];
const SETUP_ENDPOINT_VALUES = new Set<string>(Object.values(SETUP_ENDPOINTS));

const invalidSetupResponseError = (): Error & { code: string } =>
    Object.assign(new Error('The setup response could not be verified.'), {
        code: 'free_library_setup_invalid_response',
    });

const setupUrl = (bootstrap: ManagementBootstrap, endpoint: SetupEndpoint): string => {
    if (!SETUP_ENDPOINT_VALUES.has(endpoint)) {
        throw new Error('Unsupported setup endpoint');
    }

    const parsed = new URL(bootstrap.rest_url);
    const restRoute = parsed.searchParams.get('rest_route');
    if (null !== restRoute) {
        const routeBase = restRoute.endsWith('/') ? restRoute : `${restRoute}/`;
        parsed.searchParams.set('rest_route', `${routeBase}${endpoint}`);
        return parsed.toString();
    }

    const base = bootstrap.rest_url.endsWith('/') ? bootstrap.rest_url : `${bootstrap.rest_url}/`;
    return new URL(endpoint, base).toString();
};

const setupSessionError = (): Error =>
    Object.assign(new Error('The setup session changed.'), {
        code: 'free_library_setup_session_changed',
    });

const request = async (
    fetcher: SetupFetcher | undefined,
    bootstrap: ManagementBootstrap,
    endpoint: SetupEndpoint,
    options: Omit<APIFetchOptions<true>, 'path' | 'url'> = {},
    query?: Record<string, string>,
): Promise<unknown> => {
    const url = new URL(setupUrl(bootstrap, endpoint));
    if (query) Object.entries(query).forEach(([key, value]) => url.searchParams.set(key, value));
    const headers = { 'X-WP-Nonce': bootstrap.rest_nonce };
    if (fetcher) return fetcher({ ...options, url: url.toString(), headers });
    const method = options.method ?? 'GET';
    if (method !== 'GET' && method !== 'POST' && method !== 'PUT')
        throw invalidSetupResponseError();
    const response = await libraryRestTransport({
        restUrl: bootstrap.rest_url,
        path: endpoint + (query ? `?${new URLSearchParams(query).toString()}` : ''),
        method,
        headers,
        ...(options.data === undefined ? {} : { data: options.data }),
        ...(options.signal === null || options.signal === undefined
            ? {}
            : { signal: options.signal }),
    });
    if (!response.ok) {
        const raw = response.data;
        const revision =
            isRecord(raw) && isRecord(raw.data) ? raw.data.current_revision : undefined;
        throw Object.assign(invalidSetupResponseError(), {
            status: response.status,
            ...(isRecord(raw) && typeof raw.code === 'string' ? { code: raw.code } : {}),
            data: {
                status: response.status,
                ...(typeof revision === 'number' && Number.isSafeInteger(revision) && revision >= 0
                    ? { current_revision: revision }
                    : {}),
            },
        });
    }
    return response.data;
};

export const createSetupApiClient = (
    bootstrap: ManagementBootstrap,
    fetcher?: SetupFetcher,
    owner?: () => boolean,
): SetupApiClient => {
    const captured = validateManagementBootstrap(bootstrap);
    if (!captured) throw invalidSetupResponseError();
    const matches = owner ?? captureManagementOwner(captured);
    let refused = false;
    const isCurrent = () => {
        if (!matches()) refused = true;
        return !refused;
    };
    const ownedRequest = async (
        endpoint: SetupEndpoint,
        options?: Omit<APIFetchOptions<true>, 'path' | 'url'>,
        query?: Record<string, string>,
    ): Promise<unknown> => {
        if (!isCurrent()) throw setupSessionError();
        try {
            const raw = await request(fetcher, captured, endpoint, options, query);
            if (!isCurrent()) throw setupSessionError();
            return raw;
        } catch (error) {
            if (isLibraryReadSessionError(error)) refused = true;
            throw error;
        }
    };
    return {
        isCurrent,
        getRun: async () => {
            const run = validateSetupRun(await ownedRequest(SETUP_ENDPOINTS.run));
            if (!run) throw invalidSetupResponseError();
            return run;
        },
        runSetup: async (answers) => {
            const run = validateSetupRun(
                await ownedRequest(SETUP_ENDPOINTS.run, { method: 'POST', data: answers }),
            );
            if (!run) throw invalidSetupResponseError();
            return run;
        },
        getState: async () => {
            const state = validateSetupState(await ownedRequest(SETUP_ENDPOINTS.state));
            if (!state) throw invalidSetupResponseError();
            return state;
        },
        getPresentation: async () => {
            const raw = await ownedRequest(SETUP_ENDPOINTS.presentation);
            const validated = validatePublicPresentationState(raw);
            if (!validated) throw invalidSetupResponseError();
            return validated;
        },
        getPresets: async () => {
            const presets = validatePresetSchema(await ownedRequest(SETUP_ENDPOINTS.presets));
            if (!presets) throw invalidSetupResponseError();
            return presets;
        },
        getCataloguePageCandidates: async () => {
            const raw = await ownedRequest(SETUP_ENDPOINTS.cataloguePageCandidates);
            const validated = validateCataloguePageCandidates(raw);
            if (!validated) throw invalidSetupResponseError();
            return validated;
        },
        getRoleCapabilityCandidates: async (presetId) => {
            if (!/^[a-z0-9][a-z0-9_-]{0,63}$/.test(presetId)) {
                throw invalidSetupResponseError();
            }
            const raw = await ownedRequest(
                SETUP_ENDPOINTS.roleCapabilityCandidates,
                { method: 'GET' },
                { preset_id: presetId },
            );
            const validated = validateRoleCapabilityCandidates(raw);
            if (!validated || validated.preset_id !== presetId) {
                throw invalidSetupResponseError();
            }
            return validated;
        },
        getAdoptionStatus: async () => {
            const raw = await ownedRequest(SETUP_ENDPOINTS.adoptionStatus);
            const validated = validateAdoptionStatus(raw);
            if (!validated) throw invalidSetupResponseError();
            return validated;
        },
        previewExposure: async (presetId, choices) => {
            const preview = validateExposurePreview(
                await ownedRequest(SETUP_ENDPOINTS.exposurePreview, {
                    method: 'POST',
                    data: { preset_id: presetId, exposure_choices: choices },
                }),
            );
            if (!preview) throw invalidSetupResponseError();
            return preview;
        },
        previewAdoption: async (command) => {
            const raw = await ownedRequest(SETUP_ENDPOINTS.adoptionPreview, {
                method: 'POST',
                data: command,
            });
            const validated = validateAdoptionOperation(raw);
            if (!validated || validated.command_version !== 1) {
                throw invalidSetupResponseError();
            }
            return validated;
        },
        confirmAdoption: async (command) => {
            const raw = await ownedRequest(SETUP_ENDPOINTS.adoptionConfirm, {
                method: 'POST',
                data: command,
            });
            const validated = validateAdoptionConfirmation(raw);
            if (!validated) throw invalidSetupResponseError();
            return validated;
        },
        applyAdoptionVisibility: async (command) => {
            const raw = await ownedRequest(SETUP_ENDPOINTS.adoptionApplyVisibility, {
                method: 'POST',
                data: command,
            });
            const validated = validateAdoptionOperation(raw);
            if (!validated || validated.command_version !== 1) {
                throw invalidSetupResponseError();
            }
            return validated;
        },
        rollbackAdoptionVisibility: async (command) => {
            const raw = await ownedRequest(SETUP_ENDPOINTS.adoptionRollbackVisibility, {
                method: 'POST',
                data: command,
            });
            const validated = validateAdoptionOperation(raw);
            if (!validated) throw invalidSetupResponseError();
            return validated;
        },
        prepareAdoptionCataloguePage: async (command) => {
            const raw = await ownedRequest(SETUP_ENDPOINTS.adoptionPrepareCataloguePage, {
                method: 'POST',
                data: command,
            });
            const validated = validateAdoptionOperation(raw);
            if (
                !validated ||
                (validated.command_version !== 2 && validated.command_version !== 3)
            ) {
                throw invalidSetupResponseError();
            }
            return validated;
        },
        applyAdoptionCataloguePage: async (command) => {
            const raw = await ownedRequest(SETUP_ENDPOINTS.adoptionApplyCataloguePage, {
                method: 'POST',
                data: command,
            });
            const validated = validateAdoptionOperation(raw);
            if (
                !validated ||
                (validated.command_version !== 2 && validated.command_version !== 3)
            ) {
                throw invalidSetupResponseError();
            }
            return validated;
        },
        rollbackAdoptionCataloguePage: async (command) => {
            const raw = await ownedRequest(SETUP_ENDPOINTS.adoptionRollbackCataloguePage, {
                method: 'POST',
                data: command,
            });
            const validated = validateAdoptionOperation(raw);
            if (
                !validated ||
                (validated.command_version !== 2 && validated.command_version !== 3)
            ) {
                throw invalidSetupResponseError();
            }
            return validated;
        },
        archiveDriftedAdoption: async (command) => {
            const raw = await ownedRequest(SETUP_ENDPOINTS.adoptionArchiveDrifted, {
                method: 'POST',
                data: command,
            });
            const validated = validateAdoptionArchiveResult(raw);
            if (!validated) throw invalidSetupResponseError();
            return validated;
        },
        finalizeAdoption: async (command) => {
            if (!validateAdoptionFinalizeCommand(command)) {
                throw invalidSetupResponseError();
            }
            const raw = await ownedRequest(SETUP_ENDPOINTS.adoptionFinalize, {
                method: 'POST',
                data: command,
            });
            const validated = validateAdoptionFinalizeResult(raw);
            if (!validated) throw invalidSetupResponseError();
            return validated;
        },
        abandonAdoption: async (command) => {
            if (!validateAdoptionAbandonCommand(command)) {
                throw invalidSetupResponseError();
            }
            const raw = await ownedRequest(SETUP_ENDPOINTS.adoptionAbandon, {
                method: 'POST',
                data: command,
            });
            const validated = validateAdoptionAbandonResult(raw);
            if (!validated) throw invalidSetupResponseError();
            return validated;
        },
        resumeAdoptionVisibility: async (command) => {
            const raw = await ownedRequest(SETUP_ENDPOINTS.adoptionResumeVisibility, {
                method: 'POST',
                data: command,
            });
            const validated = validateAdoptionOperation(raw);
            if (!validated) throw invalidSetupResponseError();
            return validated;
        },
        resumeAdoptionCataloguePage: async (command) => {
            const raw = await ownedRequest(SETUP_ENDPOINTS.adoptionResumeCataloguePage, {
                method: 'POST',
                data: command,
            });
            const validated = validateAdoptionOperation(raw);
            if (
                !validated ||
                (validated.command_version !== 2 && validated.command_version !== 3)
            ) {
                throw invalidSetupResponseError();
            }
            return validated;
        },
        prepareAdoptionRoleCapabilities: async (command) => {
            const raw = await ownedRequest(SETUP_ENDPOINTS.adoptionPrepareRoleCapabilities, {
                method: 'POST',
                data: command,
            });
            const validated = validateAdoptionOperation(raw);
            if (!validated || validated.command_version !== 3) {
                throw invalidSetupResponseError();
            }
            return validated;
        },
        applyAdoptionRoleCapabilities: async (command) => {
            const raw = await ownedRequest(SETUP_ENDPOINTS.adoptionApplyRoleCapabilities, {
                method: 'POST',
                data: command,
            });
            const validated = validateAdoptionOperation(raw);
            if (!validated || validated.command_version !== 3) {
                throw invalidSetupResponseError();
            }
            return validated;
        },
        rollbackAdoptionRoleCapabilities: async (command) => {
            const raw = await ownedRequest(SETUP_ENDPOINTS.adoptionRollbackRoleCapabilities, {
                method: 'POST',
                data: command,
            });
            const validated = validateAdoptionOperation(raw);
            if (!validated || validated.command_version !== 3) {
                throw invalidSetupResponseError();
            }
            return validated;
        },
        resumeAdoptionRoleCapabilities: async (command) => {
            const raw = await ownedRequest(SETUP_ENDPOINTS.adoptionResumeRoleCapabilities, {
                method: 'POST',
                data: command,
            });
            const validated = validateAdoptionOperation(raw);
            if (!validated || validated.command_version !== 3) {
                throw invalidSetupResponseError();
            }
            return validated;
        },
        replaceState: async (command) => {
            const state = validateSetupState(
                await ownedRequest(SETUP_ENDPOINTS.state, { method: 'PUT', data: command }),
            );
            if (!state) throw invalidSetupResponseError();
            return state;
        },
        replacePresentation: async (command) => {
            const raw = await ownedRequest(SETUP_ENDPOINTS.presentation, {
                method: 'PUT',
                data: command,
            });
            const validated = validatePublicPresentationState(raw);
            if (!validated) throw invalidSetupResponseError();
            return validated;
        },
    };
};
