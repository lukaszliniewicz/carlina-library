import { Link } from 'react-router-dom';
import { useSettings } from '../contexts/SettingsContext';
import { useLibraryPresentation } from '../hooks/useLibraryPresentation';

/** The library's name, which leads to the catalogue, where the theme has no header (`name_in_bar`). */
const LibraryName = () => {
    const settings = useSettings();
    const { name, lang } = useLibraryPresentation();
    return settings.name_in_bar === true ? (
        <Link to="/" lang={lang} className="free-library-site-name fl-text-text hover:fl-text-link">
            {name}
        </Link>
    ) : null;
};

export default LibraryName;
