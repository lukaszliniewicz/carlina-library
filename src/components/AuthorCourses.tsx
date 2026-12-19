import { __ } from '@wordpress/i18n';
import Icon from './Icon';
import type { AuthorCourse } from '../utils/authorCourses';

const courseTypeLabel = (type: string): string => {
    switch (type) {
        case 'series':
            return __('Discussion series', 'free-library');
        case 'webinar':
            return __('Webinar', 'free-library');
        case 'event':
            return __('Event', 'free-library');
        case 'self-paced':
            return __('Self-paced course', 'free-library');
        default:
            return __('Course', 'free-library');
    }
};

export default function AuthorCourses({ courses }: { courses: AuthorCourse[] }) {
    if (!courses.length) return null;
    return (
        <section aria-label={__('Courses and events', 'free-library')}>
            <div className="mb-4 flex items-center">
                <h2 className="text-xl font-bold fl-text-text">
                    {__('Courses and events', 'free-library')}
                </h2>
                <div className="ml-4 h-px flex-grow fl-bg-sunken" />
            </div>
            <ul className="m-0 flex list-none flex-col gap-3 p-0">
                {courses.map((course) => (
                    <li key={course.course_id} data-lms-course-id={course.course_id}>
                        <a
                            href={course.url}
                            className="flex items-start gap-4 rounded-xl border fl-border-border fl-bg-surface p-4 no-underline transition-shadow hover:shadow-md focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2"
                        >
                            <span
                                className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg fl-bg-info-surface fl-text-info"
                                aria-hidden="true"
                            >
                                <Icon name="welcome-learn-more" />
                            </span>
                            <div className="min-w-0 flex-1">
                                <p className="m-0 text-xs font-medium fl-text-muted">
                                    {courseTypeLabel(course.type)}
                                </p>
                                <h3 className="mb-0 mt-1 break-words text-base font-bold fl-text-text">
                                    {course.title}
                                </h3>
                                {course.description && (
                                    <p className="mb-0 mt-2 line-clamp-2 break-words text-sm fl-text-muted">
                                        {course.description}
                                    </p>
                                )}
                                <span className="mt-2 inline-flex items-center gap-1 text-sm font-semibold fl-text-link">
                                    {__('View in LMS', 'free-library')}
                                    <Icon name="external" aria-hidden="true" />
                                </span>
                            </div>
                        </a>
                    </li>
                ))}
            </ul>
        </section>
    );
}
