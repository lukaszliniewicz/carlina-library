import { useCallback, useLayoutEffect, useRef, useState } from '@wordpress/element';
interface ManagedClient {
    isCurrent: () => boolean;
}

/** A mounted management surface cannot transfer its drafts or confirmations to another client. */
export function useManagementOwner(client: ManagedClient | null) {
    const [original] = useState(() => client);
    const latest = useRef(client);
    const mounted = useRef(false);
    const refused = useRef(false);
    const [expired, setExpired] = useState(false);
    useLayoutEffect(() => {
        latest.current = client;
    }, [client]);
    useLayoutEffect(() => {
        mounted.current = true;
        return () => {
            mounted.current = false;
        };
    }, []);
    const current = useCallback(() => {
        if (latest.current !== original || !original?.isCurrent()) {
            refused.current = true;
            if (mounted.current) setExpired(true);
        }
        return mounted.current && !refused.current;
    }, [original]);
    return {
        current,
        valid:
            !expired && !refused.current && client === original && original?.isCurrent() === true,
    };
}
