/** A file that a program made of another one (ADR-0209), as readers and editors are told of it. */
import { __, sprintf } from '@wordpress/i18n';
import { isRecord } from '../utils/records';

export interface MadeByMachine {
    /** Format of the file it was made from, in capitals, such as PDF. */
    sourceFormat: string;
}

/** Null for a file that nobody said a program made. */
export function readMadeByMachine(value: unknown): MadeByMachine | null {
    if (!isRecord(value) || typeof value.kind !== 'string') return null;
    return {
        sourceFormat:
            typeof value.source_format === 'string' ? value.source_format.toUpperCase() : '',
    };
}

/** Who did something with it, when, and whether through an agent. */
export interface EditionAct {
    at: string | null;
    by: { id: number; name: string };
    through: string;
}

/** What those who may edit the item are told beside that. */
export interface EditionRecord {
    source_format: string;
    source_version_id: number;
    made_with: { tool: string; version: string; model: string; voice: string };
    brought: EditionAct;
    published: EditionAct | null;
}

const isAct = (value: unknown): value is EditionAct =>
    isRecord(value) && isRecord(value.by) && typeof value.by.name === 'string';

export const isEditionRecord = (value: unknown): value is EditionRecord =>
    isRecord(value) &&
    typeof value.source_format === 'string' &&
    typeof value.source_version_id === 'number' &&
    isRecord(value.made_with) &&
    typeof value.made_with.tool === 'string' &&
    isAct(value.brought) &&
    (value.published === null || isAct(value.published));

/** The note beside such a file, wherever a reader can open or download it. */
export const machineNote = ({ sourceFormat }: MadeByMachine): string =>
    sourceFormat
        ? sprintf(
              /* translators: %s: file format such as PDF. */
              __('Made by machine from the %s. It may contain mistakes.', 'free-library'),
              sourceFormat,
          )
        : __('Made by machine. It may contain mistakes.', 'free-library');
