import { ReaderPayloadError } from './readerPayload';

/** Undefined means ordinary reading; NaN retains an explicitly invalid preview. */
export const readReaderPreviewCourseId = (params: URLSearchParams): number | undefined => {
    if (params.get('view') !== 'working_draft') return undefined;
    const raw = params.get('lms_course_id');
    const courseId = Number(raw);
    return raw !== null && /^[1-9]\d*$/.test(raw) && Number.isSafeInteger(courseId)
        ? courseId
        : NaN;
};

/** Keep course preview identity on metadata retries and signed-asset refreshes. */
export const readerMetadataPath = (
    versionId: string | number,
    options: {
        courseId?: number | undefined;
        retry?: number;
        assetRefresh?: number;
    } = {},
) => {
    const params = new URLSearchParams();
    if (options.retry) params.set('_reader_retry', String(options.retry));
    if (options.assetRefresh) params.set('_reader_asset_refresh', String(options.assetRefresh));
    if (options.courseId !== undefined) {
        if (!Number.isSafeInteger(options.courseId) || options.courseId <= 0)
            throw new ReaderPayloadError('Invalid reader response.');
        params.set('lms_course_id', String(options.courseId));
        params.set('view', 'working_draft');
    }
    return `reader/versions/${versionId}${params.size ? `?${params}` : ''}`;
};
