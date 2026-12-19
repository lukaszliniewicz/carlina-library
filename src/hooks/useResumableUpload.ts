import apiFetch from '@wordpress/api-fetch';
import {
    readProviderUploadResult,
    readResumableStart,
    type ResumableUploadResult,
    type UploadProvider,
} from '../utils/uploadRecords';
import { useUploadCommand } from './useUploadCommand';
import { putUpload } from './uploadTransfer';

export interface ProviderUploadMetadata {
    title?: string;
    description?: string;
    privacy_status?: 'public' | 'private' | 'unlisted';
}

/** Initiate and transfer provider bytes; SmartUpload owns Drive processing. */
export const useResumableUpload = () => {
    const command = useUploadCommand();
    const upload = async (
        file: File,
        provider: UploadProvider,
        metadata: ProviderUploadMetadata = {},
        onProgress?: (percent: number) => void,
    ): Promise<ResumableUploadResult> => {
        const run = command.begin();
        try {
            const endpoint = provider === 'youtube' ? 'uploads/youtube-url' : 'uploads/gdrive-url';
            const raw = await apiFetch<unknown>({
                path: endpoint,
                method: 'POST',
                headers: { 'X-WP-Nonce': run.nonce },
                data: {
                    ...metadata,
                    file_name: file.name,
                    file_type: file.type,
                    file_size: file.size,
                    expected_user_id: run.userId,
                },
            });
            run.assertCurrent();
            const start = readResumableStart(raw, provider, window.location.href);
            const completed = await putUpload(file, start.upload_url, run, onProgress);
            run.assertCurrent();
            const result = readProviderUploadResult(completed, start);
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
        cancel: command.cancel,
        progress: command.progress,
        isUploading: command.isUploading,
        error: command.error,
    };
};
