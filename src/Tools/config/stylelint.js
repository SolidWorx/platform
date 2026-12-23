// Shared Stylelint config: `export { default } from './vendor/solidworx/platform/src/Tools/config/stylelint.js';`
// The application installs stylelint and stylelint-config-standard-scss itself.
export default {
    extends: 'stylelint-config-standard-scss',
    rules: {
        'no-descending-specificity': null,
        // BEM or kebab-case.
        'selector-class-pattern':
            '^[a-z][a-z0-9]*(-[a-z0-9]+)*(__[a-z0-9]+(-[a-z0-9]+)*)?(--[a-z0-9]+(-[a-z0-9]+)*)?$',
    },
};
