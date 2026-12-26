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
        readContributions({ rest_url: restUrl, rest_nonce: nonce }, versionId)
            .then((facts) => {
                if (wanted) setRead({ of: scope, facts });
            })
            .catch(() => {
                if (wanted) setRead({ of: scope, facts: null });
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
                if (shown.current === scope)
                    setRefusal(error instanceof SourcesError ? error.message : '');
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
        saved,
        /** The server's own sentence, or an empty string when it gave none. */
        refusal,
        again: () => setAttempt((previous) => previous + 1),
    };
}
