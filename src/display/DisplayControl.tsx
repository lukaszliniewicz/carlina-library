import { useId } from 'react';
import { __ } from '@wordpress/i18n';
import { getDisplayStore } from './displayRuntime';
import { useLibraryDisplay } from './useLibraryDisplay';

export default function DisplayControl() {
    const state = useLibraryDisplay();
    const id = useId();
    return (
        <div className="fl-display-control">
            <label htmlFor={id}>
                <input
                    id={id}
                    type="checkbox"
                    checked={state.preference === 'eink'}
                    onChange={(event) =>
                        getDisplayStore().setPreference(event.target.checked ? 'eink' : 'standard')
                    }
                    aria-describedby={`${id}-help`}
                />
                <span>{__('E-ink mode', 'free-library')}</span>
            </label>
            <p id={`${id}-help`} className="iarf-appearance-status">
                {__('High contrast and fewer screen updates. Library only.', 'free-library')}
                {state.persistence !== 'available' && (
                    <span>
                        {__('For this visit only; preferences cannot be saved.', 'free-library')}
                    </span>
                )}
            </p>
        </div>
    );
}
