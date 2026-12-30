/** The question who sees it, in the form of a work: asked of a new one, answered and changed at once for one that is there. */
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import AudienceChoice from '../sharing/AudienceChoice';
import WhoSeesDialog from '../sharing/WhoSeesDialog';
import type { Audience, AudiencePerson } from '../sharing/audience';
import { secondaryButtonClass } from '../ui/buttonStyles';

interface OwnAudienceProps {
    /** The work that is edited, or null for a new one. */
    itemId: number | null;
    title: string;
    isPart: boolean;
    choices: readonly Audience[];
    audience: Audience;
    onAudience: (audience: Audience) => void;
    people: readonly AudiencePerson[];
    onPeople: (people: readonly AudiencePerson[]) => void;
    onRevision: (revision: number) => void;
}

const OwnAudience = ({
    itemId,
    title,
    isPart,
    choices,
    audience,
    onAudience,
    people,
    onPeople,
    onRevision,
}: OwnAudienceProps) => {
    const [asking, setAsking] = useState(false);
    if (isPart)
        return (
            <p className="m-0 fl-text-text">
                {__('This is a part. Whoever sees the whole sees it too.', 'free-library')}
            </p>
        );
    if (itemId === null)
        return (
            <AudienceChoice
                choices={choices}
                value={audience}
                onChange={onAudience}
                people={people}
                onPeople={onPeople}
            />
        );
    return (
        <>
            <p className="mb-3 mt-0 fl-text-text">
                {__(
                    'Saving this form leaves alone who sees the item. That is changed separately, and at once.',
                    'free-library',
                )}
            </p>
            <button type="button" className={secondaryButtonClass} onClick={() => setAsking(true)}>
                {__('Who sees it?', 'free-library')}
            </button>
            {asking && (
                <WhoSeesDialog
                    itemId={itemId}
                    title={title}
                    onClose={() => setAsking(false)}
                    onChanged={({ revision }) => onRevision(revision)}
                />
            )}
        </>
    );
};

export default OwnAudience;
