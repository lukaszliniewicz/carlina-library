import Icon from '../Icon';

interface SectionHeadingProps {
    title: string;
    icon: string;
    badge?: string | number;
}

const SectionHeading = ({ title, icon, badge }: SectionHeadingProps) => {
    return (
        <h3 className="text-xl font-semibold fl-text-text border-b fl-border-border pb-3 mb-6 flex items-center">
            <span className="flex items-center justify-center w-8 h-8 rounded-full fl-bg-selection fl-text-link mr-3">
                <Icon name={icon} className="text-lg" />
            </span>
            {title}
            {badge !== undefined && (
                <span className="ml-2 text-sm font-normal fl-text-muted fl-bg-sunken px-2 py-0.5 rounded-full">
                    {badge}
                </span>
            )}
        </h3>
    );
};

export default SectionHeading;
