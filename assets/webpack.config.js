import Encore from '@symfony/webpack-encore';
import ESLintPlugin from 'eslint-webpack-plugin';
import prefixCustomProperties from 'postcss-prefix-custom-properties';
import rtlcss from 'postcss-rtlcss';

// Manually configure the runtime environment if not already configured yet by the "encore" command.
// It's useful when you use tools that rely on webpack.config.js file.
if (!Encore.isRuntimeEnvironmentConfigured()) {
    Encore.configureRuntimeEnvironment(process.env.NODE_ENV || 'dev');
}

import fs from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';

//we need to change up how __dirname is used for ES6 purposes
const __dirname = path.dirname(fileURLToPath(import.meta.url));

// ESLint fails the build when it has files to lint but no config, so lint only when the
// application has one. ESLint looks for its flat config from the working directory upwards.
const hasEslintConfig = (() => {
    const names = ['js', 'mjs', 'cjs', 'ts', 'mts', 'cts'].map((ext) => `eslint.config.${ext}`);

    for (let dir = process.cwd(); ; dir = path.dirname(dir)) {
        if (names.some((name) => fs.existsSync(path.join(dir, name)))) {
            return true;
        }

        if (path.dirname(dir) === dir) {
            return false;
        }
    }
})();

Encore
    // directory where compiled assets will be stored
    .setOutputPath('public/static/')
    // public path used by the web server to access the output path
    .setPublicPath('/static')

    .addEntry('_platform_ui', __dirname + '/core.ts')

    .enableSingleRuntimeChunk()
    .splitEntryChunks()
    .cleanupOutputBeforeBuild()
    .enableSourceMaps(!Encore.isProduction())
    .enableVersioning(Encore.isProduction())

    .enableSassLoader()

    // Tabler's Sass sources write custom properties unprefixed (`--card-bg`); the public
    // `--tblr-` prefix is added here, at build time, because Tabler 1.5 removed the
    // `$prefix` Sass variable. Without this step nothing resolves `--tblr-*`.
    .enablePostCssLoader((options) => {
        // `config: false` stops postcss-loader searching for a postcss.config.js in the
        // consuming application, which would otherwise silently replace this plugin list.
        options.postcssOptions = {
            config: false,
            plugins: [
                prefixCustomProperties({
                    prefix: 'tblr-',
                    // Vendor stylesheets read their own variable names — never prefix these.
                    ignore: [
                        // Tabler's public names. There is no separate platform namespace: 1.5
                        // dropped `$prefix`, so an application that wants to change a token
                        // writes Tabler's own name and overwrites it.
                        /^--tblr-/,
                        /^--bs-/,
                        // DataTables and ux-datatables, whose scripts read and set them too.
                        /^--dt-/,
                        /^--dtkt-/,
                        /^--fc-/,
                        /^--gl-/,
                        /^--litepicker-/,
                        /^--plyr-/,
                        /^--ts-/,
                        '--section-bg',
                    ],
                }),
                // Adds `[dir="rtl"]` rules for right-to-left languages after each rule that names
                // a side. `override` leaves the original rules, and their specificity, as they are.
                rtlcss({ mode: 'override' }),
            ],
        };
    })
    .autoProvidejQuery()

    //.enableStimulusBridge(process.cwd() + '/assets/controllers.json')
    .enableTypeScriptLoader()

    // This package ships TypeScript sources, and package managers install it under
    // node_modules (a `file:` dependency is copied there), which Encore's TypeScript
    // rule excludes by default. Without this the sources are handed to webpack's JS
    // parser, which fails on any type annotation, as a module that throws at runtime
    // instead of a build error. Compile this package's own sources.
    .configureLoaderRule('typescript', (rule) => {
        rule.exclude = /node_modules[\\/](?!@solidworx[\\/]platform[\\/])/;
    })

    .enableIntegrityHashes(Encore.isProduction())
;

if (hasEslintConfig) {
    Encore.addPlugin(new ESLintPlugin());
}

export default Encore
