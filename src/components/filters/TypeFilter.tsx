import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import Icon from '../Icon';
import type { CatalogueTypeChoice } from '../../utils/catalogueMetadata';
import { typeLabel } from '../../utils/typeLabels';

interface TypeFilterProps {
    types: readonly CatalogueTypeChoice[];
    selectedSlug: string;
    onChange: (slug: string) => void;
}

const TypeFilter = ({ types, selectedSlug, onChange }: TypeFilterProps) => {
    const [expanded, setExpanded] = useState(false);
    const initialTypes = types.slice(0, 3);
    const selectedType = types.find((type) => type.slug === selectedSlug);
    const visibleTypes = expanded
        ? types
        : [
              ...initialTypes,
              ...(selectedType && !initialTypes.includes(selectedType) ? [selectedType] : []),
          ];
    const getIcon = (type: CatalogueTypeChoice) => {
        const configuredIcon = type.type_config?.icon;
        if (configuredIcon) return configuredIcon;
        const map: Record<string, string> = {
            book: 'book',
            article: 'media-text',
            periodical: 'excerpt-view',
            'periodical-issue': 'excerpt-view',
            video: 'video-alt3',
            audio: 'media-audio',
            podcast: 'format-audio',
            course: 'welcome-learn-more',
            'event-recording': 'tickets-alt',
            webinar: 'video-alt2',
            event: 'calendar-alt',
            session: 'video-alt2',
            lesson: 'welcome-learn-more',
            image: 'format-image',
            film: 'media-video',
            documentary: 'media-video',
            audiobook: 'media-audio',
            presentation: 'panel-top',
        };
        if (Object.prototype.hasOwnProperty.call(map, type.slug)) return map[type.slug];
        const mediaIcons: Record<string, string> = {
            video: 'media-video',
            audio: 'media-audio',
            image: 'format-image',
        };
        if (type.media_type && Object.prototype.hasOwnProperty.call(mediaIcons, type.media_type))
            return mediaIcons[type.media_type];
        if (type.logical_archetype === 'container') return 'collection';
        return type.media_type === 'document' ? 'media-text' : 'media-default';
    };

    return (
        <div>
            <div className="block text-xs font-bold fl-text-muted uppercase tracking-wide mb-3">
                {__('Resource Type', 'free-library')}
            </div>
            <div className="grid grid-cols-1 gap-1">
                {/* 'All' Option */}
                <button
                    type="button"
                    aria-pressed={selectedSlug === ''}
                    onClick={() => onChange('')}
                    className={`
                        min-w-0 flex items-center gap-3 p-2.5 rounded-lg border transition-all duration-200
                        ${
                            selectedSlug === ''
                                ? 'fl-control-selected fl-text-text'
                                : 'fl-bg-surface fl-border-border fl-text-muted hover:fl-border-control-border hover:fl-bg-sunken'
                        }
                    `}
                >
                    <Icon name="grid-view" className="shrink-0 text-xl" />
                    <span className="text-sm font-medium">{__('All', 'free-library')}</span>
                </button>

                {visibleTypes.map((type) => {
                    const isSelected = selectedSlug === type.slug;
                    return (
                        <button
                            key={type.slug}
                            type="button"
                            aria-pressed={isSelected}
                            onClick={() => onChange(isSelected ? '' : type.slug)}
                            className={`
                                min-w-0 flex items-center gap-3 p-2.5 rounded-lg border transition-all duration-200
                                ${
                                    isSelected
                                        ? 'fl-control-selected fl-text-text'
                                        : 'fl-bg-surface fl-border-border fl-text-muted hover:fl-border-control-border hover:fl-bg-sunken'
                                }
                            `}
                        >
                            <Icon name={getIcon(type)} className="shrink-0 text-xl opacity-80" />
                            <span className="min-w-0 text-sm font-medium text-start leading-snug break-words w-full">
                                {typeLabel(type)}
                            </span>
                        </button>
                    );
                })}
            </div>
            {types.length > 3 && (
                <button
                    type="button"
                    aria-expanded={expanded}
                    className="mt-3 rounded text-sm font-medium fl-text-link underline underline-offset-2 focus-visible:ring-2 focus-visible:fl-ring-focus"
                    onClick={() => setExpanded((current) => !current)}
                >
                    {expanded
                        ? __('Show fewer types', 'free-library')
                        : sprintf(
                              /* translators: %d: number of available resource types. */
                              _n(
                                  'Show all %d type',
                                  'Show all %d types',
                                  types.length,
                                  'free-library',
                              ),
                              types.length,
                          )}
                </button>
            )}
        </div>
    );
};

export default TypeFilter;
