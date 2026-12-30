/** Shows who sees a work that is there, and changes it in one step. */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import Modal from '../Modal';
import { LoadingStatus } from '../ui/LoadingStatus';
import { primaryButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import { useSettings } from '../../contexts/SettingsContext';
import { useNotifications } from '../../contexts/NotificationsContext';
import AudienceChoice from './AudienceChoice';
import {
    audienceFailure,
    changeWorkAudience,
    fetchWorkAudience,
    type Audience,
    type AudiencePerson,
    type AudienceShelf,
    type WorkAudience,
} from './audience';

const shelfLine = ({ title, people, link }: AudienceShelf): string => {
    if (people < 1)
        /* translators: %s: name of a collection. */
        return sprintf(__('“%s”, for whoever has the link', 'free-library'), title);
    const line = sprintf(
        /* translators: 1: name of a collection. 2: number of people. */
        _n(
            '“%1$s”, shared with %2$d person',
            '“%1$s”, shared with %2$d people',
            people,
            'free-library',
        ),
        title,
        people,
    );
    return link
        ? /* translators: %s: a collection and how many people it is shared with. */
          sprintf(__('%s and whoever has the link', 'free-library'), line)
        : line;
};

interface WhoSeesDialogProps {
    itemId: number;
    title: string;
    onClose: () => void;
    /** Called once something was changed. */
    onChanged?: (now: WorkAudience) => void;
    /** Opens the links for people without an account; left out where there are none. */
    onLinks?: () => void;
    returnFocus?: React.RefObject<HTMLElement | null>;
}

const WhoSeesDialog = ({
    itemId,
    title,
    onClose,
    onChanged,
    onLinks,
    returnFocus,
}: WhoSeesDialogProps) => {
    const { rest_nonce: nonce = '' } = useSettings();
    const { notify } = useNotifications();
    const [now, setNow] = useState<WorkAudience | null>(null);
    const [audience, setAudience] = useState<Audience>('me');
    const [people, setPeople] = useState<readonly AudiencePerson[]>([]);
    const [failure, setFailure] = useState('');
    const [saving, setSaving] = useState(false);
    const open = useRef(true);
    const take = (found: WorkAudience) => {
        setNow(found);
        setAudience(found.audience);
        setPeople(found.people);
    };

    useEffect(() => {
        const reading = new AbortController();
        open.current = true;
        fetchWorkAudience(itemId, nonce, reading.signal).then(
            (found) => {
                if (!reading.signal.aborted) take(found);
            },
            (error: unknown) => {
                if (!reading.signal.aborted) setFailure(audienceFailure(error));
            },
        );
        return () => {
            open.current = false;
            reading.abort();
        };
    }, [itemId, nonce]);

    const same =
        now !== null &&
        audience === now.audience &&
        (audience !== 'people' ||
            (people.length === now.people.length &&
                people.every(({ id }) => now.people.some((person) => person.id === id))));
    const save = async () => {
        setSaving(true);
        setFailure('');
        try {
            const found = await changeWorkAudience(itemId, audience, people, nonce);
            onChanged?.(found);
            if (!open.current) return;
            // On a shelf that others can open it is not only for the people chosen. That is said before the dialog goes.
            if (found.shelves.length > 0) take(found);
            else {
                notify(__('Saved.', 'free-library'), 'success');
                onClose();
            }
        } catch (error) {
            if (open.current) setFailure(audienceFailure(error));
        } finally {
            if (open.current) setSaving(false);
        }
    };
    const stays = now !== null && same && (audience === 'me' || audience === 'people');

    return (
        <Modal
            isOpen
            /* translators: %s: title of a work. */
            title={sprintf(__('Who sees “%s”?', 'free-library'), title)}
            onClose={onClose}
            {...(returnFocus ? { returnFocus } : {})}
        >
            {now === null && !failure && <LoadingStatus label={__('Loading…', 'free-library')} />}
            {now !== null && (
                <>
                    <AudienceChoice
                        choices={now.choices}
                        value={audience}
                        onChange={setAudience}
                        people={people}
                        onPeople={setPeople}
                        disabled={saving}
                        showQuestion={false}
                    />
                    {now.parts > 0 && (
                        <p className="mb-0 mt-3 text-sm fl-text-muted">
                            {sprintf(
                                /* translators: %d: number of parts of a work. */
                                _n(
                                    'Its %d part goes along.',
                                    'Its %d parts go along.',
                                    now.parts,
                                    'free-library',
                                ),
                                now.parts,
                            )}
                        </p>
                    )}
                    <div role="status">
                        {stays && now.shelves.length > 0 && (
                            <div className="mt-3 rounded border p-3 text-sm fl-border-border fl-bg-sunken fl-text-text">
                                <p className="m-0">
                                    {__(
                                        'It stands on collections of yours that others can open, so they find it there:',
                                        'free-library',
                                    )}
                                </p>
                                <ul className="mb-0 mt-1 list-disc ps-5">
                                    {now.shelves.map((shelf) => (
                                        <li key={shelf.id}>{shelfLine(shelf)}</li>
                                    ))}
                                </ul>
                            </div>
                        )}
                    </div>
                    {stays && onLinks && (
                        <button
                            type="button"
                            className="mt-3 border-0 bg-transparent p-0 text-sm underline fl-text-link"
                            onClick={onLinks}
                        >
                            {__('Links for people without an account', 'free-library')}
                        </button>
                    )}
                </>
            )}
            {failure && (
                <p role="alert" className="mb-0 mt-3 text-sm fl-text-danger">
                    {failure}
                </p>
            )}
            <div className="mt-6 flex flex-wrap justify-end gap-3">
                <button type="button" className={secondaryButtonClass} onClick={onClose}>
                    {same ? __('Close', 'free-library') : __('Cancel', 'free-library')}
                </button>
                {now !== null && (
                    <button
                        type="button"
                        className={primaryButtonClass}
                        disabled={saving || same || (audience === 'people' && people.length === 0)}
                        onClick={() => void save()}
                    >
                        {saving ? __('Saving…', 'free-library') : __('Save', 'free-library')}
                    </button>
                )}
            </div>
        </Modal>
    );
};

export default WhoSeesDialog;
