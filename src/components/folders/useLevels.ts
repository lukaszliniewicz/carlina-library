import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { askFolder, folderPath, type Level, type Sources } from './folders';

/** What is known of the folders, by the address of their page. Null where the answer failed. */
export type Levels = ReadonlyMap<string, Level | Sources | null>;

/** The folders from the source down to this one. */
export const wayTo = (folder: string): string[] =>
    folder ? folder.split('/').map((_, depth, parts) => parts.slice(0, depth + 1).join('/')) : [];

/** Reads each folder once, while the page is open: those on the way to the present one, and whatever is opened. */
export function useLevels(source: string, folder: string) {
    const [levels, setLevels] = useState<Levels>(new Map());
    const asked = useRef(new Set<string>());
    const ask = useCallback((from: string, path: string, again = false) => {
        const key = folderPath(from, path);
        if (asked.current.has(key) && !again) return;
        asked.current.add(key);
        void askFolder(from, path)
            .catch(() => null)
            .then((answer) =>
                setLevels((before) => {
                    const next = new Map(before).set(key, answer);
                    // The folder of the only source is where one begins.
                    if (!from && answer && 'source' in answer) {
                        const only = folderPath(answer.source.id);
                        asked.current.add(only);
                        next.set(only, answer);
                    }
                    return next;
                }),
            );
    }, []);
    const begun = levels.has(folderPath());
    useEffect(() => {
        ask('', '');
        if (source) for (const path of wayTo(folder)) ask(source, path);
        // Not before it is known whether the beginning was this source already.
        if (source && begun) ask(source, '');
    }, [ask, source, folder, begun]);
    return { levels, ask };
}
