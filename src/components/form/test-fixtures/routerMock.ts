/**
 * The react-router-dom surface an ItemForm test needs. The editor mounts the
 * leave guard as well, which reads the current location and the app basename,
 * so a mock listing only some hooks fails at render with "useLocation is not
 * a function". Override only what a test cares about.
 */
export const routerMock = (overrides: Record<string, unknown> = {}) => ({
    useParams: () => ({}),
    useNavigate: () => () => undefined,
    useSearchParams: () => [new URLSearchParams()],
    useLocation: () => ({
        key: 'item-form-test',
        pathname: '/',
        search: '',
        hash: '',
        state: null,
    }),
    useHref: (to: unknown) => (typeof to === 'string' ? to : '/'),
    ...overrides,
});
