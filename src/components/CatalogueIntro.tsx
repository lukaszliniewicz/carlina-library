import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useSettings } from '../contexts/SettingsContext';
import { useNotifications } from '../contexts/NotificationsContext';
import CataloguePresentation from './manage/CataloguePresentation';
import Modal from './Modal';
import Icon from './Icon';
import { productName } from '../utils/productName';

/** The primary subtag used to compare the page language with the served copy. */
const primaryLanguage = (language: string) => language.trim().toLowerCase().split(/[-_]/)[0] ?? '';

export default function CatalogueIntro() {
    const settings = useSettings();
    const { confirm } = useNotifications();
    const [presentation, setPresentation] = useState(
        window.freeLibrarySettings?.presentation ?? settings.presentation,
    );
    const [editing, setEditing] = useState(false);
    const [dirty, setDirty] = useState(false);
    const displayLanguage = presentation?.display_language ?? '';
    const pageLanguage = primaryLanguage(document.documentElement.lang || '');
    // The heading and summary are site text that may be served in another
    // language than the interface; mark them only when both are known and differ.
    const textLang =
        displayLanguage && pageLanguage && primaryLanguage(displayLanguage) !== pageLanguage
            ? displayLanguage
            : undefined;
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
    if (settings.hide_catalogue_intro)
        return (
            <h1 lang={textLang} className="sr-only">
                {presentation?.catalogue_name ?? productName()}
            </h1>
        );
    return (
        <header className="max-w-3xl">
            <div className="flex items-start gap-3">
                <h1
                    lang={textLang}
                    className="text-3xl sm:text-4xl font-bold tracking-tight fl-text-text mb-2"
                >
                    {presentation?.catalogue_name ?? productName()}
                </h1>
                {settings.can_manage_settings && (
                    <button
                        type="button"
                        className="shrink-0 rounded p-2 fl-text-muted hover:fl-text-text hover:fl-bg-sunken"
                        aria-label={__('Edit catalogue introduction', 'free-library')}
                        onClick={() => setEditing(true)}
                    >
                        <Icon name="edit" />
                    </button>
                )}
            </div>
            <p lang={textLang} className="text-base sm:text-lg leading-relaxed fl-text-muted">
                {presentation?.catalogue_summary ??
                    __(
                        'Explore books, articles, recordings, and other resources in the library.',
                        'free-library',
                    )}
            </p>
            {editing && (
                <Modal
                    isOpen
                    title={__('Edit catalogue introduction', 'free-library')}
                    onClose={close}
                    trapFocus
                >
                    <CataloguePresentation
                        onDirtyChange={setDirty}
                        onSaved={(value) => {
                            // The save returns the stored source copy, which is
                            // the English fallback until it is retranslated.
                            const saved = value ? { ...value, display_language: 'en' } : value;
                            // Readers of the bootstrap (this header on a later
                            // mount, the document title) keep the saved copy.
                            if (window.freeLibrarySettings)
                                window.freeLibrarySettings.presentation = saved ?? null;
                            setPresentation(saved);
                            setDirty(false);
                            setEditing(false);
                        }}
                    />
                </Modal>
            )}
        </header>
    );
}
