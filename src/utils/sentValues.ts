/**
 * What a field has told its form. The form hands each value back a moment later, and whoever types fast
 * is further on by then: an answer that is late is no news, and must not replace what is written.
 */
export const createSentValues = () => {
    let sent: string[] = [];
    return {
        add: (value: string) => {
            // A form that never answers must not make this grow.
            sent = [...sent.slice(-99), value];
        },
        /** Whether the form only repeats this. What was sent before it is answered as well. */
        isAnswer: (value: string): boolean => {
            // The first one: somebody types a letter and takes it away again, and both answers are still to come.
            const at = sent.indexOf(value);
            if (at < 0) return false;
            sent = sent.slice(at + 1);
            return true;
        },
    };
};
