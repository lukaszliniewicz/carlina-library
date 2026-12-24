/** The routes that say where new files are stored, and that connect the bucket (ADR-0200). */
import { createSend, isRecord, type SessionSettings } from '../sources/sourcesTransport';
import type { SourcesAnswer } from '../sources/sourcesClient';
import type { Destination, Place } from './filesClient';

export type { Destination };

/** The choice that a place belongs to. The media library is WordPress's own. */
export const destinationOf = (place: Place): Destination | null =>
    place === 'server_public' || place === 'server_private'
        ? 'server'
        : place === 'media_library'
          ? null
          : place;

export interface Bucket {
    address: string;
    region: string;
    bucket: string;
    folder: string;
    access_key: string;
    files: number;
    bytes: number;
}

export interface StorageAnswer {
    destination: Destination;
    choices: { id: Destination; usable: boolean; why_not: string | null }[];
    bucket: Bucket | null;
    /** Whether another server can be connected at all, and what is missing. */
    connect: SourcesAnswer['connect'];
}

export interface BucketLogin {
    address: string;
    region: string;
    bucket: string;
    folder: string;
    access_key: string;
    secret: string;
}

const isStorage = (value: unknown): value is StorageAnswer =>
    isRecord(value) &&
    typeof value.destination === 'string' &&
    Array.isArray(value.choices) &&
    value.choices.every(
        (choice) =>
            isRecord(choice) && typeof choice.id === 'string' && typeof choice.usable === 'boolean',
    ) &&
    (value.bucket === null ||
        (isRecord(value.bucket) &&
            typeof value.bucket.address === 'string' &&
            typeof value.bucket.bucket === 'string' &&
            typeof value.bucket.files === 'number' &&
            typeof value.bucket.bytes === 'number')) &&
    isRecord(value.connect) &&
    typeof value.connect.ready === 'boolean';

export function createStorageClient(settings: SessionSettings) {
    const send = createSend(settings);
    return {
        read: () => send('GET', 'storage', isStorage),
        choose: (destination: Destination) => send('POST', 'storage', isStorage, { destination }),
        /** Try a bucket and keep it, or give the connected one another key. */
        connect: (login: BucketLogin) => send('POST', 'storage/bucket', isStorage, { ...login }),
        disconnect: () => send('DELETE', 'storage/bucket', isStorage),
    };
}

export type StorageClient = ReturnType<typeof createStorageClient>;
