import { describe, expect, test } from '@jest/globals';
import serviceFixture from '../../../tests/fixtures/setup-adoption/v3-finalization.json';
import visibilityRollbackPendingFixture from '../../../tests/fixtures/setup-adoption/v3-visibility-rollback-pending.json';
import roleTemplateFixture from '../../../tests/fixtures/setup-adoption/role-template-capabilities.json';
import {
    ROLE_TEMPLATE_CAPABILITIES,
    adoptionFinalizationOutcome,
    validateAdoptionOperation,
} from '../types';
import type { AdoptionOperationV3 } from '../types';

describe('setup adoption service v3 finalization fixture', () => {
    test('accepts the real PHP service responses and offers finalization', () => {
        const applied = validateAdoptionOperation(serviceFixture.role_applied_with_catalogue_page);
        expect(applied).not.toBeNull();
        expect(applied && adoptionFinalizationOutcome(applied)).toBe('verified');

        const rolledBack = validateAdoptionOperation(
            serviceFixture.role_rolled_back_with_visibility_rollback,
        );
        expect(rolledBack).not.toBeNull();
        expect(rolledBack && adoptionFinalizationOutcome(rolledBack)).toBe('rolled_back');
    });

    test('accepts an interrupted v3 visibility rollback without a catalogue page', () => {
        const pending = validateAdoptionOperation(visibilityRollbackPendingFixture);
        expect(pending).not.toBeNull();
        expect(pending).toMatchObject({
            command_version: 3,
            status: 'rollback_pending',
            rollback: { status: 'available' },
            role_capability: { status: 'rolled_back' },
        });
        expect((pending as AdoptionOperationV3 | null)?.catalogue_page).toBeUndefined();
    });

    test('pins the client role-template capability map to the PHP contract fixture', () => {
        expect(ROLE_TEMPLATE_CAPABILITIES).toEqual(roleTemplateFixture);
    });
});
