import { useLayoutEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useSmartUpload, type SmartUploadOptions } from '../../hooks/useSmartUpload';
import {
    UploadCommandError,
    uploadCommandError,
    useUploadCommand,
    type UploadRun,
} from '../../hooks/useUploadCommand';
import type { SmartUploadResult } from '../../utils/uploadRecords';
import Icon from '../Icon';

interface SmartFileUploaderProps {
    onUploadComplete: (result: SmartUploadResult) => Promise<void> | void;
    onRemove?: (() => void) | undefined;
    currentFilename?: string | undefined;
    accept?: string;
    buttonText?: string;
    uploadOptions?: SmartUploadOptions;
}

const SmartFileUploader = ({
    onUploadComplete,
    onRemove,
    currentFilename,
    accept,
    buttonText,
    uploadOptions,
}: SmartFileUploaderProps) => {
    const transport = useSmartUpload();
    const application = useUploadCommand();
    const fileInputRef = useRef<HTMLInputElement>(null);
    const filename = useRef(currentFilename);
    useLayoutEffect(() => {
        filename.current = currentFilename;
    }, [currentFilename]);
    const busy = application.isUploading || transport.isUploading;
    const error = application.error || transport.error;

    const handleFileChange = async (event: React.ChangeEvent<HTMLInputElement>) => {
        const file = event.target.files?.[0];
        if (!file) return;
        let run: UploadRun;
        try {
            run = application.begin();
        } catch {
            return;
        }
        const previousFilename = currentFilename;
        let uploaded = false;
        try {
            const result = await transport.upload(file, uploadOptions);
            run.assertCurrent();
            if (filename.current !== previousFilename) throw uploadCommandError('stale');
            uploaded = true;
            await onUploadComplete(result);
            run.assertCurrent();
        } catch (failure: unknown) {
            run.fail(
                uploaded && !(failure instanceof UploadCommandError)
                    ? uploadCommandError('application')
                    : failure,
            );
        } finally {
            if (run.owned() && fileInputRef.current) fileInputRef.current.value = '';
            run.finish();
        }
    };

    const remove = () => {
        if (!application.current()) return;
        application.cancel();
        transport.cancel();
        onRemove?.();
    };

    return (
        <div className="w-full">
            <input
                type="file"
                ref={fileInputRef}
                className="hidden"
                accept={accept}
                onChange={handleFileChange}
                disabled={busy || !application.available}
            />

            {!currentFilename && !busy && (
                <button
                    type="button"
                    className="button fl-bg-surface shadow-sm"
                    onClick={() => fileInputRef.current?.click()}
                    disabled={!application.available}
                >
                    <Icon name="upload" className="mr-2" />{' '}
                    {buttonText || __('Upload File', 'free-library')}
                </button>
            )}

            {busy && (
                <div className="w-full mt-2">
                    <div className="flex justify-between text-xs fl-text-muted mb-1">
                        <span>{__('Uploading & Securing...', 'free-library')}</span>
                        <span>{transport.progress}%</span>
                    </div>
                    <div
                        role="progressbar"
                        aria-label={__('File upload', 'free-library')}
                        aria-valuemin={0}
                        aria-valuemax={100}
                        aria-valuenow={transport.progress}
                        className="w-full fl-bg-sunken rounded-full h-2"
                    >
                        <div
                            className="fl-bg-action h-2 rounded-full"
                            style={{ width: `${transport.progress}%` }}
                        />
                    </div>
                </div>
            )}

            {error && (
                <div role="alert" className="fl-text-danger text-sm mt-1">
                    {error}
                </div>
            )}

            {currentFilename && (
                <div className="flex items-center justify-between fl-bg-success-surface border fl-border-border p-2 rounded mt-2">
                    <span className="text-sm font-medium fl-text-success flex items-center">
                        <Icon name="yes" className="mr-1" /> {currentFilename}
                    </span>
                    {onRemove && (
                        <button
                            type="button"
                            onClick={remove}
                            disabled={!application.available}
                            aria-label={__('Remove file', 'free-library')}
                            className="fl-text-danger hover:fl-text-danger"
                        >
                            <Icon name="no-alt" />
                        </button>
                    )}
                </div>
            )}
        </div>
    );
};
export default SmartFileUploader;
