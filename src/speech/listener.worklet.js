// Runs beside the browser's sound: brings the microphone to 16 kHz, one channel, and hands it over in small pieces.
// The microphone keeps its own rate, because some devices give silence when they are asked for another. This file goes
// out as it is, so it uses nothing that has to be translated.
class Listener extends AudioWorkletProcessor {
    constructor() {
        super();
        this.ratio = sampleRate / 16000;
        // Each sample at 16 kHz is the mean of the stretch it stands for, which also keeps out what lies above.
        this.sum = 0;
        this.filled = 0;
        this.piece = new Float32Array(1600);
        this.length = 0;
        this.over = false;
        this.port.onmessage = () => {
            this.hand();
            this.port.postMessage(null);
            this.over = true;
        };
    }

    hand() {
        if (!this.length) return;
        const piece = this.piece.slice(0, this.length);
        this.length = 0;
        this.port.postMessage(piece, [piece.buffer]);
    }

    process(inputs) {
        const channels = inputs[0];
        if (this.over) return false;
        if (!channels || !channels.length) return true;
        for (let index = 0; index < channels[0].length; index += 1) {
            let value = 0;
            for (const channel of channels) value += channel[index];
            value /= channels.length;
            let rest = 1;
            while (this.filled + rest >= this.ratio) {
                const part = this.ratio - this.filled;
                this.piece[this.length] = (this.sum + value * part) / this.ratio;
                this.length += 1;
                if (this.length === this.piece.length) this.hand();
                rest -= part;
                this.sum = 0;
                this.filled = 0;
            }
            this.sum += value * rest;
            this.filled += rest;
        }
        return true;
    }
}
registerProcessor('carlina-listener', Listener);
