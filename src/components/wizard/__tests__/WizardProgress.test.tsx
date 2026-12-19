import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import WizardProgress from '../WizardProgress';

jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

const steps = ['Type', 'Details', 'Content', 'Classify', 'Review'];
let host: HTMLDivElement;
let root: Root;
beforeEach(() => {
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});
const render = async (props: {
    currentStep: number;
    canNavigate: boolean;
    lockedSteps?: readonly number[];
    onStepClick?: (index: number) => void;
}) =>
    act(async () => {
        root.render(
            <WizardProgress
                steps={steps}
                onStepClick={props.onStepClick ?? (() => undefined)}
                {...props}
            />,
        );
    });
const button = (label: string) => {
    const found = Array.from(host.querySelectorAll('button')).find(
        (candidate) => candidate.getAttribute('aria-label') === label,
    );
    if (!found) throw new Error(`Missing wizard step ${label}`);
    return found;
};

test('completed steps stay clickable unless explicitly locked', async () => {
    const navigate = jest.fn();
    await render({ currentStep: 2, canNavigate: true, onStepClick: navigate });
    expect(button('Type').disabled).toBe(false);
    await act(async () => button('Type').click());
    expect(navigate).toHaveBeenCalledWith(0);

    await render({
        currentStep: 2,
        canNavigate: true,
        lockedSteps: [0],
        onStepClick: navigate,
    });
    expect(button('Type').disabled).toBe(true);
    expect(button('Details').disabled).toBe(false);
    navigate.mockClear();
    await act(async () => button('Type').click());
    expect(navigate).not.toHaveBeenCalled();
});

test('a locked step stays disabled when navigation is off for later steps', async () => {
    await render({ currentStep: 1, canNavigate: false, lockedSteps: [0] });
    expect(button('Type').disabled).toBe(true);
    expect(button('Details').disabled).toBe(true);
});
