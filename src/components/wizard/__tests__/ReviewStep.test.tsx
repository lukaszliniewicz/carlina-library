import { act, useState, type Dispatch, type SetStateAction } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';
import ReviewStep from '../ReviewStep';
import { SettingsProvider } from '../../../contexts/SettingsContext';
import type { FreeLibrarySettings } from '../../../types';

jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const initial = {
    title: 'Retained title',
    visibility: 'public',
    access_level: 'default',
    is_unlisted: false,
    post_to_activity: true,
    opaque: { keep: [0, false, null] },
};
type Draft = typeof initial;
let root: Root;
let host: HTMLDivElement;
let data: Draft;
let setData: Dispatch<SetStateAction<Draft>>;
let pending: SetStateAction<Draft>[];
let defer: boolean;
let forced: boolean;
let activityAvailable: boolean;
const hostSettings = (): FreeLibrarySettings =>
    ({
        rest_url: 'https://library.example.invalid/wp-json/free-library/v1/',
        rest_nonce: 'fixture-nonce',
        pdfjs_wasm_url: '/pdfjs/wasm/',
        is_logged_in: true,
        user_id: 1,
        access_visibility: 'public',
        library_page_url: 'https://library.example.invalid/library/',
        login_url: '/wp-login.php',
        gdrive_only_uploads: '',
        gdrive_enabled: false,
        youtube_enabled: false,
        video_stream_provider: 'original_file',
        video_archive_provider: 'local',
        features: { activity: activityAvailable },
    }) as FreeLibrarySettings;
function Fixture() {
    const [current, write] = useState(initial);
    data = current;
    setData = write;
    return (
        <SettingsProvider settings={hostSettings()}>
            <ReviewStep
                formData={current}
                setFormData={(update: SetStateAction<Draft>) => {
                    if (defer) pending.push(update);
                    else write(update);
                }}
                isForcedPrivate={forced}
            />
        </SettingsProvider>
    );
}
const render = () =>
    act(async () => {
        root.render(<Fixture />);
    });
const checkbox = (label: string, scope: ParentNode = host) => {
    const name = Array.from(scope.querySelectorAll('label')).find(
        (node) => node.getAttribute('aria-label') === label,
    );
    if (!name) throw new Error('Missing checkbox ' + label);
    return scope.querySelector<HTMLInputElement>(`[id="${name.htmlFor}"]`)!;
};
const click = (label: string) =>
    act(async () => {
        checkbox(label).click();
    });
const commit = () =>
    act(async () => {
        defer = false;
        for (const update of pending) setData(update);
        pending = [];
    });
beforeEach(() => {
    pending = [];
    defer = false;
    forced = false;
    activityAvailable = true;
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

it('offers the activity option only when the host can publish activity', async () => {
    activityAvailable = false;
    await render();
    expect(host.textContent).not.toContain('Publish to Activity Stream');
    activityAvailable = true;
    await render();
    expect(host.textContent).toContain('Publish to Activity Stream');
});
it('clears a stored activity marker when the host cannot publish activity', async () => {
    activityAvailable = false;
    await render();
    expect(data.post_to_activity).toBe(false);
});
it('composes private and unlisted edits before the parent commits and retains opaque data', async () => {
    await render();
    defer = true;
    await click('Private Item');
    await click('Unlisted Item');
    await commit();
    expect(data).toMatchObject({
        visibility: 'private',
        is_unlisted: true,
        post_to_activity: false,
        title: 'Retained title',
        opaque: { keep: [0, false, null] },
    });
});
it('an activity event cannot override current unlisted intent in queued updates', async () => {
    await render();
    await act(async () => setData((current) => ({ ...current, post_to_activity: false })));
    defer = true;
    await click('Unlisted Item');
    await click('Publish to Activity Stream');
    await commit();
    expect(data.is_unlisted).toBe(true);
    expect(data.post_to_activity).toBe(false);
    expect(checkbox('Publish to Activity Stream').disabled).toBe(true);
});
it('preserves the existing private activity preference while suppressing its control', async () => {
    await render();
    await click('Private Item');
    expect(data.post_to_activity).toBe(true);
    expect(checkbox('Publish to Activity Stream').disabled).toBe(true);
    expect(checkbox('Publish to Activity Stream').checked).toBe(false);
    await click('Private Item');
    expect(checkbox('Publish to Activity Stream').checked).toBe(true);
});
it('locked controls remain disabled and distinct instances have independent labels', async () => {
    forced = true;
    await act(async () =>
        root.render(
            <>
                <section data-one>
                    <Fixture />
                </section>
                <section data-two>
                    <SettingsProvider settings={hostSettings()}>
                        <ReviewStep formData={initial} setFormData={() => {}} />
                    </SettingsProvider>
                </section>
            </>,
        ),
    );
    const first = host.querySelector('[data-one]')!,
        second = host.querySelector('[data-two]')!;
    const control = checkbox('Private Item', first);
    expect(control.disabled).toBe(true);
    expect(control.id).not.toBe(checkbox('Private Item', second).id);
    await act(async () => control.click());
    expect(data.visibility).toBe('public');
});
