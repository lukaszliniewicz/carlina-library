import { useEffect, useRef, useState } from '@wordpress/element';
import {
    adoptionErrorMessage,
    cataloguePageErrorMessage,
    type AdoptionOperationAny,
    type CataloguePageCandidate,
    type RoleCapabilityCandidates,
    type SetupApiClient,
} from './types';

interface CandidateInputs {
    client: SetupApiClient;
    isCurrent: () => boolean;
    cataloguePageStageAvailable: boolean;
    roleCapabilityStageAvailable: boolean;
    currentAdoptionOperation: AdoptionOperationAny | null;
}

/** Candidate reads and suggested role choices share the existing adoption-stage lifetime. */
export function useAdoptionCandidates({
    client,
    isCurrent,
    cataloguePageStageAvailable,
    roleCapabilityStageAvailable,
    currentAdoptionOperation,
}: CandidateInputs) {
    const [cataloguePageCandidates, setCataloguePageCandidates] = useState<
        CataloguePageCandidate[]
    >([]);
    const [cataloguePageCandidatesTruncated, setCataloguePageCandidatesTruncated] = useState(false);
    const [cataloguePageCandidatesStatus, setCataloguePageCandidatesStatus] = useState<
        'idle' | 'loading' | 'ready' | 'error'
    >('idle');
    const [cataloguePageErrorText, setCataloguePageErrorText] = useState('');
    const [cataloguePageAttempt, setCataloguePageAttempt] = useState(0);
    const [roleCapabilityCandidates, setRoleCapabilityCandidates] =
        useState<RoleCapabilityCandidates | null>(null);
    const [roleCapabilityCandidatesStatus, setRoleCapabilityCandidatesStatus] = useState<
        'idle' | 'loading' | 'ready' | 'error'
    >('idle');
    const [roleCapabilityErrorText, setRoleCapabilityErrorText] = useState('');
    const [roleAssignments, setRoleAssignments] = useState<Record<string, string>>({});
    const cataloguePageRequest = useRef(0);
    const roleCapabilityRequest = useRef(0);
    // The matrix the administrator's selections were initialised from; a
    // mere status refresh reparses the operation but keeps this signature.
    const roleMatrixSignature = useRef('');
    // Read the operation through stable values: a refreshed status is a new
    // object with the same operation, and must not redo the candidate read.
    const operationId = currentAdoptionOperation?.operation_id ?? '';
    const operationRevision = currentAdoptionOperation?.operation_revision ?? 0;
    const operationPresetId = currentAdoptionOperation?.preset_id ?? '';
    useEffect(
        () => () => {
            cataloguePageRequest.current += 1;
            roleCapabilityRequest.current += 1;
        },
        [],
    );

    useEffect(() => {
        if (!isCurrent()) return undefined;
        if (!cataloguePageStageAvailable) {
            cataloguePageRequest.current += 1;
            setCataloguePageCandidatesStatus('idle');
            setCataloguePageCandidates([]);
            setCataloguePageCandidatesTruncated(false);
            return;
        }
        const requestNumber = ++cataloguePageRequest.current;
        setCataloguePageCandidatesStatus('loading');
        setCataloguePageErrorText('');
        void client
            .getCataloguePageCandidates()
            .then((result) => {
                if (!isCurrent() || requestNumber !== cataloguePageRequest.current) {
                    return;
                }
                setCataloguePageCandidates(result.candidates);
                setCataloguePageCandidatesTruncated(result.truncated);
                setCataloguePageCandidatesStatus('ready');
            })
            .catch((error: unknown) => {
                if (!isCurrent() || requestNumber !== cataloguePageRequest.current) {
                    return;
                }
                setCataloguePageCandidatesStatus('error');
                setCataloguePageErrorText(cataloguePageErrorMessage(error, 'candidates'));
            });
        return undefined;
    }, [cataloguePageAttempt, cataloguePageStageAvailable, client, isCurrent]);

    useEffect(() => {
        if (!isCurrent()) return undefined;
        if (!roleCapabilityStageAvailable || !operationId) {
            roleCapabilityRequest.current += 1;
            roleMatrixSignature.current = '';
            setRoleCapabilityCandidatesStatus('idle');
            setRoleCapabilityCandidates(null);
            setRoleCapabilityErrorText('');
            setRoleAssignments({});
            return;
        }
        const requestNumber = ++roleCapabilityRequest.current;
        setRoleCapabilityCandidatesStatus('loading');
        setRoleCapabilityErrorText('');
        void client
            .getRoleCapabilityCandidates(operationPresetId)
            .then((result) => {
                if (!isCurrent() || requestNumber !== roleCapabilityRequest.current) {
                    return;
                }
                setRoleCapabilityCandidates(result);
                const signature = `${result.preset_id}|${result.assignments
                    .map(
                        (assignment) =>
                            `${assignment.assignment_key}:${assignment.suggested_role_slug}`,
                    )
                    .join(',')}`;
                if (roleMatrixSignature.current !== signature) {
                    roleMatrixSignature.current = signature;
                    const nextAssignments: Record<string, string> = {};
                    const used = new Set<string>();
                    for (const assignment of result.assignments) {
                        const suggested = assignment.suggested_role_slug;
                        if (suggested && !used.has(suggested)) {
                            nextAssignments[assignment.assignment_key] = suggested;
                            used.add(suggested);
                        }
                    }
                    setRoleAssignments(nextAssignments);
                }
                setRoleCapabilityCandidatesStatus('ready');
            })
            .catch((error: unknown) => {
                if (!isCurrent() || requestNumber !== roleCapabilityRequest.current) {
                    return;
                }
                setRoleCapabilityCandidatesStatus('error');
                setRoleCapabilityErrorText(adoptionErrorMessage(error, 'role_candidates'));
            });
        return undefined;
    }, [
        client,
        operationId,
        operationPresetId,
        operationRevision,
        roleCapabilityStageAvailable,
        isCurrent,
    ]);

    return {
        cataloguePageCandidates,
        cataloguePageCandidatesTruncated,
        cataloguePageCandidatesStatus,
        cataloguePageErrorText,
        reloadCataloguePageCandidates: () => setCataloguePageAttempt((attempt) => attempt + 1),
        roleCapabilityCandidates,
        roleCapabilityCandidatesStatus,
        roleCapabilityErrorText,
        roleAssignments,
        setRoleAssignments,
    };
}
