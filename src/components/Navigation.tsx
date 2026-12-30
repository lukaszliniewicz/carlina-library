import AccountMenu from './AccountMenu';
import LibraryName from './LibraryName';
import AppearanceControl from './appearance/AppearanceControl';
import AppearanceSurface from './appearance/AppearanceSurface';
import { catalogueReturnPath } from '../utils/catalogueNavigation';
import { Link, useLocation } from 'react-router-dom';
import { __ } from '@wordpress/i18n';
import { useSettings } from '../contexts/SettingsContext';
import { recommendationsAreUsed } from '../utils/recommendationsUse';
import Icon from './Icon';
import { useCarouselDrag } from '../hooks/useCarouselDrag';
import { useOverflowEdges } from '../hooks/useOverflowEdges';

/**
 * The menu of the Library. Where the theme has no header of its own
 * (`name_in_bar`), it is the header: the library's name, the menu, the account.
 */
const Navigation = () => {
    const settings = useSettings();
    const named = settings.name_in_bar === true;
    const person = settings.presented_person;
    const drag = useCarouselDrag<HTMLElement>();
    const location = useLocation();
    const pathname = location.pathname.replace(/\/+$/, '') || '/';
    // On a phone the row is wider than the screen: fade the clipped side and
    // keep the current tab in view.
    useOverflowEdges(drag.ref, '[aria-current="page"]', pathname);
    const links = [
        {
            to: catalogueReturnPath(location.state?.catalogueReturn),
            label: __('Catalogue', 'free-library'),
            icon: 'book-alt',
            active: pathname === '/' || pathname.startsWith('/item/'),
        },
        ...(settings.is_logged_in
            ? [
                  {
                      to: '/my-library',
                      label: __('My Library', 'free-library'),
                      icon: 'book-alt',
                      active: pathname === '/my-library',
                  },
              ]
            : []),
        ...(recommendationsAreUsed(settings)
            ? [
                  {
                      to: '/recommendations',
                      label: __('Recommendations', 'free-library'),
                      icon: 'star-empty',
                      active: pathname === '/recommendations',
                  },
              ]
            : []),
        {
            to: '/collections',
            label: __('Collections', 'free-library'),
            icon: 'portfolio',
            active: pathname === '/collections' || pathname.startsWith('/collection/'),
        },
        ...(settings.source_folders
            ? [
                  {
                      to: '/folders',
                      label: __('Folders', 'free-library'),
                      icon: 'folder',
                      active: pathname === '/folders',
                  },
              ]
            : []),
        {
            // Where nobody else is in the catalogue, a list of authors would have one line.
            ...(person?.alone && person.page
                ? {
                      to: `/author/${person.slug}`,
                      /* translators: Menu entry in a library with the work of one person: leads to the page about them. */
                      label: __('About', 'free-library'),
                  }
                : { to: '/authors', label: __('Authors', 'free-library') }),
            icon: 'admin-users',
            active: pathname === '/authors' || pathname.startsWith('/author/'),
        },
        ...(settings.is_editor_or_admin ||
        settings.can_manage_settings ||
        settings.own_work_choices?.length
            ? [
                  {
                      to: '/add-item',
                      label: __('Add Item', 'free-library'),
                      icon: 'plus-alt2',
                      active: pathname === '/add-item',
                  },
              ]
            : []),
        ...(settings.is_editor_or_admin || settings.can_manage_settings
            ? [
                  {
                      to: '/manage',
                      label: __('Manage', 'free-library'),
                      icon: 'admin-generic',
                      active: pathname === '/manage',
                  },
              ]
            : settings.translation_review?.access || settings.can_manage_sources
              ? [
                    {
                        to: '/manage',
                        label: __('Manage', 'free-library'),
                        icon: 'admin-generic',
                        active: pathname === '/manage',
                    },
                ]
              : []),
    ];

    return (
        <AppearanceSurface
            className={`free-library-navigation border-b fl-border-border ${named ? 'free-library-site-bar' : ''}`}
        >
            <div className="free-library-navigation-row min-w-0 flex items-center gap-2">
                <LibraryName />
                <nav
                    ref={drag.ref}
                    {...drag.events}
                    className="free-library-navigation-track is-draggable scrollbar-hide -mb-px flex flex-1 min-w-0 max-w-full touch-auto gap-1 overflow-x-auto overscroll-x-contain sm:gap-3"
                    aria-label={__('Main navigation', 'free-library')}
                    style={{ WebkitOverflowScrolling: 'touch' }}
                >
                    {links.map((link) => (
                        <Link
                            key={link.label}
                            to={link.to}
                            aria-current={link.active ? 'page' : undefined}
                            className={`inline-flex flex-shrink-0 items-center gap-2 border-b-2 px-3 py-3 text-sm font-semibold transition-colors sm:py-4 ${link.active ? 'fl-border-action fl-text-link' : 'border-transparent fl-text-muted hover:fl-text-text'}`}
                        >
                            <Icon name={link.icon} className="text-base opacity-70" />
                            {link.label}
                        </Link>
                    ))}
                </nav>
                <div className="free-library-navigation-tools flex flex-none items-center gap-2">
                    <AppearanceControl />
                    <AccountMenu />
                </div>
            </div>
        </AppearanceSurface>
    );
};

export default Navigation;
