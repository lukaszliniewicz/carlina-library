import { __ } from '@wordpress/i18n';
import { UploadCommandError, uploadCommandError, type UploadRun } from './useUploadCommand';

/** Parse a JSON response body; anything malformed stays undefined. */
const parseJson = (text: string): unknown => {
    try {
        return JSON.parse(text) as unknown;
    } catch {
        return undefined;
    }
};

/**
 * POST a multipart body with upload progress. XHR is used because fetch cannot
 * report how much of a request body has been sent. The error shape matches
 * apiFetch, so a REST refusal keeps its code and status for the caller.
 */
export const postMultipartUpload = (
    url: string,
    nonce: string,
    body: FormData,
    run: UploadRun,
    onProgress?: (percent: number) => void,
): Promise<unknown> =>
    new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        let settled = false;
        const settle = (complete: () => void) => {
            if (settled) return;
            settled = true;
            xhr.upload.removeEventListener('progress', progress);
            xhr.onload = null;
            xhr.onerror = null;
            xhr.onabort = null;
            run.abortWith(null);
            complete();
        };
        const stop = (error: unknown) => settle(() => reject(error));
        const progress = (event: ProgressEvent) => {
            if (settled) return;
            try {
                run.assertCurrent();
                if (event.lengthComputable && event.total > 0) {
                    const percent = Math.round((event.loaded / event.total) * 100);
                    run.progress(percent);
                    onProgress?.(percent);
                }
            } catch (error) {
                stop(error);
                xhr.abort();
            }
        };

        try {
            run.assertCurrent();
            xhr.open('POST', url, true);
            xhr.setRequestHeader('X-WP-Nonce', nonce);
            xhr.upload.addEventListener('progress', progress);
            xhr.onload = () => {
                if (settled) return;
                try {
                    run.assertCurrent();
                    const parsed = parseJson(xhr.responseText);
                    if (xhr.status < 200 || xhr.status >= 300) {
                        const recognised =
                            parsed !== null && typeof parsed === 'object' && 'code' in parsed;
                        stop(recognised ? parsed : uploadCommandError('unconfirmed'));
                        return;
                    }
                    if (parsed === undefined) throw uploadCommandError('unconfirmed');
                    settle(() => resolve(parsed));
                } catch (error) {
                    stop(error);
                }
            };
            xhr.onerror = () => stop(uploadCommandError('unconfirmed'));
            xhr.onabort = () => stop(uploadCommandError('stale'));
            run.abortWith(() => {
                stop(uploadCommandError('stale'));
                xhr.abort();
            });
            run.assertCurrent();
            xhr.send(body);
        } catch {
            stop(uploadCommandError('unconfirmed'));
        }
    });

/** Transfer only this operation's native bytes; cancellation retains remote state. */
export const putUpload = (
    file: File,
    url: string,
    run: UploadRun,
    onProgress?: (percent: number) => void,
): Promise<unknown> =>
    new Promise((resolve, reject) => {
        if (file.size === 0) {
            reject(
                new UploadCommandError(
                    'application',
                    __(
                        'Choose a file with content. An empty file cannot be uploaded.',
                        'free-library',
                    ),
                ),
            );
            return;
        }
        const xhr = new XMLHttpRequest();
        let settled = false;
        const settle = (complete: () => void) => {
            if (settled) return;
            settled = true;
            xhr.upload.removeEventListener('progress', progress);
            xhr.onload = null;
            xhr.onerror = null;
            xhr.onabort = null;
            run.abortWith(null);
            complete();
        };
        const stop = (error: unknown) => settle(() => reject(error));
        const progress = (event: ProgressEvent) => {
            if (settled) return;
            try {
                run.assertCurrent();
                if (event.lengthComputable && event.total > 0) {
                    const percent = Math.round((event.loaded / event.total) * 100);
                    run.progress(percent);
                    onProgress?.(percent);
                }
            } catch (error) {
                stop(error);
                xhr.abort();
            }
        };

        try {
            run.assertCurrent();
            xhr.open('PUT', url, true);
            xhr.setRequestHeader('Content-Type', file.type);
            xhr.setRequestHeader('Content-Range', `bytes 0-${file.size - 1}/${file.size}`);
            xhr.upload.addEventListener('progress', progress);
            xhr.onload = () => {
                if (settled) return;
                try {
                    run.assertCurrent();
                    if (xhr.status < 200 || xhr.status >= 300)
                        throw uploadCommandError('unconfirmed');
                    let result: unknown;
                    try {
                        result = JSON.parse(xhr.responseText) as unknown;
                    } catch {
                        throw uploadCommandError('unconfirmed');
                    }
                    settle(() => resolve(result));
                } catch (error) {
                    stop(error);
                }
            };
            xhr.onerror = () => stop(uploadCommandError('unconfirmed'));
            xhr.onabort = () => stop(uploadCommandError('stale'));
            run.abortWith(() => {
                stop(uploadCommandError('stale'));
                xhr.abort();
            });
            run.assertCurrent();
            xhr.send(file);
        } catch {
            stop(uploadCommandError('unconfirmed'));
        }
    });
