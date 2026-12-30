/** All that speaking a note takes. A chunk of its own, which only a press on the microphone asks for. */
export { listen, type Listening } from './microphone';
export { isLoaded, speakNote, type SpokenNote } from './speechEngine';
export { sendNote } from './serverNote';
export { areKept } from './speechFiles';
