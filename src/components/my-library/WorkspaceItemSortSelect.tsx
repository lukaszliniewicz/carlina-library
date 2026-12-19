import { __ } from '@wordpress/i18n';
import SelectField from '../ui/SelectField';

export type WorkspaceItemSortOption = 'recent' | 'title';

const getWorkspaceItemSortLabel = (sortOption: WorkspaceItemSortOption) =>
    sortOption === 'title'
        ? __('Title A to Z', 'free-library')
        : __('Recently updated', 'free-library');

export default function WorkspaceItemSortSelect({
    id,
    label,
    value,
    onChange,
}: {
    id: string;
    label: string;
    value: WorkspaceItemSortOption;
    onChange: (value: WorkspaceItemSortOption) => void;
}) {
    return (
        <label htmlFor={id}>
            <span className="sr-only">{label}</span>
            <SelectField
                id={id}
                value={value}
                onChange={(event) => onChange(event.target.value as WorkspaceItemSortOption)}
                className="h-11 rounded-md border fl-border-control-border fl-bg-surface px-3 text-sm fl-text-text"
            >
                {(['recent', 'title'] as WorkspaceItemSortOption[]).map((option) => (
                    <option key={option} value={option}>
                        {getWorkspaceItemSortLabel(option)}
                    </option>
                ))}
            </SelectField>
        </label>
    );
}
