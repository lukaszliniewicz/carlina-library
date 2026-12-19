import { Link } from 'react-router-dom';
import Icon from '../Icon';

interface PartLink {
    id: string | number;
    title: string;
    detail?: string;
    to?: string | undefined;
    action: string;
}

/** Published order is supplied by the catalogue or the reviewed TOC. */
const PartsList = ({ parts }: { parts: readonly PartLink[] }) => (
    // eslint-disable-next-line jsx-a11y/no-redundant-roles -- Preserve list semantics in Safari when CSS hides markers.
    <ol
        role="list"
        className="fl-toc-list m-0 list-none divide-y divide-fl-border-border overflow-hidden rounded-lg border fl-border-border fl-bg-surface p-0"
    >
        {parts.map((part) => {
            const content = (
                <>
                    <Icon name="book" className="mt-0.5 shrink-0 fl-text-muted" />
                    <span className="min-w-0 flex-1">
                        <span className="block break-words font-semibold leading-snug fl-text-text">
                            {part.title}
                        </span>
                        {part.detail && (
                            <span className="mt-1 block break-words text-sm fl-text-muted">
                                {part.detail}
                            </span>
                        )}
                        <span
                            className={`mt-2 flex items-center gap-1 text-sm ${
                                part.to ? 'fl-text-link' : 'fl-text-muted'
                            }`}
                        >
                            {part.action}
                            {part.to && <Icon name="arrow-right-alt2" />}
                        </span>
                    </span>
                </>
            );
            const className = 'flex items-start gap-3 px-4 py-4 sm:px-5';
            return (
                <li key={part.id}>
                    {part.to ? (
                        <Link
                            to={part.to}
                            className={`${className} transition-colors hover:fl-bg-selection focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-blue-500`}
                        >
                            {content}
                        </Link>
                    ) : (
                        <div className={className}>{content}</div>
                    )}
                </li>
            );
        })}
    </ol>
);

export default PartsList;
