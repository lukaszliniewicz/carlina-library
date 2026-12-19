import { __ } from '@wordpress/i18n';
import { Link } from 'react-router-dom';
import type { RelatedEdition } from '../../translation/relatedEditions';

const directionLabel = (relation: RelatedEdition['relation']): string | null => {
    switch (relation) {
        case 'translation_of':
            return __('Translation of', 'free-library');
        case 'edition_of':
            return __('Edition of', 'free-library');
        case 'revision_of':
            return __('Revision of', 'free-library');
        case 'excerpt_of':
            return __('Excerpt of', 'free-library');
        case 'adaptation_of':
            return __('Adaptation of', 'free-library');
        default:
            return null;
    }
};

/** A passive view of the current policy-filtered descriptor, never joined to sibling aliases. */
const EditionRecordList = ({
    records,
    current,
    onNavigate,
}: {
    records: readonly RelatedEdition[];
    current: () => boolean;
    onNavigate?: () => void;
}) => (
    <ul className="fl-edition-list">
        {records.map((record) => {
            const direction = directionLabel(record.relation);
            const details = [
                record.edition ? `${__('Edition:', 'free-library')} ${record.edition}` : '',
                record.translators.length
                    ? `${__('Translators:', 'free-library')} ${record.translators.join(', ')}`
                    : '',
            ].filter(Boolean);
            const content = (
                <>
                    {direction && <span className="fl-edition-relation">{direction}</span>}
                    <span className="fl-edition-title">{record.title}</span>
                    {details.length > 0 && (
                        <span className="fl-edition-details">{details.join(' · ')}</span>
                    )}
                    {record.path && (
                        <span className="fl-edition-action">
                            {__('View edition', 'free-library')} <span aria-hidden="true">→</span>
                        </span>
                    )}
                </>
            );
            return (
                <li key={record.itemId}>
                    {record.path ? (
                        <Link
                            to={record.path}
                            className="fl-edition-card"
                            onClick={(event) => {
                                if (!current()) event.preventDefault();
                                else onNavigate?.();
                            }}
                        >
                            {content}
                        </Link>
                    ) : (
                        <div className="fl-edition-card">{content}</div>
                    )}
                </li>
            );
        })}
    </ul>
);

export default EditionRecordList;
