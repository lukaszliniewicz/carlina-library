/** The columns of a list of books, each with what it holds. Those of no use are folded away. */
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import SelectField from '../../ui/SelectField';
import { IMPORT_FIELDS, type ImportField, type Reading } from './sourcesClient';
import { fieldLabel } from './importWords';
import { count } from './sourceWords';

export const fieldClass =
    'min-h-[44px] rounded-md border px-3 py-2 text-sm fl-border-control-border fl-bg-surface fl-text-text';

type Column = NonNullable<Reading['layout']>['columns'][number];

const isUnused = ({ field }: Column) => field === 'nothing' || field === 'personal';

interface Props {
    columns: Column[];
    disabled: boolean;
    onChange: (index: number, field: ImportField) => void;
}

export function ImportColumns({ columns, disabled, onChange }: Props) {
    // Decided once for a file, so that no column moves while somebody corrects it.
    const [folded] = useState(() => {
        const unused = columns.flatMap((column, index) => (isUnused(column) ? [index] : []));
        return unused.length > 3 && columns.some(({ field }) => field === 'title') ? unused : [];
    });

    const row = (column: Column, index: number) => {
        const id = `fl-import-column-${index}`;
        return (
            <li key={id} className="flex flex-wrap items-center gap-x-4 gap-y-2 py-3">
                <div className="min-w-0 flex-1 basis-40 text-sm">
                    <label
                        htmlFor={id}
                        className={`block break-words ${isUnused(column) ? 'fl-text-muted' : 'font-bold fl-text-text'}`}
                    >
                        {column.heading ||
                            sprintf(
                                /* translators: %s: number of a column. */
                                __('Column %s', 'free-library'),
                                count(index + 1),
                            )}
                    </label>
                    <p className="m-0 mt-0.5 truncate fl-text-muted" dir="auto">
                        {column.samples.join(' · ')}
                    </p>
                </div>
                <SelectField
                    id={id}
                    shellClassName="max-w-56"
                    className={fieldClass}
                    value={column.field}
                    disabled={disabled}
                    onChange={(event) => onChange(index, event.target.value as ImportField)}
                >
                    {IMPORT_FIELDS.filter(
                        (field) => field !== 'personal' || column.field === 'personal',
                    ).map((field) => (
                        <option key={field} value={field}>
                            {fieldLabel(field)}
                        </option>
                    ))}
                </SelectField>
            </li>
        );
    };
    const list = (inFold: boolean) => (
        <ul className="m-0 mt-3 list-none divide-y divide-fl-border-border border-y p-0 fl-border-border">
            {columns.map((column, index) =>
                folded.includes(index) === inFold ? row(column, index) : null,
            )}
        </ul>
    );

    return (
        <>
            {list(false)}
            {folded.length > 0 && (
                <details className="mt-4 text-sm">
                    <summary className="cursor-pointer font-bold fl-text-link">
                        {sprintf(
                            /* translators: %s: number of columns. */
                            _n(
                                '%s more column that is not used',
                                '%s more columns that are not used',
                                folded.length,
                                'free-library',
                            ),
                            count(folded.length),
                        )}
                    </summary>
                    {list(true)}
                </details>
            )}
        </>
    );
}
