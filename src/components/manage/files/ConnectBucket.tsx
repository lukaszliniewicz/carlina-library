/** Connecting the bucket that files can be stored in, or giving the connected one another key. */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { FormEvent } from 'react';
import { primaryButtonClass, secondaryButtonClass } from '../../ui/buttonStyles';
import { Field } from '../sources/Field';
import { errorSentence } from '../sources/sourceWords';
import type { Bucket, StorageAnswer, StorageClient } from './storageClient';

export function ConnectBucket({
    client,
    connected,
    onCancel,
    onDone,
}: {
    client: StorageClient;
    /** The bucket whose key is replaced. Its address stays. */
    connected: Bucket | null;
    onCancel: () => void;
    onDone: (answer: StorageAnswer) => void;
}) {
    const [address, setAddress] = useState('');
    const [bucket, setBucket] = useState('');
    const [folder, setFolder] = useState('');
    const [region, setRegion] = useState('');
    const [accessKey, setAccessKey] = useState('');
    const [secret, setSecret] = useState('');
    const [error, setError] = useState('');
    const [trying, setTrying] = useState(false);
    const heading = useRef<HTMLHeadingElement>(null);
    useEffect(() => heading.current?.focus(), []);

    const submit = async (event: FormEvent) => {
        event.preventDefault();
        if (trying) return;
        setError('');
        setTrying(true);
        try {
            const place = connected ?? {
                address: address.trim(),
                bucket: bucket.trim(),
                folder: folder.trim(),
                region: region.trim(),
            };
            onDone(
                await client.connect({
                    address: place.address,
                    bucket: place.bucket,
                    folder: place.folder,
                    region: place.region,
                    access_key: accessKey.trim(),
                    secret: secret.trim(),
                }),
            );
        } catch (reason) {
            setTrying(false);
            setError(errorSentence(reason));
        }
    };

    return (
        <section aria-labelledby="fl-bucket-title" className="max-w-2xl">
            <h2
                id="fl-bucket-title"
                ref={heading}
                tabIndex={-1}
                className="m-0 scroll-mt-20 text-xl font-bold fl-text-text"
            >
                {connected
                    ? __('Change the key of the bucket', 'free-library')
                    : __('Connect a bucket', 'free-library')}
            </h2>
            <p className="m-0 mt-2 text-sm fl-text-text">
                {__(
                    'Make a key with your provider that may list, read, write and delete in this bucket and nowhere else. The Library tries it at once: it stores a small file, reads it and deletes it again.',
                    'free-library',
                )}
            </p>
            <form className="mt-6 space-y-5" onSubmit={(event) => void submit(event)}>
                {!connected && (
                    <>
                        <Field
                            name="address"
                            required
                            inputMode="url"
                            value={address}
                            onChange={setAddress}
                            label={__('Address of the storage', 'free-library')}
                            help={__(
                                'As your provider gives it, for example s3.eu-central-1.amazonaws.com',
                                'free-library',
                            )}
                        />
                        <Field
                            name="bucket"
                            required
                            value={bucket}
                            onChange={setBucket}
                            label={__('Bucket', 'free-library')}
                            help={__(
                                'It has to be private. The Library refuses one that strangers can read.',
                                'free-library',
                            )}
                        />
                        <Field
                            name="folder"
                            value={folder}
                            onChange={setFolder}
                            label={__('Folder (optional)', 'free-library')}
                            help={__(
                                'For a bucket that holds other things too. The Library touches nothing outside this folder.',
                                'free-library',
                            )}
                        />
                    </>
                )}
                <Field
                    name="access-key"
                    required
                    value={accessKey}
                    onChange={setAccessKey}
                    label={__('Access key', 'free-library')}
                />
                <Field
                    name="secret"
                    type="password"
                    autoComplete="new-password"
                    required
                    value={secret}
                    onChange={setSecret}
                    label={__('Secret key', 'free-library')}
                />
                {!connected && (
                    <Field
                        name="region"
                        value={region}
                        onChange={setRegion}
                        label={__('Region (optional)', 'free-library')}
                        help={__(
                            'The Library finds it out by itself. Give it only if that fails.',
                            'free-library',
                        )}
                    />
                )}
                {error && (
                    <p role="alert" className="m-0 text-sm fl-text-danger">
                        {error}
                    </p>
                )}
                <div className="flex flex-wrap gap-3">
                    <button type="submit" className={primaryButtonClass} disabled={trying}>
                        {trying
                            ? __('Trying the bucket…', 'free-library')
                            : connected
                              ? __('Change the key', 'free-library')
                              : __('Connect', 'free-library')}
                    </button>
                    <button
                        type="button"
                        className={secondaryButtonClass}
                        disabled={trying}
                        onClick={onCancel}
                    >
                        {__('Cancel', 'free-library')}
                    </button>
                </div>
            </form>
        </section>
    );
}
