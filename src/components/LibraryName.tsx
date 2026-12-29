import { Link } from 'react-router-dom';
import { useSettings } from '../contexts/SettingsContext';
import { useLibraryPresentation } from '../hooks/useLibraryPresentation';

const shown = 'free-library-site-name fl-text-text hover:fl-text-link';

/**
 * The library's name, which leads to the catalogue, where the theme has no header (`name_in_bar`).
 * `catalogue` is its address where the application's own start is another page, as in a profile.
 */
const LibraryName = ({ catalogue }: { catalogue?: string | undefined }) => {
    const settings = useSettings();
    const { name, lang } = useLibraryPresentation();
    if (settings.name_in_bar !== true) return null;
    return catalogue ? (
        <a href={catalogue} lang={lang} className={shown}>
            {name}
        </a>
    ) : (
        <Link to="/" lang={lang} className={shown}>
            {name}
        </Link>
    );
};

export default LibraryName;
