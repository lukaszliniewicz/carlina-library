/** A server that writes down spoken notes (ADR-0235). It is tried and kept at once, not with "Save". */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
    forgetSpeechService,
    readSpeechService,
    setSpeechService,
    type SpeechService,
} from '../../services/speechService';
import { primaryButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import { fieldClass } from './settingsFields';

const words = (error: unknown) => (error instanceof Error ? error.message : String(error));

export default function SpeechServer({ id }: { id: string }) {
    /** Undefined until the library said it. */
    const [service, setService] = useState<SpeechService | null | undefined>();
    const [draft, setDraft] = useState<{ address: string; model: string; key: string } | null>(
        null,
    );
    const [busy, setBusy] = useState(false);
    const [said, setSaid] = useState<{ text: string; wrong: boolean } | null>(null);
    const life = useRef<AbortController | null>(null);
    const firstField = useRef<HTMLInputElement>(null);
    const openButton = useRef<HTMLButtonElement>(null);
    const isOpen = draft !== null;
    const wasOpen = useRef(false);

    useEffect(() => {
        const controller = new AbortController();
        life.current = controller;
        readSpeechService(controller.signal)
            .then(setService)
            .catch((error: unknown) => {
                if (!controller.signal.aborted) setSaid({ text: words(error), wrong: true });
            });
        return () => controller.abort();
    }, []);
    useEffect(() => {
        if (isOpen) firstField.current?.focus();
        else if (wasOpen.current) openButton.current?.focus();
        wasOpen.current = isOpen;
    }, [isOpen]);

    const change = async (work: () => Promise<SpeechService | null>, done: string) => {
        if (busy) return;
        setBusy(true);
        setSaid(null);
        try {
            const now = await work();
            if (life.current?.signal.aborted) return;
            setService(now);
            setDraft(null);
            setSaid({ text: done, wrong: false });
        } catch (error) {
            if (life.current?.signal.aborted) return;
            setSaid({ text: words(error), wrong: true });
        }
        setBusy(false);
    };
    const keep = () => {
        if (!draft) return;
        // An empty field keeps the key that is there, as the text below it says.
        const key = draft.key === '' && service?.has_key ? null : draft.key;
        void change(
            () => setSpeechService({ address: draft.address, model: draft.model, key }),
            __(
                'The server answered, and is kept. People see it in their notes once they load the page again.',
                'free-library',
            ),
        );
    };
    const field = (
        name: 'address' | 'model' | 'key',
        label: string,
        help: string,
        more: { type?: string; inputMode?: 'url'; autoComplete?: string } = {},
    ) =>
        draft && (
            <div className="space-y-1.5 text-sm">
                <label className="block font-semibold" htmlFor={`${id}-${name}`}>
                    {label}
                </label>
                <input
                    {...more}
                    ref={name === 'address' ? firstField : undefined}
                    id={`${id}-${name}`}
                    className={fieldClass}
                    spellCheck={false}
                    value={draft[name]}
                    readOnly={busy}
                    aria-describedby={`${id}-${name}-help`}
                    onChange={(event) => setDraft({ ...draft, [name]: event.target.value })}
                    onKeyDown={(event) => {
                        // The settings around this are a form of their own, and would be saved.
                        if (event.key !== 'Enter') return;
                        event.preventDefault();
                        keep();
                    }}
                />
                <p id={`${id}-${name}-help`} className="m-0 text-xs fl-text-muted">
                    {help}
                </p>
            </div>
        );

    return (
        <div role="group" aria-labelledby={`${id}-label`} aria-describedby={`${id}-help`}>
            <p id={`${id}-label`} className="m-0 text-sm font-semibold">
                {__('A server that writes notes down', 'free-library')}
            </p>
            <p id={`${id}-help`} className="m-0 mt-1 text-sm leading-relaxed fl-text-muted">
                {__(
                    'Instead of their own device, or beside it, people can have a server write down what they say: one of your own, or a service you have an account with. It has to know OpenAI’s way of asking (/v1/audio/transcriptions), as audio.cpp, Speaches and LocalAI do. The recording goes there through this library, which keeps none. People are asked before the first one, and each may send an hour a day.',
                    'free-library',
                )}
            </p>
            {service && !draft && (
                <p className="m-0 mt-2 break-words text-sm fl-text-text">
                    {sprintf(
                        /* translators: 1: address of a server, 2: name of a speech model. */
                        __('%1$s with the model %2$s.', 'free-library'),
                        service.address,
                        service.model,
                    )}{' '}
                    {!service.encrypted &&
                        __(
                            'The way there is not encrypted: recordings can be read on the network between the two, and so can a key.',
                            'free-library',
                        )}
                </p>
            )}
            {draft && (
                <div className="mt-3 space-y-4">
                    {field(
                        'address',
                        __('Address', 'free-library'),
                        __(
                            'As far as the version, for example https://speech.example.org/v1',
                            'free-library',
                        ),
                        { inputMode: 'url' },
                    )}
                    {field(
                        'model',
                        __('Model', 'free-library'),
                        __('Its name, as the server calls it.', 'free-library'),
                    )}
                    {field(
                        'key',
                        __('Key', 'free-library'),
                        service?.has_key
                            ? __(
                                  'Leave it empty to keep the present one. That works for the same server only.',
                                  'free-library',
                              )
                            : __('Leave it empty if the server wants none.', 'free-library'),
                        { type: 'password', autoComplete: 'new-password' },
                    )}
                </div>
            )}
            {service !== undefined && (
                <div className="mt-3 flex flex-wrap gap-3">
                    {draft ? (
                        <>
                            <button
                                type="button"
                                className={`${primaryButtonClass} aria-disabled:cursor-not-allowed aria-disabled:opacity-60`}
                                aria-disabled={busy}
                                onClick={keep}
                            >
                                {busy
                                    ? __('Trying the server…', 'free-library')
                                    : __('Try and keep', 'free-library')}
                            </button>
                            <button
                                type="button"
                                className={secondaryButtonClass}
                                disabled={busy}
                                onClick={() => {
                                    setDraft(null);
                                    setSaid(null);
                                }}
                            >
                                {__('Cancel', 'free-library')}
                            </button>
                        </>
                    ) : (
                        <>
                            <button
                                ref={openButton}
                                type="button"
                                className={secondaryButtonClass}
                                onClick={() => {
                                    setSaid(null);
                                    setDraft({
                                        address: service?.address ?? '',
                                        model: service?.model ?? '',
                                        key: '',
                                    });
                                }}
                            >
                                {service
                                    ? __('Change the server', 'free-library')
                                    : __('Set a server', 'free-library')}
                            </button>
                            {service && (
                                <button
                                    type="button"
                                    className={secondaryButtonClass}
                                    disabled={busy}
                                    onClick={() => {
                                        openButton.current?.focus();
                                        void change(
                                            forgetSpeechService,
                                            __('The server and its key are gone.', 'free-library'),
                                        );
                                    }}
                                >
                                    {__('Remove the server', 'free-library')}
                                </button>
                            )}
                        </>
                    )}
                </div>
            )}
            <p
                role="status"
                className={`m-0 mt-2 text-sm ${said?.wrong ? 'fl-text-danger' : 'fl-text-muted'}`}
            >
                {said?.text}
            </p>
        </div>
    );
}
