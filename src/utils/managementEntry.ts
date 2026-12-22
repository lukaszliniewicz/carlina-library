/**
 * Library Management under its own address, `/?free_library_manage=1`, which works before the site has a catalogue page.
 * What the address asks for besides that is the screen, such as `tab` and `section`; without it the settings open.
 */
export function managementEntry(search: string): string {
    const params = new URLSearchParams(search);
    params.delete('free_library_manage');
    if (!params.get('tab')) params.set('tab', 'settings');
    return `/manage?${params.toString()}`;
}
