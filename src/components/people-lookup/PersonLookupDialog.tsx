/** Finds out who somebody is, lets one pick, and takes over what is chosen (ADR-0228). */
import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { useCallback, useEffect, useId, useRef, useState } from '@wordpress/element';
import { isRecord } from '../../utils/records';
import Icon from '../Icon';
import Modal from '../Modal';
import { primaryButtonClass, quietButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import {
    lifetime,
    missing,
    offered,
    readLook,
    wayWords,
    years,
    type Candidate,
    type Look,
    type Taking,
} from './people';

/** What to say when something was refused. The server's own words where they are about this dialog. */
function refusal(reason: unknown): string {
    const code = isRecord(reason) && typeof reason.code === 'string' ? reason.code : '';
    return code.startsWith('people_') && isRecord(reason) && typeof reason.message === 'string'
        ? reason.message
        : __('That did not work. Please try again.', 'free-library');
}

const Face = ({ src, large = false }: { src: string; large?: boolean }) =>
    src ? (
        <img
            src={src}
            alt=""
            loading="lazy"
            referrerPolicy="no-referrer"
            className={`shrink-0 rounded border object-cover fl-border-border ${large ? 'h-32 w-28' : 'h-20 w-16'}`}
        />
    ) : (
        <span
            className={`flex shrink-0 items-center justify-center rounded border fl-border-border fl-bg-sunken fl-text-muted ${large ? 'h-32 w-28' : 'h-20 w-16'}`}
        >
            <Icon name="businessman" className="text-2xl" />
        </span>
    );

const entry = (candidate: Candidate) =>
    `https://www.wikidata.org/wiki/${encodeURIComponent(candidate.wikidata)}`;

const CandidateRow = ({
    candidate,
    busy,
    onChoose,
}: {
    candidate: Candidate;
    busy: boolean;
    onChoose: () => void;
}) => (
    <li className="m-0 flex flex-wrap items-start gap-3 py-3">
        <Face src={candidate.picture?.thumb ?? ''} />
        <div className="min-w-0 flex-1 basis-48 text-sm">
            <p className="m-0 text-base font-semibold fl-text-text" dir="auto">
                {candidate.label}
            </p>
            <p className="m-0 fl-text-text">
                {[years(candidate), candidate.occupations.join(', ')].filter(Boolean).join('; ')}
            </p>
            {candidate.description && (
                <p className="m-0 fl-text-muted" dir="auto">
                    {candidate.description}
                </p>
            )}
            <p className="m-0 fl-text-muted">
                {wayWords(candidate.ways)}{' '}
                <a
                    href={entry(candidate)}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="fl-text-link underline"
                >
                    {__('Wikidata', 'free-library')}
                </a>
            </p>
        </div>
        <button
            type="button"
            disabled={busy}
            className={secondaryButtonClass}
            aria-label={sprintf(
                /* translators: 1: name of a person, 2: a few words about them. */
                __('Choose %1$s, %2$s', 'free-library'),
                candidate.label,
                [years(candidate), candidate.description].filter(Boolean).join(', ') ||
                    candidate.wikidata,
            )}
            onClick={onChoose}
        >
            {__('Choose', 'free-library')}
        </button>
    </li>
);

function Choices({
    look,
    candidate,
    chosen,
    onToggle,
}: {
    look: Look;
    candidate: Candidate;
    chosen: ReadonlySet<Taking>;
    onToggle: (taking: Taking) => void;
}) {
    const id = useId();
    const { has } = look;
    const now = (value: string) =>
        value
            ? /* translators: %s: value of a detail as it is now, such as a title. */
              sprintf(__('Now: %s', 'free-library'), value)
            : __('Now empty', 'free-library');
    const row = (taking: Taking): { title: string; found: JSX.Element; before: JSX.Element } => {
        switch (taking) {
            case 'photo':
                return {
                    title: __('Photograph', 'free-library'),
                    found: (
                        <span className="mt-1 flex items-center gap-3">
                            {has.photo && (
                                <>
                                    <Face src={has.photo} large />
                                    <Icon name="arrow-right-alt2" className="fl-text-muted" />
                                </>
                            )}
                            <Face src={candidate.picture?.thumb ?? ''} large />
                        </span>
                    ),
                    before: (
                        <>
                            {[candidate.picture?.by, candidate.picture?.licence]
                                .filter(Boolean)
                                .join(', ')}
                        </>
                    ),
                };
            case 'bio':
                return {
                    title: __('Biography', 'free-library'),
                    found: <>{candidate.bio?.text}</>,
                    before: (
                        <>
                            {[__('From Wikipedia, CC BY-SA.', 'free-library'), now(has.bio)].join(
                                ' ',
                            )}
                        </>
                    ),
                };
            case 'dates':
                return {
                    title: __('Dates', 'free-library'),
                    found: <>{lifetime(candidate)}</>,
                    before: <>{now(lifetime(has))}</>,
                };
            default:
                return {
                    title: __('Number in Wikidata', 'free-library'),
                    found: <>{candidate.wikidata}</>,
                    before: <>{now(has.number)}</>,
                };
        }
    };
    return (
        <fieldset className="m-0 border-0 p-0">
            <legend className="mb-1 p-0 font-semibold fl-text-text">
                {__('What to take over', 'free-library')}
            </legend>
            <ul className="m-0 list-none divide-y divide-fl-border-border p-0">
                {offered(candidate, has).map((taking) => {
                    const { title, found, before } = row(taking);
                    return (
                        <li key={taking} className="m-0">
                            <label
                                htmlFor={`${id}-${taking}`}
                                className="flex cursor-pointer items-start gap-3 py-3"
                            >
                                <input
                                    id={`${id}-${taking}`}
                                    type="checkbox"
                                    className="mt-1"
                                    aria-label={title}
                                    checked={chosen.has(taking)}
                                    onChange={() => onToggle(taking)}
                                />
                                <span className="min-w-0 flex-1">
                                    <span className="block text-sm font-semibold fl-text-muted">
                                        {title}
                                    </span>
                                    <span className="block break-words fl-text-text" dir="auto">
                                        {found}
                                    </span>
                                    <span className="line-clamp-3 break-words text-sm fl-text-muted">
                                        {before}
                                    </span>
                                </span>
                            </label>
                        </li>
                    );
                })}
            </ul>
        </fieldset>
    );
}

interface PersonLookupDialogProps {
    author: { readonly id: number; readonly name: string };
    /** Whether the person waits as a suggestion, which can be put away. */
    waiting?: boolean;
    /** `changed` when something was taken over or put away, so that the page can show it. */
    onClose: (changed: boolean) => void;
}

export default function PersonLookupDialog({
    author,
    waiting = false,
    onClose,
}: PersonLookupDialogProps) {
    const [look, setLook] = useState<Look | null>(null);
    const [candidate, setCandidate] = useState<Candidate | null>(null);
    const [chosen, setChosen] = useState<ReadonlySet<Taking>>(new Set());
    const [busy, setBusy] = useState(false);
    /** While something is being written the dialog stays, or the page would not learn of it. */
    const [writing, setWriting] = useState(false);
    const [error, setError] = useState('');
    const mounted = useRef(true);
    const path = `authors/${author.id}/lookup`;

    const read = useCallback(async () => {
        const answer = readLook(
            await apiFetch<unknown>({
                path,
                method: 'POST',
                // Whoever waits was looked up already, so the dialog opens at once.
                ...(waiting && { data: { suggested: true } }),
            }),
        );
        if (mounted.current) setLook(answer);
        return answer;
    }, [path, waiting]);
    const ask = useCallback(async (request: () => Promise<unknown>) => {
        setBusy(true);
        setError('');
        try {
            await request();
        } catch (reason) {
            if (mounted.current) setError(refusal(reason));
        } finally {
            if (mounted.current) setBusy(false);
        }
    }, []);
    const write = useCallback(
        async (request: () => Promise<unknown>) => {
            setWriting(true);
            await ask(request);
            if (mounted.current) setWriting(false);
        },
        [ask],
    );
    const close = () => {
        if (!writing) onClose(false);
    };
    useEffect(() => {
        mounted.current = true;
        void ask(read);
        return () => {
            mounted.current = false;
        };
    }, [ask, read]);

    const choose = (one: Candidate, has: Look['has']) => {
        setError('');
        setCandidate(one);
        setChosen(missing(one, has));
    };
    const take = () =>
        write(async () => {
            if (!look || !candidate) return;
            try {
                await apiFetch<unknown>({
                    path: `${path}/take`,
                    method: 'POST',
                    data: { wikidata: candidate.wikidata, take: [...chosen], seen: look.seen },
                });
                if (mounted.current) onClose(true);
            } catch (reason) {
                // Whoever was faster is shown before anything is chosen again.
                if (isRecord(reason) && reason.code === 'people_changed') {
                    const latest = await read();
                    const same = latest.candidates.find(
                        ({ wikidata }) => wikidata === candidate.wikidata,
                    );
                    if (mounted.current) {
                        if (same) choose(same, latest.has);
                        else setCandidate(null);
                    }
                }
                throw reason;
            }
        });
    const toggle = (taking: Taking) =>
        setChosen((before) => {
            const next = new Set(before);
            if (!next.delete(taking)) next.add(taking);
            return next;
        });

    return (
        <Modal
            title={sprintf(
                /* translators: %s: name of a person. */
                __('Who is %s?', 'free-library'),
                author.name,
            )}
            isOpen
            onClose={close}
            className="free-library-modal-large"
        >
            <p role="status" className={busy ? 'mb-3 text-sm' : 'sr-only'}>
                {busy
                    ? look
                        ? __('One moment…', 'free-library')
                        : __('Looking in Wikidata and Open Library…', 'free-library')
                    : ''}
            </p>
            {error && (
                <p
                    role="alert"
                    className="mb-4 rounded-md border p-3 text-sm fl-border-control-border fl-bg-warning-surface fl-text-warning"
                >
                    {error}
                </p>
            )}
            {look && !candidate && look.candidates.length === 0 && (
                <p className="m-0">
                    {__(
                        'Wikidata knows nobody by this name who fits. Another way of writing the name may help.',
                        'free-library',
                    )}
                </p>
            )}
            {look && !candidate && look.candidates.length > 0 && (
                <ul className="m-0 list-none divide-y divide-fl-border-border p-0">
                    {look.candidates.map((one) => (
                        <CandidateRow
                            key={one.wikidata}
                            candidate={one}
                            busy={busy}
                            onChoose={() => choose(one, look.has)}
                        />
                    ))}
                </ul>
            )}
            {look && candidate && (
                <>
                    <p className="mt-0">
                        <strong dir="auto">{candidate.label}</strong>
                        {candidate.description && `, ${candidate.description}`}
                    </p>
                    <Choices look={look} candidate={candidate} chosen={chosen} onToggle={toggle} />
                </>
            )}
            <div className="mt-6 flex flex-wrap items-center gap-2 border-t pt-4 fl-border-border">
                {candidate && (
                    <>
                        <button
                            type="button"
                            className={primaryButtonClass}
                            disabled={busy || chosen.size === 0}
                            onClick={() => void take()}
                        >
                            {__('Take over what is ticked', 'free-library')}
                        </button>
                        <button
                            type="button"
                            className={quietButtonClass}
                            disabled={busy}
                            onClick={() => {
                                setError('');
                                setCandidate(null);
                            }}
                        >
                            {__('Back', 'free-library')}
                        </button>
                    </>
                )}
                {!candidate && waiting && look && (
                    <button
                        type="button"
                        className={secondaryButtonClass}
                        disabled={busy}
                        onClick={() =>
                            void write(async () => {
                                await apiFetch<unknown>({ path, method: 'DELETE' });
                                if (mounted.current) onClose(true);
                            })
                        }
                    >
                        {__('None of them', 'free-library')}
                    </button>
                )}
                {!candidate && (
                    <button
                        type="button"
                        className={quietButtonClass}
                        disabled={writing}
                        onClick={close}
                    >
                        {__('Close', 'free-library')}
                    </button>
                )}
            </div>
        </Modal>
    );
}
