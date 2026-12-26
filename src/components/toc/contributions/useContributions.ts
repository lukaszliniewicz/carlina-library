import { useEffect, useRef, useState } from '@wordpress/element';
import { SourcesError, type SessionSettings } from '../../manage/sources/sourcesTransport';
import {
    describeEntries,
    readContributions,
    type Contributions,
    type EntryFacts,
    type FactChange,
} from './contributions';

interface Read {
    of: string;
    facts: Contributions | null;
}

/** What is stored now, or null when it cannot be read. */
const latest = (session: SessionSettings, versionId: number): Promise<Contributions | null> =>
    readContributions(session, versionId).catch(() => null);

/**
 * The facts about one list. Every change is saved by itself, one after the other, so that
 * the last answer is always the newest. Until it comes, the screen shows what was chosen.
 */
export function useContributions(
    session: SessionSettings,
    versionId: number,
    revision: number,
    enabled: boolean,
) {
    const { rest_url: restUrl, rest_nonce: nonce } = session;
    const [attempt, setAttempt] = useState(0);
    const scope = JSON.stringify([restUrl, nonce, versionId, revision, attempt]);
    const shown = useRef(scope);
    shown.current = scope;
    const [read, setRead] = useState<Read | null>(null);
    const [chosen, setChosen] = useState<ReadonlyMap<string, FactChange>>(new Map());
    const [waiting, setWaiting] = useState(0);
    const [refusal, setRefusal] = useState<string | null>(null);
    const [saved, setSaved] = useState(false);
    const queue = useRef<Promise<void>>(Promise.resolve());

    useEffect(() => {
        if (!enabled) return;
        let wanted = true;
        setRefusal(null);
        setSaved(false);
        // After the changes that are on their way, so that it cannot bring back what they replaced.
        queue.current = queue.current.then(async () => {
            if (!wanted) return;
            const facts = await latest({ rest_url: restUrl, rest_nonce: nonce }, versionId);
            if (wanted) setRead({ of: scope, facts });
        });
        return () => {
            wanted = false;
        };
    }, [enabled, restUrl, nonce, versionId, scope]);

    const change = (changes: readonly FactChange[]) => {
        setRefusal(null);
        setSaved(false);
        setWaiting((previous) => previous + 1);
        setChosen(
            (previous) =>
                new Map([
                    ...previous,
                    ...changes
                        .filter((each) => each.genre !== undefined)
                        .map((each) => [each.id, each] as const),
                ]),
        );
        queue.current = queue.current.then(async () => {
            try {
                const facts = await describeEntries(
                    { rest_url: restUrl, rest_nonce: nonce },
                    versionId,
                    changes,
                );
                if (shown.current !== scope) return;
                setRead({ of: scope, facts });
                setSaved(true);
            } catch (error: unknown) {
                if (shown.current !== scope) return;
                setRefusal(error instanceof SourcesError ? error.message : '');
                // Part of it may be stored: an answer got lost, or a later slice was refused.
                const facts = await latest({ rest_url: restUrl, rest_nonce: nonce }, versionId);
                if (shown.current === scope) setRead({ of: scope, facts });
            } finally {
                setWaiting((previous) => previous - 1);
                setChosen(
                    (previous) =>
                        new Map([...previous].filter(([, each]) => !changes.includes(each))),
                );
            }
        });
    };

    const own = read?.of === scope ? read : null;
    const facts = new Map<string, EntryFacts>(
        (own?.facts?.entries ?? []).map((each) => [each.id, each]),
    );
    return {
        status:
            own === null
                ? ('loading' as const)
                : own.facts
                  ? ('ready' as const)
                  : ('error' as const),
        facts,
        genreOf: (id: string): string => chosen.get(id)?.genre ?? facts.get(id)?.genre ?? '',
        change,
        saving: waiting > 0,
        // A later change that is stored does not make up for one that was refused.
        saved: saved && refusal === null,
        /** The server's own sentence, or an empty string when it gave none. */
        refusal,
        again: () => setAttempt((previous) => previous + 1),
    };
}
