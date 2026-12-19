import { useCallback, useLayoutEffect, useRef } from '@wordpress/element';
import { draftRowKey, inheritDraftRow } from '../utils/draftRowIdentity';

export type DraftRowUpdate<T> = Partial<T> | ((current: T) => Partial<T>);

/** Compose a controlled editor's local changes before its next parent commit. */
export const useDraftRows = <T extends object>(rows: T[], onChange: (rows: T[]) => void) => {
    const state = useRef({ input: rows, rows, onChange });
    const mounted = useRef(false);
    useLayoutEffect(() => {
        mounted.current = true;
        return () => {
            mounted.current = false;
        };
    }, []);
    useLayoutEffect(() => {
        if (state.current.input !== rows) {
            state.current.input = rows;
            state.current.rows = rows;
        }
        state.current.onChange = onChange;
    }, [rows, onChange]);

    const change = useCallback((apply: (current: T[]) => T[]): boolean => {
        if (!mounted.current) return false;
        const before = state.current.rows;
        const next = apply(before);
        if (next === before) return false;
        state.current.rows = next;
        try {
            state.current.onChange(next);
        } catch (error) {
            if (state.current.rows === next) state.current.rows = before;
            throw error;
        }
        return mounted.current && state.current.rows === next;
    }, []);
    const current = useCallback((target: T): T | undefined => {
        if (!mounted.current) return undefined;
        const key = draftRowKey(target);
        return state.current.rows.find((row) => draftRowKey(row) === key);
    }, []);
    const update = useCallback(
        (target: T, patch: DraftRowUpdate<T>): boolean =>
            change((currentRows) => {
                const key = draftRowKey(target);
                const index = currentRows.findIndex((row) => draftRowKey(row) === key);
                const row = currentRows[index];
                if (!row) return currentRows;
                const values = typeof patch === 'function' ? patch(row) : patch;
                const next = [...currentRows];
                next[index] = inheritDraftRow(row, { ...row, ...values });
                return next;
            }),
        [change],
    );
    const remove = useCallback(
        (target: T): boolean =>
            change((currentRows) => {
                const key = draftRowKey(target);
                const next = currentRows.filter((row) => draftRowKey(row) !== key);
                return next.length === currentRows.length ? currentRows : next;
            }),
        [change],
    );
    const append = useCallback(
        (row: T): boolean => change((currentRows) => [...currentRows, row]),
        [change],
    );
    const move = useCallback(
        (from: string | number, to: string | number): boolean =>
            change((currentRows) => {
                const oldIndex = currentRows.findIndex((row) => draftRowKey(row) === from);
                const newIndex = currentRows.findIndex((row) => draftRowKey(row) === to);
                const row = currentRows[oldIndex];
                if (!row || newIndex < 0 || oldIndex === newIndex) return currentRows;
                const next = [...currentRows];
                next.splice(oldIndex, 1);
                next.splice(newIndex, 0, row);
                return next;
            }),
        [change],
    );

    return { key: draftRowKey, current, change, update, remove, append, move };
};
