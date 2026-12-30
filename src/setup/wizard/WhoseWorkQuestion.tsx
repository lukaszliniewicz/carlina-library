/** Asked once the setup is done, for somebody who publishes: whose work it is. */
import { useEffect, useId, useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import WhoseWork, { NOBODY, type Presented } from '../../components/manage/WhoseWork';
import { useSettings } from '../../contexts/SettingsContext';
import {
    createLibrarySettingsClient,
    librarySettingsErrorMessage,
} from '../../services/librarySettings';
import { validateManagementBootstrap } from '../../utils/managementSession';

export function WhoseWorkQuestion() {
    const id = useId();
    const { rest_url: restUrl, rest_nonce: restNonce } = useSettings();
    const client = useMemo(() => {
        const bootstrap = validateManagementBootstrap({ rest_url: restUrl, rest_nonce: restNonce });
        return bootstrap ? createLibrarySettingsClient(bootstrap) : null;
    }, [restUrl, restNonce]);
    const [person, setPerson] = useState<Presented>(NOBODY);
    const [busy, setBusy] = useState(true);
    const [said, setSaid] = useState('');
    const [error, setError] = useState('');
    // Whoever comes back from another step finds the person they have named already.
    useEffect(() => {
        if (!client) return undefined;
        const reading = new AbortController();
        const isGone = () => reading.signal.aborted;
        client
            .getSnapshot(reading.signal)
            .then(({ values }) => {
                if (!isGone()) setPerson(values.presented_person);
            })
            .catch((reason: unknown) => {
                if (!isGone()) setError(librarySettingsErrorMessage(reason));
            })
            .finally(() => {
                if (!isGone()) setBusy(false);
            });
        return () => reading.abort();
    }, [client]);
    if (!client) return null;
    const choose = async (next: Presented) => {
        setBusy(true);
        setSaid('');
        setError('');
        try {
            const { revision } = await client.getSnapshot();
            const saved = await client.save({
                expected_revision: revision,
                changes: { presented_person: next },
                clear_secrets: [],
            });
            const now = saved.values.presented_person;
            setPerson(now);
            setSaid(
                now.name
                    ? sprintf(
                          /* translators: %s: name of a person. */
                          __(
                              'The library presents the work of %s. Add a photograph and a biography on their page under Authors.',
                              'free-library',
                          ),
                          now.name,
                      )
                    : __('The library presents nobody in particular.', 'free-library'),
            );
        } catch (reason) {
            setError(librarySettingsErrorMessage(reason));
        } finally {
            setBusy(false);
        }
    };
    return (
        <div className="mt-10 border-t fl-border-border pt-6">
            <h3 className="m-0 mb-2 text-lg font-bold fl-text-text">
                {__('Whose work is it?', 'free-library')}
            </h3>
            <WhoseWork
                id={id}
                value={person}
                disabled={busy}
                onChange={(next) => void choose(next)}
            />
            <p role="status" className="m-0 mt-3 text-sm fl-text-text">
                {said}
            </p>
            {error && (
                <p role="alert" className="m-0 mt-3 text-sm fl-text-danger">
                    {error}
                </p>
            )}
        </div>
    );
}
