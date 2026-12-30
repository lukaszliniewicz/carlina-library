/** A folder on its way from somebody's computer to the server (ADR-0233). */
import type { SourcesClient } from './sourcesClient';
import { SourcesError } from './sourcesTransport';

/** Books that the Library keeps, and what is said of them beside them. */
const BOOKS = ['epub', 'pdf', 'djvu', 'mobi', 'azw3'];
const METADATA = ['opf'];
/** Pictures in the folder of a book can be its cover. Larger ones are not shown. */
const PICTURES = ['jpg', 'jpeg', 'png', 'webp'];
const LARGEST_PICTURE = 20 * 1024 * 1024;
/** Files on their way at once. */
const LANES = 3;
/** How long to wait before a piece is sent again, in milliseconds. */
const WAITS = [1000, 4000, 10000];

export interface PickedFile {
    /** Where it lies in the folder. */
    path: string;
    file: File;
}

export interface PickedFolder {
    name: string;
    files: PickedFile[];
    bytes: number;
    leftOut: number;
}

const endingOf = (path: string) => (/\.([^./]+)$/.exec(path)?.[1] ?? '').toLowerCase();
const folderOf = (path: string) => path.slice(0, path.lastIndexOf('/') + 1);

/** Two files can come under one name, when things are dropped one by one. The second gets a name of its own. */
function apart(files: PickedFile[]): PickedFile[] {
    const taken = new Set<string>();
    return files.map(({ path, file }) => {
        const ending = endingOf(path);
        const stem = path.slice(0, path.length - ending.length - 1);
        let own = path;
        for (let number = 2; taken.has(own); number += 1) own = `${stem} (${number}).${ending}`;
        taken.add(own);
        return { path: own, file };
    });
}

/** What of a folder is uploaded. Paths begin with the name of the folder, as browsers give them. */
export function pickFolder(all: PickedFile[]): PickedFolder {
    const parts = all.map(({ path }) => path.replace(/^\/+/, '').normalize('NFC').split('/'));
    const name = parts[0]?.[0] ?? '';
    // Several things dropped at once keep their names, so that they stay apart.
    const isOne = parts.every((each) => each.length > 1 && each[0] === name);
    const usable = all
        .map(({ file }, index) => ({
            file,
            path: (parts[index] ?? []).slice(isOne ? 1 : 0).join('/'),
        }))
        .filter(
            ({ path, file }) =>
                file.size > 0 &&
                // What systems keep for themselves, such as ._Book.epub.
                !path.split('/').some((part) => part.startsWith('.') || part === '__MACOSX'),
        );
    const withBooks = new Set(
        usable
            .filter(({ path }) => BOOKS.includes(endingOf(path)))
            .map(({ path }) => folderOf(path)),
    );
    const files = apart(
        usable.filter(({ path, file }) => {
            const ending = endingOf(path);
            if (BOOKS.includes(ending)) return true;
            if (!withBooks.has(folderOf(path))) return false;
            return (
                METADATA.includes(ending) ||
                (PICTURES.includes(ending) && file.size <= LARGEST_PICTURE)
            );
        }),
    );
    return {
        name: isOne ? name : '',
        files,
        bytes: files.reduce((sum, { file }) => sum + file.size, 0),
        leftOut: all.length - files.length,
    };
}

const entriesOf = (folder: FileSystemDirectoryEntry): Promise<FileSystemEntry[]> => {
    const reader = folder.createReader();
    // A browser gives a large folder in parts, and nothing at its end.
    const more = async (found: FileSystemEntry[]): Promise<FileSystemEntry[]> => {
        const next = await new Promise<FileSystemEntry[]>((resolve, reject) => {
            reader.readEntries(resolve, reject);
        });
        return next.length ? more([...found, ...next]) : found;
    };
    return more([]);
};

