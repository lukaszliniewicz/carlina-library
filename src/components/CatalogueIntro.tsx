import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useSettings } from '../contexts/SettingsContext';
import { useNotifications } from '../contexts/NotificationsContext';
import { useLibraryPresentation } from '../hooks/useLibraryPresentation';
import CataloguePresentation from './manage/CataloguePresentation';
import Modal from './Modal';
import Icon from './Icon';

/**
 * The library's name and description above the catalogue. Where the bar above
 * carries the name (`name_in_bar`), only the description is left to show here.
 */
export default function CatalogueIntro() {
    const settings = useSettings();
    const { confirm } = useNotifications();
    const { name, summary, lang } = useLibraryPresentation();
    const [editing, setEditing] = useState(false);
    const [dirty, setDirty] = useState(false);
    const close = async () => {
        if (
            dirty &&
            !(await confirm({
                title: __('Discard changes?', 'free-library'),
                message: __('Your catalogue introduction has unsaved changes.', 'free-library'),
                confirmLabel: __('Discard', 'free-library'),
                cancelLabel: __('Keep editing', 'free-library'),
            }))
        )
            return;
        setEditing(false);
        setDirty(false);
    };
    const named = settings.name_in_bar === true;
    // The page keeps its heading for screen readers wherever the name stands.
    const hiddenHeading = (
        <h1 lang={lang} className="sr-only">
            {name}
        </h1>
    );
    if (settings.hide_catalogue_intro) return hiddenHeading;
    const edit = settings.can_manage_settings && (
        <button
            type="button"
            className="shrink-0 rounded p-2 fl-text-muted hover:fl-text-text hover:fl-bg-sunken"
            aria-label={__('Edit catalogue introduction', 'free-library')}
            onClick={() => setEditing(true)}
        >
            <Icon name="edit" />
        </button>
    );
    return (
        <header className="max-w-3xl">
            {named ? (
                <>
                    {hiddenHeading}
                    <div className="flex items-start gap-3">
                        <p
                            lang={lang}
                            className="my-1 text-base leading-relaxed sm:text-lg fl-text-muted"
                        >
                            {summary}
                        </p>
                        {edit}
                    </div>
                </>
            ) : (
                <>
                    <div className="flex items-start gap-3">
                        <h1
                            lang={lang}
                            className="text-3xl sm:text-4xl font-bold tracking-tight fl-text-text mb-2"
                        >
                            {name}
                        </h1>
                        {edit}
                    </div>
                    <p lang={lang} className="text-base sm:text-lg leading-relaxed fl-text-muted">
                        {summary}
                    </p>
                </>
            )}
            {editing && (
                <Modal
                    isOpen
                    title={__('Edit catalogue introduction', 'free-library')}
                    onClose={close}
                    trapFocus
                >
                    <CataloguePresentation
                        onDirtyChange={setDirty}
                        onSaved={() => {
                            setDirty(false);
                            setEditing(false);
                        }}
                    />
                </Modal>
            )}
        </header>
    );
}
