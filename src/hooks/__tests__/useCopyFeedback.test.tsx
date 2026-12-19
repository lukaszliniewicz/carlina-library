import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { act, StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { useCopyFeedback } from '../useCopyFeedback';
type CopyOwner = { isCurrent: () => boolean };

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const mounted: Array<() => void> = [];
const originalClipboard = Object.getOwnPropertyDescriptor(navigator, 'clipboard');
const write = jest.fn<(text: string) => Promise<void>>();
const deferred = () => {
    let resolve!: () => void;
    let reject!: (error: unknown) => void;
    const promise = new Promise<void>((yes, no) => {
        resolve = yes;
        reject = no;
    });
    return { promise, resolve, reject };
};
const mount = (
    owner: CopyOwner | null,
    scope: unknown = {},
    strict = false,
    observer?: (copied: boolean) => void,
) => {
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    let view!: ReturnType<typeof useCopyFeedback>;
    const View = (props: { owner: CopyOwner | null; scope: unknown }) => {
        view = useCopyFeedback(props.owner, props.scope, observer);
        return null;
    };
    const render = (nextOwner: CopyOwner | null, nextScope: unknown) => {
        act(() => {
            const content = <View owner={nextOwner} scope={nextScope} />;
            root.render(strict ? <StrictMode>{content}</StrictMode> : content);
        });
    };
    render(owner, scope);
    const unmount = () => {
        act(() => root.unmount());
        host.remove();
        mounted.splice(mounted.indexOf(unmount), 1);
    };
    mounted.push(unmount);
    return {
        get view() {
            return view;
        },
        render,
        unmount,
    };
};
beforeEach(() => {
    jest.useFakeTimers();
    write.mockReset().mockResolvedValue();
    Object.defineProperty(navigator, 'clipboard', {
        configurable: true,
        value: { writeText: write },
    });
});
afterEach(() => {
    for (const unmount of [...mounted]) unmount();
    jest.useRealTimers();
    if (originalClipboard) Object.defineProperty(navigator, 'clipboard', originalClipboard);
    else Reflect.deleteProperty(navigator, 'clipboard');
});

test.each([false, true])(
    'current copy reports success after completion (StrictMode:%s)',
    async (strict) => {
        const task = deferred();
        write.mockReturnValueOnce(task.promise);
        const app = mount({ isCurrent: () => true }, {}, strict);
        let request!: Promise<boolean>;
        act(() => {
            request = app.view.copy('Exact selected text', 'selection');
        });
        expect(write).toHaveBeenCalledWith('Exact selected text');
        expect(app.view.copiedKey).toBeNull();
        expect(app.view.pending).toBe(true);
        await act(async () => {
            task.resolve();
            expect(await request).toBe(true);
        });
        expect(app.view.copiedKey).toBe('selection');
        expect(app.view.pending).toBe(false);
        act(() => jest.advanceTimersByTime(1999));
        expect(app.view.copiedKey).toBe('selection');
        act(() => jest.advanceTimersByTime(1));
        expect(app.view.copiedKey).toBeNull();
    },
);

test.each(['scope', 'scope ABA', 'owner', 'principal/nonce drift', 'unmount'])(
    'a pending copy cannot report into a replacement lifetime: %s',
    async (change) => {
        const task = deferred();
        write.mockReturnValueOnce(task.promise);
        let current = true;
        const owner = { isCurrent: () => current };
        const scope = { text: 'same text' };
        const app = mount(owner, scope);
        let request!: Promise<boolean>;
        act(() => {
            request = app.view.copy('same text', 'saved');
        });
        if (change.startsWith('scope')) {
            app.render(owner, {});
            if (change === 'scope ABA') app.render(owner, scope);
        } else if (change === 'owner') app.render({ isCurrent: () => true }, scope);
        else if (change === 'principal/nonce drift') current = false;
        else app.unmount();
        await act(async () => {
            task.resolve();
            expect(await request).toBe(false);
        });
        expect(app.view.copiedKey).toBeNull();
        expect(jest.getTimerCount()).toBe(0);
    },
);

test('an older completion cannot mark its key after a newer copy', async () => {
    const old = deferred();
    write.mockReturnValueOnce(old.promise);
    const app = mount({ isCurrent: () => true });
    let request!: Promise<boolean>;
    act(() => {
        request = app.view.copy('old', 'old');
    });
    await act(async () => {
        expect(await app.view.copy('new', 'new')).toBe(true);
    });
    await act(async () => {
        old.resolve();
        expect(await request).toBe(false);
    });
    expect(app.view.copiedKey).toBe('new');
});

test('same-key replacement is a new operation and owns its full feedback interval', async () => {
    const app = mount({ isCurrent: () => true });
    await act(async () => {
        await app.view.copy('first', 'same');
    });
    act(() => jest.advanceTimersByTime(1000));
    await act(async () => {
        await app.view.copy('second', 'same');
    });
    act(() => jest.advanceTimersByTime(1000));
    expect(app.view.copiedKey).toBe('same');
    act(() => jest.advanceTimersByTime(1000));
    expect(app.view.copiedKey).toBeNull();
});

test('feedback expires after credentials change without another reader render', async () => {
    let current = true;
    const app = mount({ isCurrent: () => current });
    await act(async () => {
        await app.view.copy('text', 'saved');
    });
    expect(app.view.copiedKey).toBe('saved');
    current = false;
    act(() => jest.advanceTimersByTime(2000));
    expect(app.view.copiedKey).toBeNull();
    expect(jest.getTimerCount()).toBe(0);
});

test.each(['missing', 'reject', 'throw', 'getter'])(
    'clipboard failure is finite without success: %s',
    async (failure) => {
        if (failure === 'getter')
            Object.defineProperty(navigator, 'clipboard', {
                configurable: true,
                get() {
                    throw new Error('Blocked');
                },
            });
        else if (failure === 'missing') Reflect.deleteProperty(navigator, 'clipboard');
        else if (failure === 'reject') write.mockRejectedValueOnce(new Error('Denied'));
        else
            write.mockImplementationOnce(() => {
                throw new Error('Unavailable');
            });
        const observer = jest.fn<(copied: boolean) => void>();
        const app = mount({ isCurrent: () => true }, {}, false, observer);
        await act(async () => {
            expect(await app.view.copy('text', 'copy')).toBe(false);
        });
        expect(app.view.copiedKey).toBeNull();
        expect(app.view.pending).toBe(false);
        expect(observer).toHaveBeenCalledWith(false);
        expect(observer).toHaveBeenCalledTimes(1);
        expect(jest.getTimerCount()).toBe(0);
    },
);

test('missing ownership, stale ownership and empty text do not reach the clipboard', async () => {
    const app = mount(null);
    await act(async () => {
        expect(await app.view.copy('text', 'copy')).toBe(false);
    });
    app.render({ isCurrent: () => false }, {});
    await act(async () => {
        expect(await app.view.copy('text', 'copy')).toBe(false);
    });
    app.render({ isCurrent: () => true }, {});
    await act(async () => {
        expect(await app.view.copy('', 'copy')).toBe(false);
    });
    expect(write).not.toHaveBeenCalled();
});

test('copying does not require an authenticated writing session', async () => {
    const app = mount({ isCurrent: () => true });
    await act(async () => {
        expect(await app.view.copy('Public citation', 'citation')).toBe(true);
    });
    expect(app.view.copiedKey).toBe('citation');
    app.unmount();
    expect(jest.getTimerCount()).toBe(0);
});

test.each(['resolve', 'reject'])(
    'an obsolete %s cannot notify into the current lifetime',
    async (outcome) => {
        const task = deferred();
        write.mockReturnValueOnce(task.promise);
        const observer = jest.fn<(copied: boolean) => void>();
        const owner = { isCurrent: () => true };
        const app = mount(owner, 'old', false, observer);
        let request!: Promise<boolean>;
        act(() => {
            request = app.view.copy('Private previous value', 'copy');
        });
        app.render(owner, 'replacement');
        await act(async () => {
            if (outcome === 'resolve') task.resolve();
            else task.reject(new Error('Obsolete rejection'));
            expect(await request).toBe(false);
        });
        expect(observer).not.toHaveBeenCalled();
        expect(app.view.pending).toBe(false);
        expect(app.view.copiedKey).toBeNull();
    },
);

test('observer failure cannot change a successful native copy or leave an unowned timer', async () => {
    const app = mount({ isCurrent: () => true }, {}, false, () => {
        throw new Error('Observer unavailable');
    });
    await act(async () => {
        expect(await app.view.copy('Confirmed', 'copy')).toBe(true);
    });
    expect(app.view.copiedKey).toBe('copy');
    expect(jest.getTimerCount()).toBe(1);
    app.unmount();
    expect(jest.getTimerCount()).toBe(0);
});

test('an observer can retire its caller without scheduling a timer after cleanup', async () => {
    let retire = () => {};
    const app = mount({ isCurrent: () => true }, {}, false, () => retire());
    retire = app.unmount;
    await act(async () => {
        expect(await app.view.copy('Confirmed', 'copy')).toBe(true);
    });
    expect(jest.getTimerCount()).toBe(0);
});
