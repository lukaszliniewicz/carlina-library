import { useCallback, useEffect, useState } from '@wordpress/element';
import { SourcesError } from '../../manage/sources/sourcesTransport';
import { lookAtMerge, type MergeLook, type MergeQuestion } from './mergeLook';

interface Seen {
    asked: string;
    look: MergeLook | null;
    /** The server's own sentence, when it gave one. */
    refusal: string;
}

/** The look belongs to exactly one question. Another choice needs another look. */
export function useMergeLook(
    session: { restUrl: string; nonce: string },
    question: MergeQuestion | null,
) {
    const { restUrl, nonce } = session;
    const asked = question ? JSON.stringify(question) : '';
    const [seen, setSeen] = useState<Seen | null>(null);
    const [attempt, setAttempt] = useState(0);
    useEffect(() => {
        if (!asked) return;
        let wanted = true;
        setSeen((previous) => (previous?.look ? previous : null));
        lookAtMerge({ rest_url: restUrl, rest_nonce: nonce }, JSON.parse(asked))
            .then((look) => {
                if (wanted) setSeen({ asked, look, refusal: '' });
            })
            .catch((error: unknown) => {
                if (wanted)
                    setSeen({
                        asked,
                        look: null,
                        refusal: error instanceof SourcesError ? error.message : '',
                    });
            });
        return () => {
            wanted = false;
        };
    }, [asked, restUrl, nonce, attempt]);
    const again = useCallback(() => {
        setSeen(null);
        setAttempt((previous) => previous + 1);
    }, []);
    return {
        /** The answer to this very question. */
        look: seen?.asked === asked ? seen.look : null,
        /** The last answer, to show the people while the next one is on its way. */
        last: seen?.look ?? null,
        failed: seen !== null && seen.asked === asked && seen.look === null,
        refusal: seen?.asked === asked ? seen.refusal : '',
        again,
    };
}
