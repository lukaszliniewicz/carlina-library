import { useId } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import Modal from '../Modal';
import { categoryParentChoices, type CategoryRegistry } from '../../utils/categoryRegistry';

export interface CategoryEditDraft {
    readonly id: number;
    readonly name: string;
    readonly description: string;
    readonly parent: number;
}
interface Props {
    draft: CategoryEditDraft;
    registry: CategoryRegistry;
    pending: boolean;
    canSave: boolean;
    onChange: (draft: CategoryEditDraft) => void;
    onClose: () => void;
    onSave: () => void;
}

/** Category-only fields; resource-type configuration has a separate editor. */
const CategoryEditor = ({
    draft,
    registry,
    pending,
    canSave,
    onChange,
    onClose,
    onSave,
}: Props) => {
    const prefix = useId();
    const parents = categoryParentChoices(registry, draft.id);
    const validParent =
        draft.parent === 0 || parents.some(({ category }) => category.id === draft.parent);
    return (
        <Modal isOpen trapFocus onClose={onClose} title={__('Edit category', 'free-library')}>
            <div className="space-y-4">
                {!canSave && (
                    <p role="alert" className="text-sm fl-text-muted">
                        {__(
                            'This category draft needs review. Your text is kept here to copy. Reopen the category before saving again.',
                            'free-library',
                        )}
                    </p>
                )}
                <div>
                    <label htmlFor={`${prefix}-name`} className="block text-sm font-bold mb-1">
                        {__('Category Name', 'free-library')}
                    </label>
                    <input
                        id={`${prefix}-name`}
                        type="text"
                        value={draft.name}
                        readOnly={pending || !canSave}
                        onChange={(event) => onChange({ ...draft, name: event.target.value })}
                        className="w-full p-2 border fl-border-control-border rounded fl-bg-surface fl-text-text"
                    />
                </div>
                <div>
                    <label
                        htmlFor={`${prefix}-description`}
                        className="block text-sm font-bold mb-1"
                    >
                        {__('Description', 'free-library')}
                    </label>
                    <textarea
                        id={`${prefix}-description`}
                        value={draft.description}
                        readOnly={pending || !canSave}
                        rows={4}
                        onChange={(event) =>
                            onChange({ ...draft, description: event.target.value })
                        }
                        className="w-full p-2 border fl-border-control-border rounded fl-bg-surface fl-text-text"
                    />
                </div>
                <div>
                    <label htmlFor={`${prefix}-parent`} className="block text-sm font-bold mb-1">
                        {__('Parent Category', 'free-library')}
                    </label>
                    <select
                        id={`${prefix}-parent`}
                        value={draft.parent}
                        disabled={pending || !canSave}
                        onChange={(event) =>
                            onChange({ ...draft, parent: Number(event.target.value) })
                        }
                        className="w-full p-2 border fl-border-control-border rounded fl-bg-surface fl-text-text"
                    >
                        <option value="0">{__('No Parent (Top Level)', 'free-library')}</option>
                        {!validParent && (
                            <option value={draft.parent} disabled>
                                {sprintf(
                                    /* translators: %d: ID of the unavailable parent category. */
                                    __('Unavailable parent (#%d)', 'free-library'),
                                    draft.parent,
                                )}
                            </option>
                        )}
                        {parents.map(({ category, depth }) => (
                            <option key={category.id} value={category.id}>
                                {'- '.repeat(depth) + category.name}
                            </option>
                        ))}
                    </select>
                </div>
                <div className="flex justify-end gap-3 border-t fl-border-border pt-4">
                    <button type="button" onClick={onClose} disabled={pending} className="button">
                        {__('Cancel', 'free-library')}
                    </button>
                    <button
                        type="button"
                        onClick={onSave}
                        disabled={pending || !canSave || !validParent || !draft.name.trim()}
                        className="button button-primary disabled:opacity-50"
                    >
                        {pending ? __('Saving…', 'free-library') : __('Save', 'free-library')}
                    </button>
                </div>
            </div>
        </Modal>
    );
};
export default CategoryEditor;
