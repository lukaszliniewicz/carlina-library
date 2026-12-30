import apiFetch from '@wordpress/api-fetch';
import { useSettings } from '../contexts/SettingsContext';
import { readSmartUploadResult, type SmartUploadResult } from '../utils/uploadRecords';
import { useResumableUpload } from './useResumableUpload';
import { postMultipartUpload } from './uploadTransfer';
import { uploadCommandError, useUploadCommand } from './useUploadCommand';

export interface SmartUploadOptions {
    storageProvider?: 'auto' | 'google_drive' | 'local';
    visibility?: 'public' | 'private';
    autoSelectCover?: boolean;
}

/** The REST endpoint for a path, under pretty or plain permalinks. */
const restEndpoint = (restUrl: string, path: string): string => {
    const endpoint = new URL(restUrl, window.location.origin);
    const restRoute = endpoint.searchParams.get('rest_route');
    if (restRoute !== null) {
        endpoint.searchParams.set('rest_route', `${restRoute.replace(/\/?$/, '/')}${path}`);
    } else {
        endpoint.pathname = `${endpoint.pathname.replace(/\/?$/, '/')}${path}`;
    }
    return endpoint.toString();
};

/** Own local multipart or provider upload plus checked Drive completion. */
export const useSmartUpload = () => {
    const settings = useSettings();
    const command = useUploadCommand();
    const { upload: uploadResumable, cancel: cancelResumable } = useResumableUpload();
    const upload = async (
        file: File,
        options: SmartUploadOptions = {},
    ): Promise<SmartUploadResult> => {
        const run = command.begin();
        const threshold = settings.direct_upload_threshold_bytes || 100 * 1024 * 1024;
        const storageProvider = options.storageProvider || 'auto';
        const visibility = options.visibility || 'public';
        try {
            const directDrive =
                storageProvider === 'google_drive' ||
                (storageProvider === 'auto' &&
                    settings.upload_storage !== 'bucket' &&
                    settings.upload_storage !== 'nextcloud' &&
                    file.size > threshold &&
                    settings.gdrive_enabled);
            if (directDrive) {
                if (!settings.gdrive_enabled) throw uploadCommandError('configuration');
                const transferred = await uploadResumable(file, 'google_drive', {}, run.progress);
                run.assertCurrent();
                if (transferred.provider !== 'google_drive')
                    throw uploadCommandError('unconfirmed');
                const raw = await apiFetch<unknown>({
                    path: 'uploads/process-gdrive-file',
                    method: 'POST',
                    headers: { 'X-WP-Nonce': run.nonce },
                    data: {
                        gdrive_id: transferred.id,
                        staged_file_id: transferred.staged_file_id,
                        visibility,
                        auto_select_cover: Boolean(options.autoSelectCover),
                        expected_user_id: run.userId,
                    },
                });
                run.assertCurrent();
                const result = readSmartUploadResult(raw, transferred.staged_file_id);
                run.progress(100);
                return result;
            }

            const body = new FormData();
            body.append('file', file);
            body.append('storage_provider', storageProvider);
            body.append('visibility', visibility);
            body.append('auto_select_cover', options.autoSelectCover ? '1' : '0');
            body.append('expected_user_id', String(run.userId));
            const raw = await postMultipartUpload(
                restEndpoint(String(settings.rest_url || ''), 'uploads/file'),
                run.nonce,
                body,
                run,
            );
            run.assertCurrent();
            const result = readSmartUploadResult(raw);
            run.progress(100);
            return result;
        } catch (failure: unknown) {
            throw run.fail(failure);
        } finally {
            run.finish();
        }
    };
    return {
        upload,
        cancel: () => {
            command.cancel();
            cancelResumable();
        },
        progress: command.progress,
        isUploading: command.isUploading,
        error: command.error,
    };
};
