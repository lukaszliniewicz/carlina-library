import { __ } from '@wordpress/i18n';

/** Resource type rows carry the stored seeded English name plus its slug. */
export interface TypeLabelSource {
    readonly slug?: string | undefined;
    readonly name?: string | undefined;
}

/**
 * Reader-facing names for the seeded resource types.
 *
 * Each seeded name is stored English, so the reader maps its sanitize_title()
 * slug to a translated literal. Any other slug keeps the stored name, which an
 * editor chose and may already be in the site's own language.
 */
export function typeLabel(type: TypeLabelSource): string {
    switch (type.slug) {
        case 'book':
            return __('Book', 'free-library');
        case 'article':
            return __('Article', 'free-library');
        case 'video':
            return __('Video', 'free-library');
        case 'event-recording':
            return __('Event recording', 'free-library');
        case 'webinar':
            return __('Webinar', 'free-library');
        case 'interview':
            return __('Interview', 'free-library');
        case 'documentary':
            return __('Documentary', 'free-library');
        case 'film':
            return __('Film', 'free-library');
        case 'podcast':
            return __('Podcast', 'free-library');
        case 'audiobook':
            return __('Audiobook', 'free-library');
        case 'periodical':
            return __('Periodical', 'free-library');
        case 'periodical-issue':
            return __('Periodical Issue', 'free-library');
        case 'other':
            return __('Other', 'free-library');
        case 'transcript':
            return __('Transcript', 'free-library');
        case 'presentation-slides':
            return __('Presentation Slides', 'free-library');
        case 'course':
            return __('Course', 'free-library');
        case 'handout':
            return __('Handout', 'free-library');
        case 'related-reading':
            return __('Related Reading', 'free-library');
        case 'reader':
            return __('Reader', 'free-library');
        case 'session':
            return __('Session', 'free-library');
        case 'sub-session':
            return __('Sub-session', 'free-library');
        case 'lesson':
            return __('Lesson', 'free-library');
        case 'occurrence':
            return __('Occurrence', 'free-library');
        default:
            return type.name ?? '';
    }
}

/** Plural form used for reader group headings; unknown slugs keep the stored name. */
export function typePluralLabel(type: TypeLabelSource): string {
    switch (type.slug) {
        case 'book':
            return __('Books', 'free-library');
        case 'article':
            return __('Articles', 'free-library');
        case 'video':
            return __('Videos', 'free-library');
        case 'event-recording':
            return __('Event recordings', 'free-library');
        case 'webinar':
            return __('Webinars', 'free-library');
        case 'interview':
            return __('Interviews', 'free-library');
        case 'documentary':
            return __('Documentaries', 'free-library');
        case 'film':
            return __('Films', 'free-library');
        case 'podcast':
            return __('Podcasts', 'free-library');
        case 'audiobook':
            return __('Audiobooks', 'free-library');
        case 'periodical':
            return __('Periodicals', 'free-library');
        case 'periodical-issue':
            return __('Periodical Issues', 'free-library');
        case 'other':
            return __('Others', 'free-library');
        case 'transcript':
            return __('Transcripts', 'free-library');
        case 'presentation-slides':
            return __('Presentation Slides', 'free-library');
        case 'course':
            return __('Courses', 'free-library');
        case 'handout':
            return __('Handouts', 'free-library');
        case 'related-reading':
            return __('Related Reading', 'free-library');
        case 'reader':
            return __('Readers', 'free-library');
        case 'session':
            return __('Sessions', 'free-library');
        case 'sub-session':
            return __('Sub-sessions', 'free-library');
        case 'lesson':
            return __('Lessons', 'free-library');
        case 'occurrence':
            return __('Occurrences', 'free-library');
        default:
            return type.name ?? '';
    }
}
