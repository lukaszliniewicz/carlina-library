import { Link } from 'react-router-dom';
import { useSettings } from '../contexts/SettingsContext';
import { useLibraryPresentation } from '../hooks/useLibraryPresentation';
import { photoCreditWords } from './people-lookup/Credits';

const look = 'free-library-site-name fl-text-text hover:fl-text-link';

/**
 * The library's name, which leads to the catalogue, where the theme has no header (`name_in_bar`), with the
 * photograph of the person whose work it presents.
 * `catalogue` is its address where the application's own start is another page, as in a profile.
 */
const LibraryName = ({ catalogue }: { catalogue?: string | undefined }) => {
    const settings = useSettings();
    const { name, lang } = useLibraryPresentation();
    if (settings.name_in_bar !== true) return null;
    const photo = settings.presented_person?.photo;
    const credit = settings.presented_person?.photo_credit;
    const shown = (
        <>
            {photo && (
                <img
                    src={photo}
                    alt=""
                    {...(credit && { title: photoCreditWords(credit) })}
                    width={32}
                    height={32}
                    className="free-library-site-photo"
                />
            )}
            <span lang={lang} className="free-library-site-name__text">
                {name}
            </span>
        </>
    );
    return catalogue ? (
        <a href={catalogue} className={look}>
            {shown}
        </a>
    ) : (
        <Link to="/" className={look}>
            {shown}
        </Link>
    );
};

export default LibraryName;
