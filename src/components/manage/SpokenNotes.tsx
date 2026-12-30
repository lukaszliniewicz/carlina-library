/** Which languages people can speak their notes in (ADR-0234). Each is fetched and removed at once, not with "Save". */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
    fetchSpeechModel,
    readSpeechModels,
    removeSpeechModel,
    type SpeechModel,
} from '../../services/speechModels';
import { siteForbidsMicrophone } from '../../speech/speechOffer';
import { getItemLanguageLabel } from '../item-view/languagePresentation';
import { secondaryButtonClass } from '../ui/buttonStyles';

const names = (model: SpeechModel) => model.languages.map(getItemLanguageLabel).join(', ');

export default function SpokenNotes({ id }: { id: string }) {
    const [models, setModels] = useState<SpeechModel[] | null>(null);
    const [busy, setBusy] = useState<{ id: string; part: number | null } | null>(null);
    const [said, setSaid] = useState<{ text: string; wrong: boolean } | null>(null);
    const life = useRef<AbortController | null>(null);
    const presses = useRef(0);
    /** Whether the list may say something else than the server, after a change that went only half way. */
    const behind = useRef(false);

    useEffect(() => {
        const controller = new AbortController();
        life.current = controller;
        readSpeechModels(controller.signal)
            .then(setModels)
            .catch((error: Error) => {
                if (!controller.signal.aborted) setSaid({ text: error.message, wrong: true });
            });
        return () => controller.abort();
    }, []);

    const change = async (model: SpeechModel, work: (signal: AbortSignal) => Promise<void>) => {
        const signal = life.current?.signal;
        if (!signal || busy) return;
        presses.current += 1;
        const getting = sprintf(
            /* translators: %s: names of languages. */
            __('Getting %s. This takes a moment.', 'free-library'),
            names(model),
        );
        setSaid(model.here ? null : { text: getting, wrong: false });
        setBusy({ id: model.id, part: null });
        try {
            await work(signal);
            if (signal.aborted) return;
            setModels(
                (all) =>
                    all?.map((each) =>
                        each.id === model.id ? { ...each, here: !model.here } : each,
                    ) ?? null,
            );
            setSaid({
                text: model.here
                    ? /* translators: %s: names of languages. */
                      sprintf(__('Removed: %s.', 'free-library'), names(model))
                    : sprintf(
                          /* translators: %s: names of languages. */
                          __(
                              'Here now: %s. People see a microphone in their notes once they load the page again.',
                              'free-library',
                          ),
                          names(model),
                      ),
                wrong: false,
            });
        } catch (error) {
            if (signal.aborted) return;
            setSaid({ text: error instanceof Error ? error.message : String(error), wrong: true });
            // A part of it may have happened all the same.
            behind.current = true;
        }
        if (behind.current) {
            // Nobody waits for this answer. A later press outdates it, and asks again when it is through.
            const mine = presses.current;
            void readSpeechModels(signal)
                .then((all) => {
                    if (presses.current !== mine) return;
                    behind.current = false;
                    setModels(all);
                })
                .catch(() => undefined);
        }
        if (!signal.aborted) setBusy(null);
    };

    return (
        <div role="group" aria-labelledby={`${id}-label`} aria-describedby={`${id}-help`}>
            <p id={`${id}-label`} className="m-0 text-sm font-semibold">
                {__('Spoken notes', 'free-library')}
            </p>
            <p id={`${id}-help`} className="m-0 mt-1 text-sm leading-relaxed fl-text-muted">
                {__(
                    'People can speak their notes in the languages you get here. The server fetches each language once from GitHub (the TinyASR project), and everybody’s browser loads it from this library when they first use it. What they say is written down on their own device and goes nowhere.',
                    'free-library',
                )}
            </p>
            {(!window.isSecureContext || siteForbidsMicrophone()) && (
                <p className="m-0 mt-2 text-sm leading-relaxed fl-text-text">
                    {window.isSecureContext
                        ? __(
                              'This website forbids its pages to use the microphone (the header Permissions-Policy). Until that is changed, nobody sees the microphone.',
                              'free-library',
                          )
                        : __(
                              'This address has no HTTPS, and browsers give the microphone only to pages that do. Nobody sees it here.',
                              'free-library',
                          )}
                </p>
            )}
            {models && (
                <ul className="m-0 mt-3 list-none divide-y divide-fl-border-border p-0">
                    {models.map((model) => {
                        const now = busy?.id === model.id ? busy : null;
                        return (
                            <li
                                key={model.id}
                                className="m-0 flex flex-wrap items-center gap-x-4 gap-y-2 py-2 text-sm"
                            >
                                <span className="min-w-0 flex-1 basis-48 break-words">
                                    {names(model)}
                                </span>
                                {now && !model.here ? (
                                    <span
                                        role="progressbar"
                                        aria-label={
                                            /* translators: %s: names of languages. */
                                            sprintf(__('Getting %s', 'free-library'), names(model))
                                        }
                                        aria-valuemin={0}
                                        aria-valuemax={100}
                                        aria-valuenow={Math.round((now.part ?? 0) * 100)}
                                        className="tabular-nums fl-text-muted"
                                    >
                                        {Math.round((now.part ?? 0) * 100)} %
                                    </span>
                                ) : (
                                    <span className="tabular-nums fl-text-muted">
                                        {sprintf(
                                            /* translators: %d: size in megabytes. */
                                            __('%d MB', 'free-library'),
                                            Math.round(model.bytes / 1000000),
                                        )}
                                    </span>
                                )}
                                <button
                                    type="button"
                                    className={`${secondaryButtonClass} min-w-24 aria-disabled:cursor-not-allowed aria-disabled:opacity-60`}
                                    // Not `disabled`: the focus would be lost with the first press.
                                    aria-disabled={busy !== null}
                                    aria-label={
                                        model.here
                                            ? /* translators: %s: names of languages. */
                                              sprintf(__('Remove %s', 'free-library'), names(model))
                                            : /* translators: %s: names of languages. */
                                              sprintf(__('Get %s', 'free-library'), names(model))
                                    }
                                    onClick={() =>
                                        void change(model, (signal) =>
                                            model.here
                                                ? removeSpeechModel(model.id)
                                                : fetchSpeechModel(
                                                      model.id,
                                                      (part) => setBusy({ id: model.id, part }),
                                                      signal,
                                                  ),
                                        )
                                    }
                                >
                                    {model.here
                                        ? __('Remove', 'free-library')
                                        : __('Get', 'free-library')}
                                </button>
                            </li>
                        );
                    })}
                </ul>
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
