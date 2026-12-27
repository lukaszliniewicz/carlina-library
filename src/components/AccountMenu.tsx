import { useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
    CircleUserRound,
    LayoutDashboard,
    LogIn,
    LogOut,
    UserRound,
    UsersRound,
} from 'lucide-react';
import { useSettings } from '../contexts/SettingsContext';
import { useDismissibleDetails } from '../hooks/useDismissibleDetails';
import type { FreeLibraryAccountMenu } from '../types';
import { getLoginUrl } from '../utils/libraryAccess';
import Icon from './Icon';

/**
 * The person's own links, where the theme asks for them (`carlina-library-account-menu`).
 * On other sites the site's header offers these, so nothing is shown.
 */
export default function AccountMenu() {
    const { account_menu: menu, is_logged_in: isLoggedIn, login_url: loginUrl } = useSettings();
    if (!menu) return null;
    if (!isLoggedIn)
        return (
            <a href={getLoginUrl(loginUrl)} className="free-library-log-in">
                <Icon name={LogIn} className="h-4 w-4" />
                {__('Log in', 'free-library')}
            </a>
        );
    return <PersonalLinks menu={menu} />;
}

function PersonalLinks({ menu }: { menu: FreeLibraryAccountMenu }) {
    const detailsRef = useRef<HTMLDetailsElement>(null);
    useDismissibleDetails(detailsRef);
    const label = sprintf(
        /* translators: %s: the name of the person who is logged in. */
        __('Account: %s', 'free-library'),
        menu.name,
    );
    const links = [
        {
            href: menu.profile_url,
            icon: UserRound,
            label: __('Profile and password', 'free-library'),
        },
        { href: menu.people_url, icon: UsersRound, label: __('People', 'free-library') },
        {
            href: menu.wordpress_url,
            icon: LayoutDashboard,
            label: __('WordPress administration', 'free-library'),
        },
        { href: menu.logout_url, icon: LogOut, label: __('Log out', 'free-library') },
    ].filter(({ href }) => href);
    return (
        <details className="iarf-appearance-control free-library-account" ref={detailsRef}>
            <summary title={label} aria-label={label}>
                <Icon name={CircleUserRound} className="h-4 w-4" />
                <span className="free-library-account-name">{menu.name}</span>
            </summary>
            <div className="iarf-appearance-panel">
                <p>{menu.name}</p>
                <ul>
                    {links.map((link) => (
                        <li key={link.label}>
                            <a href={link.href}>
                                <Icon name={link.icon} className="h-4 w-4" />
                                {link.label}
                            </a>
                        </li>
                    ))}
                </ul>
            </div>
        </details>
    );
}
