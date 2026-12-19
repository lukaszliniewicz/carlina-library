import Icon from '../Icon';

interface WizardProgressProps {
    steps: string[];
    currentStep: number;
    onStepClick: (stepIndex: number) => void;
    canNavigate: boolean;
    lockedSteps?: readonly number[];
}

const WizardProgress = ({
    steps,
    currentStep,
    onStepClick,
    canNavigate,
    lockedSteps = [],
}: WizardProgressProps) => {
    return (
        <div className="mb-8">
            <div
                className="relative isolate grid"
                style={{ gridTemplateColumns: `repeat(${steps.length}, minmax(0, 1fr))` }}
            >
                <div
                    aria-hidden="true"
                    className="absolute top-4 h-0.5 fl-bg-sunken"
                    style={{ left: `${50 / steps.length}%`, right: `${50 / steps.length}%` }}
                >
                    <div
                        className="h-full fl-bg-action"
                        style={{
                            width: `${steps.length > 1 ? (currentStep / (steps.length - 1)) * 100 : 0}%`,
                        }}
                    />
                </div>
                {steps.map((step, index) => {
                    const isCompleted = index < currentStep;
                    const isActive = index === currentStep;
                    const isClickable =
                        !lockedSteps.includes(index) && (canNavigate || isCompleted);

                    return (
                        <button
                            key={index}
                            type="button"
                            disabled={!isClickable}
                            aria-current={isActive ? 'step' : undefined}
                            aria-label={step}
                            className="relative flex min-w-0 flex-col items-center gap-1 px-1 disabled:cursor-default"
                            onClick={() => onStepClick(index)}
                        >
                            <div
                                className={`w-8 h-8 rounded-full flex items-center justify-center text-sm font-bold border-2 transition-colors
                                    ${isActive ? 'fl-border-action fl-bg-action fl-text-on-action' : ''}
                                    ${isCompleted ? 'fl-border-action fl-bg-action fl-text-on-action' : ''}
                                    ${!isActive && !isCompleted ? 'fl-border-control-border fl-bg-surface fl-text-muted' : ''}
                                `}
                            >
                                {isCompleted ? <Icon name="yes" /> : index + 1}
                            </div>
                            <span
                                className={`max-w-full text-[0.65rem] sm:text-xs leading-tight break-words font-medium ${isActive ? 'fl-text-link' : 'fl-text-muted'}`}
                            >
                                {step}
                            </span>
                        </button>
                    );
                })}
            </div>
        </div>
    );
};

export default WizardProgress;
