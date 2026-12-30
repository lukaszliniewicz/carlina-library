import { __, sprintf } from '@wordpress/i18n';
import { Link } from 'react-router-dom';
import { useSettings } from '../contexts/SettingsContext';
import { BioCreditLine, PhotoCreditLine } from './people-lookup/Credits';

/**
 * Whose work this library presents: photograph and the first lines of the biography, above the works.
 * The first paint draws the same (`free_library_render_first_paint_person`).
 */
export default function PresentedPerson() {
    const { presented_person: person } = useSettings();
    if (!person || (!person.photo && !person.lines)) return null;
    return (
        <section aria-labelledby="fl-presented-person" className="free-library-person">
            {person.photo && (
                <img
                    src={person.photo}
                    alt=""
                    width={112}
                    height={112}
                    decoding="async"
                    className="free-library-person__photo"
                />
            )}
            <div className="min-w-0">
                <h2 id="fl-presented-person" className="free-library-person__name fl-text-text">
                    {person.name}
                </h2>
                {person.lines && (
                    <p className="free-library-person__lines fl-text-text">{person.lines}</p>
                )}
                {person.page && (
                    <Link
                        to={`/author/${person.slug}`}
                        className="free-library-person__more fl-text-link"
                    >
                        {sprintf(
                            /* translators: %s: name of the person whose work the library presents. */
                            __('More about %s', 'free-library'),
                            person.name,
                        )}
                    </Link>
                )}
                {person.lines && person.bio_credit && <BioCreditLine credit={person.bio_credit} />}
                {person.photo && person.photo_credit && (
                    <PhotoCreditLine credit={person.photo_credit} />
                )}
            </div>
        </section>
    );
}
