/** @type {import('dependency-cruiser').IConfiguration} */
module.exports = {
    forbidden: [
        {
            name: 'display-core-independent',
            severity: 'error',
            comment: 'Display state and platform adapters cannot depend on application UI.',
            from: {
                path: '^src/display/(?:bootstrap|displayStore|displayEnvironment|displayRuntime|displayPolicy)\\.ts$',
            },
            to: {
                pathNot:
                    '^src/display/(?:displayStore|displayEnvironment|displayRuntime|displayPolicy)\\.ts$',
            },
        },
        {
            name: 'no-circular',
            severity: 'error',
            comment: 'Frontend modules must form an acyclic dependency graph.',
            from: {
                path: '^src/',
            },
            to: {
                path: '^src/',
                circular: true,
            },
        },
    ],
    options: {
        doNotFollow: {
            path: 'node_modules',
        },
        moduleSystems: ['es6', 'cjs'],
        tsConfig: {
            fileName: 'tsconfig.json',
        },
        enhancedResolveOptions: {
            extensions: ['.js', '.jsx', '.ts', '.tsx', '.json'],
        },
    },
};
