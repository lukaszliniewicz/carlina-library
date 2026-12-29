import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import Icon from '../Icon';
import type { EditorResourceType } from '../form/editorTypeRegistry';

interface TypeAppearance {
    icon: string;
    group: string;
    desc: string;
}

const genericAppearance = (): TypeAppearance => ({
    icon: 'media-default',
    group: __('Other', 'free-library'),
    desc: __('General resource.', 'free-library'),
});

/** Fallback presentation for a type whose stored configuration names no group or description. */
const defaultAppearance = (slug: string): TypeAppearance => {
    const appearances: Record<string, TypeAppearance> = {
        book: {
            icon: 'book',
            group: __('Written Works', 'free-library'),
            desc: __('Single volume books or ebooks.', 'free-library'),
        },
        article: {
            icon: 'media-text',
            group: __('Written Works', 'free-library'),
            desc: __('Journal articles, essays, or papers.', 'free-library'),
        },
        periodical: {
            icon: 'excerpt-view',
            group: __('Written Works', 'free-library'),
            desc: __('Magazines, journals, or newsletters.', 'free-library'),
        },
        'periodical-issue': {
            icon: 'media-document',
            group: __('Written Works', 'free-library'),
            desc: __('A specific issue of a periodical.', 'free-library'),
        },
        video: {
            icon: 'video-alt3',
            group: __('Media', 'free-library'),
            desc: __('Standalone video files or streams.', 'free-library'),
        },
        audio: {
            icon: 'microphone',
            group: __('Media', 'free-library'),
            desc: __('Audio recordings, music, or speech.', 'free-library'),
        },
        podcast: {
            icon: 'format-audio',
            group: __('Media', 'free-library'),
            desc: __('Podcast episodes.', 'free-library'),
        },
        course: {
            icon: 'welcome-learn-more',
            group: __('Education', 'free-library'),
            desc: __('Multi-part courses with sessions.', 'free-library'),
        },
        'event-recording': {
            icon: 'tickets-alt',
            group: __('Events', 'free-library'),
            desc: __('Recordings of past events or webinars.', 'free-library'),
        },
        webinar: {
            icon: 'video-alt2',
            group: __('Events', 'free-library'),
            desc: __('Online seminars.', 'free-library'),
        },
        documentary: {
            icon: 'media-video',
            group: __('Media', 'free-library'),
            desc: __('Documentary films and factual video.', 'free-library'),
        },
        film: {
            icon: 'media-video',
            group: __('Media', 'free-library'),
            desc: __('Films and motion pictures.', 'free-library'),
        },
        interview: {
            icon: 'format-chat',
            group: __('Media', 'free-library'),
            desc: __('Recorded conversations and interviews.', 'free-library'),
        },
        'presentation-slides': {
            icon: 'panel-top',
            group: __('Education', 'free-library'),
            desc: __('Slides and presentation materials.', 'free-library'),
        },
    };
    const stored = Object.hasOwn(appearances, slug) ? appearances[slug] : undefined;
    return stored ?? genericAppearance();
};

interface TypeStepProps {
    types: readonly EditorResourceType[];
    selectedTypeId: string | number;
    onSelect: (id: number) => void;
    isRecommendation: boolean;
    /** Missing where the library has no recommendations. */
    setIsRecommendation?: ((val: boolean) => void) | undefined;
}

