/** Whether the browser runs on an Apple platform, where the command key is the modifier. */
export const isApplePlatform = (): boolean =>
    typeof navigator === 'undefined'
        ? false
        : /Mac|iPhone|iPad|iPod/.test(`${navigator.platform || ''} ${navigator.userAgent || ''}`);
