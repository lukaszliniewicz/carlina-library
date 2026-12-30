/** What runs beside the page. The addresses are the build's, so they stand apart from what can be tested without it. */
export const makeSpeechWorker = (): Worker =>
    new Worker(new URL('./speech.worker', import.meta.url));

export const listenerAddress = (): string =>
    new URL('./listener.worklet.js', import.meta.url).toString();