const filesOf = async (entry: FileSystemEntry): Promise<PickedFile[]> => {
    if (entry.isFile) {
        const file = await new Promise<File>((resolve, reject) => {
            (entry as FileSystemFileEntry).file(resolve, reject);
        });
        return [{ path: entry.fullPath, file }];
    }
    const found: PickedFile[] = [];
    for (const each of await entriesOf(entry as FileSystemDirectoryEntry))
        found.push(...(await filesOf(each)));
    return found;
};

/** The files of what was dropped. It has to be called while the drop is handled. */
export function readDropped(items: DataTransferItemList): Promise<PickedFile[]> {
    const entries = Array.from(items)
        .map((item) => item.webkitGetAsEntry())
        .filter((entry): entry is FileSystemEntry => entry !== null);
    return Promise.all(entries.map(filesOf)).then((found) => found.flat());
}

export interface Progress {
    files: number;
    bytes: number;
}

/** Two windows can send at once. Their pieces are never put together, since each names itself. */
const nameSender = () =>
    Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) =>
        byte.toString(16).padStart(2, '0'),
    ).join('');

/** Whether it may work the next time. */
const isPassing = (code: string) =>
    [
        'offline',
        'unknown',
        'malformed',
        'source_busy',
        'source_sources_unreadable',
        'source_upload_busy',
        'source_upload_piece',
    ].includes(code);

const pause = (milliseconds: number) =>
    new Promise<void>((resolve) => {
        window.setTimeout(resolve, milliseconds);
    });

/**
 * Send what is not there yet. A connection that breaks off for a moment is waited for.
 * Answers with the files whose names the server refused.
 */
export async function sendFolder({
    client,
    sourceId,
    files,
    signal,
    onProgress,
    wait = pause,
}: {
    client: Pick<SourcesClient, 'uploaded' | 'sendPiece'>;
    sourceId: string;
    files: PickedFile[];
    signal: AbortSignal;
    onProgress: (progress: Progress) => void;
    wait?: (milliseconds: number) => Promise<void>;
}): Promise<string[]> {
    const { files: there, maximum_piece_bytes: most } = await client.uploaded(sourceId);
    signal.throwIfAborted();
    const sizes = new Map(there.map(({ path, size }) => [path, size]));
    const isThere = ({ path, file }: PickedFile) => sizes.get(path) === file.size;
    const waiting = files.filter((each) => !isThere(each));
    // Another folder would be mixed with the first. One equal file, such as a cover, does not make it the same.
    if ((files.length - waiting.length) * 2 < there.length) throw new SourcesError('other_folder');

    const progress = {
        files: files.length - waiting.length,
        bytes: files.filter(isThere).reduce((sum, { file }) => sum + file.size, 0),
    };
    onProgress({ ...progress });
    const refused: string[] = [];
    const sender = nameSender();

    const send = async ({ path, file }: PickedFile) => {
        let from = 0;
        let tries = 0;
        for (;;) {
            signal.throwIfAborted();
            let came = from;
            try {
                const answer = await client.sendPiece(
                    sourceId,
                    { path, size: file.size, from, sender },
                    file.slice(from, from + most),
                    signal,
                );
                came = answer.received;
                progress.bytes += came - from;
                if (answer.complete) {
                    progress.files += 1;
                    onProgress({ ...progress });
                    return;
                }
            } catch (reason) {
                signal.throwIfAborted();
                const code = reason instanceof SourcesError ? reason.code : 'unknown';
                if (code === 'source_upload_name') {
                    progress.bytes -= from;
                    refused.push(path);
                    return;
                }
                if (!isPassing(code) || tries >= WAITS.length) throw reason;
            }
            onProgress({ ...progress });
            // The server says where to go on. When that is no further, it is asked again only so often.
            if (came > from) tries = 0;
            else {
                if (tries >= WAITS.length) throw new SourcesError('unknown');
                await wait(WAITS[tries] ?? 0);
                tries += 1;
            }
            from = came;
        }
    };

    const lane = async () => {
        for (let next = waiting.shift(); next; next = waiting.shift()) await send(next);
    };
    await Promise.all(Array.from({ length: LANES }, lane));
    return refused;
}
