// Scoped correctness checks for portable build tools; application rules stay separate.
export default [
    {
        languageOptions: { ecmaVersion: 2022, sourceType: 'module' },
        rules: {
            'no-unused-vars': 'error',
            'no-unreachable': 'error',
            'no-constant-condition': 'error',
        },
    },
];
