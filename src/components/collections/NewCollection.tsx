/** A button that makes a collection, for the page that lists them. */
import { useCallback, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useNotifications } from '../../contexts/NotificationsContext';
import { useSettings } from '../../contexts/SettingsContext';
import { useCollectionCreation } from '../../hooks/useCollectionCreation';
import type { CollectionCreationInput } from '../../services/collectionCreation';
import Icon from '../Icon';
import CreateCollectionDialog from '../my-library/CreateCollectionDialog';
import { primaryButtonClass } from '../ui/buttonStyles';

/** `onCreated` reads the list again; it also runs when it is unclear whether the collection exists. */
export default function NewCollection({ onCreated }: { onCreated: () => void }) {
    const settings = useSettings();
    const { notify } = useNotifications();
    const mayPublish = settings.is_editor_or_admin === true;
    // Whoever may make one for everybody, on the page everybody sees, most likely means that.
    const [blank] = useState<CollectionCreationInput>(() => ({
        title: '',
        description: '',
        parent_id: 0,
        visibility: mayPublish ? 'public' : 'private',
        display_mode: 'items',
    }));
    const [open, setOpen] = useState(false);
    const [input, setInput] = useState(blank);
    const change = (part: Partial<CollectionCreationInput>) =>
        setInput((before) => ({ ...before, ...part }));
    const startAgain = useCallback(() => {
        setInput(blank);
        setOpen(false);
    }, [blank]);
    const creation = useCollectionCreation({
        contextKey: JSON.stringify([settings.user_id, settings.rest_nonce, settings.rest_url]),
        enabled: open,
        input,
        onContextChange: startAgain,
        onCreated: () => {
            notify(
                input.visibility === 'public'
                    ? __(
                          'The collection was created. Add works to it from their menu, or in My Library.',
                          'free-library',
                      )
                    : __(
                          'The collection was created. It is yours alone, and you find it in My Library.',
                          'free-library',
                      ),
                'success',
            );
            startAgain();
        },
        onRefused: () =>
            notify(
                __(
                    'The collection could not be created. Check the details and your permissions before trying again.',
                    'free-library',
                ),
                'error',
            ),
        onReviewRequired: () =>
            notify(
                __(
                    'Creation could not be confirmed. Review the collection list before starting another.',
                    'free-library',
                ),
                'error',
            ),
        onRefreshFailure: () => undefined,
        reload: async () => onCreated(),
    });
    const close = () => {
        // What has been sent cannot be called back; only the dialog goes.
        if (creation.isCreating) setOpen(false);
        else if (creation.reset()) startAgain();
    };
    return (
        <>
            <button type="button" onClick={() => setOpen(true)} className={primaryButtonClass}>
                <Icon name="plus-alt2" />
                {__('New collection', 'free-library')}
            </button>
            <CreateCollectionDialog
                isOpen={open}
                onClose={close}
                title={input.title}
                onTitleChange={(title) => change({ title })}
                description={input.description}
                onDescriptionChange={(description) => change({ description })}
                visibility={input.visibility}
                onVisibilityChange={(visibility) => change({ visibility })}
                displayMode={input.display_mode}
                onDisplayModeChange={(mode) => change({ display_mode: mode })}
                canPublish={mayPublish}
                seedBooks={[]}
                isCreating={creation.isCreating}
                needsReview={creation.needsReview}
                onCreate={() => void creation.create()}
            />
        </>
    );
}
