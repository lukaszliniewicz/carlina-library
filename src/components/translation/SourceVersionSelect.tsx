import { useEffect, useLayoutEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { isLibraryReadSessionError, libraryReadRequest } from '../../utils/libraryReadRequest';
import {
    readSourceVersions,
    type SourceVersions,
    type SourceVersionChoice,
} from '../../translation/bibliographyRecords';
import type { BibliographyOwner } from './useBibliographyOwner';

const optionLabel = (version: SourceVersionChoice): string => {
    const parts = [
        version.label ||
            version.file_type ||
            sprintf(
                /* translators: %s: source file version number, used when the version has no label or file type. */
                __('File %s', 'free-library'),
                String(version.id),
            ),
    ];
    const languages = version.language_codes.filter((code) => code && code !== 'und');
    if (languages.length) parts.push(languages.join(', '));
    return `#${version.id} · ${parts.join(' · ')}`;
};

/** A row's lazy discovery read never clears or substitutes its stored pin. */
export default function SourceVersionSelect({
    id,
    sourceId,
    value,
    onChange,
    owner,
}: {
    id: string;
    sourceId: number;
    value: number;
    onChange: (versionId: number) => void;
    owner: BibliographyOwner;
}) {
    const [attempt, setAttempt] = useState(0);
    const [requested, setRequested] = useState(false);
    const scope = useMemo(() => ({ sourceId, owner, attempt }), [sourceId, owner, attempt]);
    const live = useRef<typeof scope | null>(null);
    const [read, setRead] = useState<{
        scope: typeof scope;
        status: 'idle' | 'loading' | 'ready' | 'error';
        model: SourceVersions | null;
    }>({ scope, status: 'idle', model: null });
    useLayoutEffect(() => {
        live.current = scope;
        return () => {
            if (live.current === scope) live.current = null;
        };
    }, [scope]);
    useEffect(() => {
        if (!requested || !owner.current()) return;
        const request = owner.request();
        if (!request) return;
        const current = () => live.current === scope && owner.current() && !request.signal.aborted;
        setRead({ scope, status: 'loading', model: null });
        void libraryReadRequest({
            path: `items/${sourceId}/document-resource`,
            restUrl: owner.restUrl,
            headers: { 'X-WP-Nonce': owner.nonce },
            signal: request.signal,
        })
            .then((reply) => {
                if (!current()) return;
                const model = readSourceVersions(reply, sourceId);
                setRead((previous) => (current() ? { scope, status: 'ready', model } : previous));
            })
            .catch((error: unknown) => {
                if (!current()) return;
                if (isLibraryReadSessionError(error)) owner.refuse();
                else
                    setRead((previous) =>
                        current() ? { scope, status: 'error', model: null } : previous,
                    );
            })
            .finally(() => owner.release(request));
        return () => {
            request.abort();
            owner.release(request);
        };
    }, [requested, scope, sourceId, owner]);
    const currentRead = owner.current() && read.scope === scope;
    const status = currentRead ? read.status : requested ? 'loading' : 'idle';
    const versions = currentRead ? (read.model?.versions ?? []) : [];
    const missingPin = value > 0 && !versions.some((version) => version.id === value);
    return (
        <div className="mt-3">
            <label className="block text-sm font-bold" htmlFor={id}>
                {__('Pinned source version (optional)', 'free-library')}
                <select
                    id={id}
                    value={value}
                    onFocus={() => {
                        if (owner.current() && !requested) setRequested(true);
                    }}
                    onChange={(event) => {
                        if (!owner.current() || live.current !== scope) return;
                        const selected = event.target.value;
                        const choice = versions.find((version) => String(version.id) === selected);
                        if (selected === '0') onChange(0);
                        else if (status === 'ready' && choice) onChange(choice.id);
                    }}
                    className="mt-1 w-full rounded border fl-border-control-border p-2 font-normal"
                >
                    <option value={0}>{__('No pinned version', 'free-library')}</option>
                    {missingPin && (
                        <option value={value} disabled>
                            {__('Previously pinned version', 'free-library')} #{value}
                        </option>
                    )}
                    {versions.map((version) => (
                        <option key={version.id} value={version.id}>
                            {optionLabel(version)}
                        </option>
                    ))}
                </select>
            </label>
            {status === 'idle' && (
                <p className="mt-1 text-xs fl-text-muted">
                    {__('Open the selector to load source files.', 'free-library')}
                </p>
            )}
            {status === 'loading' && (
                <p role="status" className="mt-1 text-xs fl-text-muted">
                    {__('Loading source files…', 'free-library')}
                </p>
            )}
            {status === 'error' && (
                <div role="alert" className="mt-1 text-sm fl-text-danger">
                    <p>{__('Could not load source files.', 'free-library')}</p>
                    <button
                        type="button"
                        className="button mt-2"
                        onClick={() => {
                            if (
                                owner.current() &&
                                live.current === scope &&
                                read.status === 'error'
                            )
                                setAttempt((previous) => previous + 1);
                        }}
                    >
                        {__('Try again', 'free-library')}
                    </button>
                </div>
            )}
            {status === 'ready' && versions.length === 0 && (
                <p className="mt-1 text-xs fl-text-muted">
                    {__('No pinnable files found on the source record.', 'free-library')}
                </p>
            )}
        </div>
    );
}
