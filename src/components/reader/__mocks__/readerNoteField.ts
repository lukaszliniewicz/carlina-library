/** For tests of what happens around a note: its text is in a plain field, which is there at once. */
import ReaderNotePlainField from '../ReaderNotePlainField';

export const readerNoteFieldNow = () => ReaderNotePlainField;
export const loadReaderNoteField = () => Promise.resolve(ReaderNotePlainField);
export const useReaderNoteFieldEarly = () => undefined;
