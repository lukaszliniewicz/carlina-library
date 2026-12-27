export { readWorkspaceCollections } from './workspaceCollections';
export type { WorkspaceCollection } from './workspaceCollections';

export {
    readReadingAnnotation,
    readReadingAnnotations,
    readReadingProgress,
} from '../../services/readingRecords';
export type { ReadingAnnotation, ReadingProgress } from '../../services/readingRecords';

export interface WorkspaceProfileSettings {
    profile_visibility: 'public' | 'private';
    profile_sharing_token: string;
    library_page_url?: string;
}

export const isWorkspaceRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);

const isId = (value: unknown): value is number =>
    typeof value === 'number' && Number.isSafeInteger(value) && value > 0;
const optionalString = (value: unknown) => value === undefined || typeof value === 'string';
const invalidResponse = () => new Error('Invalid workspace response.');

export function readWorkspaceProfileSettings(value: unknown): WorkspaceProfileSettings {
    if (
        !isWorkspaceRecord(value) ||
        (value.profile_visibility !== 'public' && value.profile_visibility !== 'private') ||
        !optionalString(value.profile_sharing_token) ||
        !optionalString(value.library_page_url)
    ) {
        throw invalidResponse();
    }
    return {
        profile_visibility: value.profile_visibility,
        profile_sharing_token:
            typeof value.profile_sharing_token === 'string' ? value.profile_sharing_token : '',
        ...(typeof value.library_page_url === 'string'
            ? { library_page_url: value.library_page_url }
            : {}),
    };
}

export function readBookmarkIds(value: unknown): number[] {
    if (!Array.isArray(value) || !value.every(isId) || new Set(value).size !== value.length) {
        throw invalidResponse();
    }
    return value;
}
