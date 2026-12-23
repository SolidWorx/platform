// Shared ESLint flat config: `export { default } from './vendor/solidworx/platform/src/Tools/config/eslint.js';`
// The application installs eslint, @eslint/js and globals itself.
import js from '@eslint/js';
import globals from 'globals';

const languageOptions = (environment) => ({
    ecmaVersion: 2022,
    sourceType: 'module',
    globals: environment,
});

export default [
    {
        ignores: ['node_modules/**', 'public/**', 'var/**', 'vendor/**'],
    },
    {
        // Browser code: Stimulus controllers and entry points.
        files: ['assets/**/*.js'],
        ...js.configs.recommended,
        languageOptions: languageOptions(globals.browser),
    },
    {
        // Build configuration runs under Node.
        files: ['*.config.js'],
        ...js.configs.recommended,
        languageOptions: languageOptions(globals.node),
    },
];
