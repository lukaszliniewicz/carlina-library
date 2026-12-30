/** The calls into TinyASR's WebAssembly (`include/tinyasr.h` at the commit in `src/vendor/tinyasr`). */

interface Program {
    memory: WebAssembly.Memory;
    tinyasr_alloc: (bytes: number) => number;
    tinyasr_dealloc: (at: number, bytes: number) => void;
    tinyasr_load: (
        pack: number,
        packBytes: number,
        detector: number,
        detectorBytes: number,
        error: number,
        errorBytes: number,
    ) => number;
    tinyasr_file_new: (
        models: number,
        language: number,
        beam: number,
        error: number,
        errorBytes: number,
    ) => number;
    tinyasr_file_push: (recording: number, sound: number, samples: number) => void;
    tinyasr_file_finish: (recording: number) => void;
    tinyasr_file_next: (recording: number) => number;
    tinyasr_file_free: (recording: number) => void;
}

/** One word, and whether it belongs to the one before it without a space. */
interface Word {
    text: string;
    join?: boolean;
}

const ERROR_BYTES = 512;
/** One way at a time: the makers' page does it so, and wider is slower for next to nothing. */
const BEAM = 1;

export const joinWords = (words: ReadonlyArray<Word>): string =>
    words
        .map((word, index) => (index > 0 && !word.join ? ' ' : '') + word.text)
        .join('')
        // An end that sounds open gets three dots. Whoever pressed Stop was done.
        .replace(/\s*(?:\.{3}|…)$/u, '')
        .trim();

export class Tinyasr {
    private models = 0;
    private recording = 0;
    private words: Word[] = [];

    private constructor(private readonly program: Program) {}

    static async start(bytes: ArrayBuffer): Promise<Tinyasr> {
        const { instance } = await WebAssembly.instantiate(bytes, {
            env: { now: () => performance.now() / 1000 },
        });
        return new Tinyasr(instance.exports as unknown as Program);
    }

    private get bytes() {
        // The memory can grow with every call, and then its old view is empty.
        return new Uint8Array(this.program.memory.buffer);
    }

    private read(at: number): string {
        const { bytes } = this;
        const end = bytes.indexOf(0, at);
        return new TextDecoder().decode(bytes.slice(at, end === -1 ? undefined : end));
    }

    private lend<Answer>(content: Uint8Array, work: (at: number) => Answer): Answer {
        const at = this.program.tinyasr_alloc(content.length);
        this.bytes.set(content, at);
        try {
            return work(at);
        } finally {
            this.program.tinyasr_dealloc(at, content.length);
        }
    }

    private must(call: (error: number) => number): number {
        return this.lend(new Uint8Array(ERROR_BYTES), (error) => {
            const made = call(error);
            if (!made) throw new Error(this.read(error) || 'TinyASR refused.');
            return made;
        });
    }

    load(pack: Uint8Array, detector: Uint8Array): void {
        this.models = this.lend(pack, (packAt) =>
            this.lend(detector, (detectorAt) =>
                this.must((error) =>
                    this.program.tinyasr_load(
                        packAt,
                        pack.length,
                        detectorAt,
                        detector.length,
                        error,
                        ERROR_BYTES,
                    ),
                ),
            ),
        );
    }

    begin(language: string): void {
        this.drop();
        this.recording = this.lend(new TextEncoder().encode(`${language}\0`), (code) =>
            this.must((error) =>
                this.program.tinyasr_file_new(this.models, code, BEAM, error, ERROR_BYTES),
            ),
        );
    }

    hear(sound: Float32Array): void {
        if (!this.recording) return;
        this.lend(new Uint8Array(sound.buffer, sound.byteOffset, sound.byteLength), (at) =>
            this.program.tinyasr_file_push(this.recording, at, sound.length),
        );
        this.collect();
    }

    /** What is written down so far. Asks nothing of the program, so it can be read when that has failed. */
    get text(): string {
        return joinWords(this.words);
    }

    finish(): string {
        if (!this.recording) return '';
        this.program.tinyasr_file_finish(this.recording);
        this.collect();
        const { text } = this;
        this.drop();
        return text;
    }

    drop(): void {
        if (this.recording) this.program.tinyasr_file_free(this.recording);
        this.recording = 0;
        this.words = [];
    }

    private collect(): void {
        for (;;) {
            const at = this.program.tinyasr_file_next(this.recording);
            if (!at) return;
            this.words.push(...(JSON.parse(this.read(at)) as Word[]));
        }
    }
}
