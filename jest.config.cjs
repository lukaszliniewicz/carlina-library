module.exports = {
    preset: '@wordpress/jest-preset-default',
    testEnvironment: 'jsdom',
    setupFiles: ['<rootDir>/tests/jest-setup.cjs'],
    transform: {
        '\\.[jt]sx?$': [
            'babel-jest',
            { presets: [require.resolve('@wordpress/babel-preset-default')] },
        ],
    },
    testPathIgnorePatterns: ['/node_modules/', '<rootDir>/vendor/', '<rootDir>/.cache/'],
    modulePathIgnorePatterns: ['<rootDir>/.cache/'],
    reporters: process.env.GITHUB_ACTIONS === 'true' ? ['github-actions', 'summary'] : ['default'],
};
