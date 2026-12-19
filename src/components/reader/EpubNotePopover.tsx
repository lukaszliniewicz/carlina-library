import { createElement, type RefObject } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { ReactNode } from 'react';
import type { EpubNoteNode, EpubNoteState } from './epubNotes';
import { ReaderPopover } from './ReaderPopover';

const renderNodes = (nodes: EpubNoteNode[], prefix = ''): ReactNode =>
    nodes.map((node, index) => {
        if (typeof node === 'string') return node;
        const key = `${prefix}-${index}`;
        return createElement(
            node.tag,
            {
                key,
                ...(node.href
                    ? { href: node.href, target: '_blank', rel: 'noopener noreferrer' }
                    : {}),
            },
            node.tag === 'br' ? undefined : renderNodes(node.children, key),
        );
    });

interface Props {
    note: EpubNoteState;
    onClose: () => void;
    onNavigate: (target: string) => void;
    stageRef?: RefObject<HTMLElement | null>;
}

export const EpubNotePopover = ({ note, onClose, onNavigate, stageRef }: Props) => {
    let title: string;
    if (note.label) {
        /* translators: %s: note number or label as printed in the book. */
        title = sprintf(__('Note %s', 'free-library'), note.label);
    } else {
        title = __('Note', 'free-library');
    }
    return (
        <ReaderPopover
            title={title}
            onClose={onClose}
            anchor={note.opener}
            {...(stageRef ? { stageRef } : {})}
        >
            <div aria-live="polite" aria-busy={note.status === 'loading'}>
                {note.status === 'loading' && <p>{__('Loading note...', 'free-library')}</p>}
                {note.status === 'error' && (
                    <p>
                        {__(
                            'This note could not be displayed here. Your reading position has not changed.',
                            'free-library',
                        )}
                    </p>
                )}
                {note.status === 'ready' && (
                    <div className="space-y-2 [&_a]:underline [&_p]:my-2 [&_ul]:list-disc [&_ol]:list-decimal [&_ul]:pl-5 [&_ol]:pl-5">
                        {renderNodes(note.content)}
                    </div>
                )}
                {note.truncated && (
                    <p className="text-sm fl-text-muted">
                        {__(
                            'This long note is shortened here. Open it in the book to read the rest.',
                            'free-library',
                        )}
                    </p>
                )}
                {note.target && (
                    <p className="mt-3">
                        <button
                            type="button"
                            onClick={() => onNavigate(note.target!)}
                            className="text-sm fl-text-link hover:underline"
                        >
                            {__('Go to the note in the book', 'free-library')}
                        </button>
                    </p>
                )}
            </div>
        </ReaderPopover>
    );
};
