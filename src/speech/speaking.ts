/**
 * Whether somebody is speaking a note, or its text is still on the way. There is one microphone, so there is one
 * answer for the page. Whatever would close or replace a note by itself asks here first.
 */
interface Holder {
    speaks: boolean;
    remind: () => void;
}

export interface Microphone {
    /** From now on somebody speaks. Before that, a language is only being loaded. */
    speaks: () => void;
    giveBack: () => void;
}

let holder: Holder | null = null;

export const isSpeaking = (): boolean => holder?.speaks === true;

/** The same, for something that a person asked for and that has to wait: the note then says why. */
export const heldBySpeech = (): boolean => {
    if (!holder?.speaks) return false;
    holder.remind();
    return true;
};

/** A change that has to wait while somebody speaks, since it could take the note away. */
export const unlessSpoken =
    <Given extends unknown[]>(change: (...given: Given) => void) =>
    (...given: Given): void => {
        if (!heldBySpeech()) change(...given);
    };

/** Take the microphone, or null when another note has it. */
export const takeMicrophone = (remind: () => void = () => undefined): Microphone | null => {
    if (holder) return null;
    const mine: Holder = { speaks: false, remind };
    holder = mine;
    return {
        speaks: () => {
            mine.speaks = true;
        },
        giveBack: () => {
            if (holder === mine) holder = null;
        },
    };
};
