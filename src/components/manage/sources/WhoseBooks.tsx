/** Whose books a source holds: everybody's, or those of one person who keeps them private (ADR-0227). */
import { __, sprintf } from '@wordpress/i18n';
import { useSettings } from '../../../contexts/SettingsContext';
import SelectField from '../../ui/SelectField';
import type { Owner, Source } from './sourcesClient';

interface Choice {
    id: string;
    /** Account, zero for everybody's, null while somebody has yet to say. */
    value: number | null;
    owners: Owner[];
    disabled: boolean;
    onChange: (owner: number) => void;
}

function OwnerSelect({
    id,
    value,
    owners,
    disabled,
    onChange,
    name,
    help,
}: Choice & { name?: string; help?: string }) {
    return (
        <SelectField
            id={id}
            aria-label={name}
            aria-describedby={help}
            shellClassName="max-w-md"
            className="min-h-[44px]"
            value={value ?? ''}
            disabled={disabled}
            onChange={(event) => onChange(Number(event.target.value))}
        >
            {value === null && (
                <option value="" disabled>
                    {__('Choose…', 'free-library')}
                </option>
            )}
            <option value="0">{__("Everybody's", 'free-library')}</option>
            {owners.map((owner) => (
                <option key={owner.id} value={owner.id}>
                    {owner.name}
                </option>
            ))}
        </SelectField>
    );
}

/** What becomes of works from a source that belongs to somebody. */
export const becomesSentence = ({ id, name }: Owner, me: number): string =>
    id === me
        ? __('They become your private books, until you share them.', 'free-library')
        : sprintf(
              /* translators: %s: name of a person. */
              __(
                  'They become private books of %s. You find them in the catalogue only if they are shared with you.',
                  'free-library',
              ),
              name,
          );

/** The question in the forms that add a source. Without anybody to choose from, there is none. */
export function WhoseBooks(choice: Choice) {
    const { id, value, owners } = choice;
    const { user_id: me } = useSettings();
    if (!owners.length) return null;
    const chosen = owners.find((owner) => owner.id === value);
    return (
        <div className="mt-4">
            <label htmlFor={id} className="mb-1 block text-sm font-bold fl-text-text">
                {__('Whose books are these?', 'free-library')}
            </label>
            <OwnerSelect {...choice} help={`${id}-means`} />
            <p id={`${id}-means`} className="m-0 mt-1 text-sm fl-text-muted">
                {chosen
                    ? becomesSentence(chosen, me)
                    : __('They go into the catalogue that everybody shares.', 'free-library')}
            </p>
        </div>
    );
}

/** Works that came from a source have its owner, so that whose it is stays as it is from then on. */
const isSettled = ({ owner, proposals }: Source): boolean =>
    owner?.name !== '' && proposals.accepted + proposals.applied + proposals.withdrawing > 0;

/** Whose books a source holds, in its row, with the choice while there is one. */
export function OwnerOfSource({
    source,
    owners,
    working,
    onOwner,
}: {
    source: Source;
    owners: Owner[];
    working: boolean;
    /** Set for those who may add sources. */
    onOwner: ((source: Source, owner: number) => void) | undefined;
}) {
    const { owner } = source;
    const gone = owner?.name === '';
    const id = `fl-owner-${source.source_id}`;
    const said = gone
        ? __(
              'The account that these books belonged to is gone. Nothing is added until you say whose they are.',
              'free-library',
          )
        : owner
          ? sprintf(
                /* translators: %s: name of a person. */
                __('Private books of %s', 'free-library'),
                owner.name,
            )
          : '';
    if (!onOwner || !owners.length || isSettled(source))
        return said ? <p className="m-0 mt-1 text-sm break-words fl-text-text">{said}</p> : null;
    return (
        <div className="mt-4 text-sm">
            {gone && <p className="m-0 mb-2 max-w-2xl fl-text-text">{said}</p>}
            <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                <label htmlFor={id} className="fl-text-text">
                    {__('Whose books', 'free-library')}
                </label>
                <OwnerSelect
                    id={id}
                    name={sprintf(
                        /* translators: 1: an action such as Scan now, 2: name of the source. */
                        __('%1$s: %2$s', 'free-library'),
                        __('Whose books', 'free-library'),
                        source.label,
                    )}
                    value={gone ? null : (owner?.id ?? 0)}
                    owners={owners}
                    disabled={working}
                    onChange={(next) => onOwner(source, next)}
                />
            </div>
        </div>
    );
}