const TypeStep = ({
    types,
    selectedTypeId,
    onSelect,
    isRecommendation,
    setIsRecommendation,
}: TypeStepProps) => {
    const [hoveredType, setHoveredType] = useState<number | null>(null);

    // Filter and Group
    const mainTypes = types.filter((t) => {
        if (String(t.is_subsidiary) === '1') return false;
        if (isRecommendation) {
            const structuralTypes = [
                'periodical',
                'periodical-issue',
                'course',
                'session',
                'lesson',
                'occurrence',
                'sub-session',
            ];
            if (structuralTypes.includes(t.slug)) return false;
        }
        return true;
    });

    const groupedTypes = mainTypes.reduce(
        (acc, t) => {
            const termConfig = t.type_config;
            const defaults = defaultAppearance(t.slug);

            const mergedConfig = {
                icon: termConfig.icon || defaults.icon,
                group: termConfig.group || defaults.group,
                desc: termConfig.desc || defaults.desc,
            };

            const group = acc[mergedConfig.group] || [];
            group.push({ ...t, ...mergedConfig });
            acc[mergedConfig.group] = group;
            return acc;
        },
        Object.create(null) as Record<string, Array<EditorResourceType & TypeAppearance>>,
    );

    return (
        <div className="animate-fade-in">
            <h3 className="text-2xl font-bold mb-2 fl-text-text">
                {__('What are you adding?', 'free-library')}
            </h3>
            <p className="fl-text-muted mb-8">
                {__(
                    'Choose the format that best describes your resource to unlock specific metadata fields.',
                    'free-library',
                )}
            </p>

            {/* Recommendation Toggle - Styled as a callout */}
            {setIsRecommendation && (
                <button
                    type="button"
                    aria-pressed={isRecommendation}
                    className={`mb-8 p-4 border rounded-lg transition-colors duration-200 cursor-pointer flex items-start gap-4 w-full text-left ${isRecommendation ? 'fl-bg-warning-surface fl-border-border shadow-sm' : 'fl-bg-sunken fl-border-border hover:fl-bg-sunken'}`}
                    onClick={() => setIsRecommendation(!isRecommendation)}
                >
                    <div
                        className={`mt-1 w-5 h-5 rounded border flex items-center justify-center ${isRecommendation ? 'bg-amber-500 border-amber-500 text-white' : 'fl-bg-surface fl-border-control-border'}`}
                    >
                        {isRecommendation && <Icon name="yes" className="text-sm" />}
                    </div>
                    <div>
                        <span
                            className={`block font-bold ${isRecommendation ? 'fl-text-warning' : 'fl-text-text'}`}
                        >
                            {__('This is a Recommendation', 'free-library')}
                        </span>
                        <span className="text-sm fl-text-muted">
                            {__(
                                'Select this if you are linking to an external resource (e.g. Amazon, JSTOR, YouTube) rather than uploading a file directly.',
                                'free-library',
                            )}
                        </span>
                    </div>
                </button>
            )}

            <div className="space-y-8">
                {Object.entries(groupedTypes).map(([group, groupTypes]) => (
                    <div key={group}>
                        <h4 className="text-sm uppercase tracking-wider fl-text-muted font-bold mb-3 border-b fl-border-border pb-1">
                            {group}
                        </h4>
                        <div className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                            {groupTypes.map((t) => {
                                const typeId = t.id;
                                const isSelected = String(selectedTypeId) === String(typeId);

                                return (
                                    <button
                                        key={typeId}
                                        type="button"
                                        onClick={() => onSelect(typeId)}
                                        onMouseEnter={() => setHoveredType(typeId)}
                                        onMouseLeave={() => setHoveredType(null)}
                                        className={`
                                            relative flex flex-col items-center p-4 rounded-xl border-2 text-center transition-all duration-200 h-full
                                            ${
                                                isSelected
                                                    ? 'fl-border-action fl-bg-selection fl-text-link shadow-md transform scale-[1.02]'
                                                    : 'fl-border-border fl-bg-surface hover:fl-border-control-border hover:shadow-sm fl-text-muted'
                                            }
                                        `}
                                    >
                                        <div
                                            className={`w-12 h-12 rounded-full flex items-center justify-center mb-3 text-2xl transition-colors ${isSelected ? 'fl-bg-info-surface fl-text-info' : 'fl-bg-sunken fl-text-muted'}`}
                                        >
                                            <Icon name={t.icon} />
                                        </div>
                                        <div className="font-bold text-base leading-tight mb-1">
                                            {t.name}
                                        </div>

                                        {/* Hover Tooltip/Description */}
                                        <div
                                            className={`text-xs fl-text-muted mt-1 transition-opacity duration-200 ${isSelected || hoveredType === typeId ? 'opacity-100' : 'opacity-70'}`}
                                        >
                                            {t.desc}
                                        </div>

                                        {isSelected && (
                                            <div className="absolute top-3 right-3 fl-text-link">
                                                <Icon name="yes-alt" />
                                            </div>
                                        )}
                                    </button>
                                );
                            })}
                        </div>
                    </div>
                ))}
            </div>
        </div>
    );
};

export default TypeStep;
