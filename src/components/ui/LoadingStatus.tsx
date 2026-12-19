import Icon from '../Icon';

/** A small styled status line for administration screens, without skeletons. */
export const LoadingStatus = ({ label, className = '' }: { label: string; className?: string }) => (
    <p
        role="status"
        className={`flex items-center gap-2 py-6 text-sm font-medium fl-text-muted ${className}`.trim()}
    >
        <Icon name="update" className="animate-spin text-base" />
        {label}
    </p>
);
