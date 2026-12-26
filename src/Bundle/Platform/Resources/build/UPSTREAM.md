# Upstream sources

`build-static.sh` and `craft.yml` are **verbatim copies** from
[dunglas/frankenphp](https://github.com/dunglas/frankenphp). Never edit them: any change we need goes
into `xcaddy` (which impersonates xcaddy during the build), `macos-bin/` (tool wrappers put first on
`PATH` on macOS) or `StaticBuilder`, which also fills in the staged copy of `craft.yml`.

- Synced from: `dunglas/frankenphp` `v1.14.3`
- Synced on: 2026-12-26

The script uses static-php-cli **v3** (`spc craft`), which it downloads as a nightly binary.

## Re-syncing

Use a release tag, and move the Go modules to the same version in the same commit:

```bash
cd src/Bundle/Platform/Resources/build
VERSION=v1.14.3
for file in build-static.sh craft.yml; do
  curl -fsSL "https://raw.githubusercontent.com/dunglas/frankenphp/${VERSION}/${file}" -o "${file}"
done
go get "github.com/dunglas/frankenphp@${VERSION}" "github.com/dunglas/frankenphp/caddy@${VERSION}"
go mod tidy
git diff .
```

Read the diff before committing. What affects us:

- `craft.yml`: the `extensions:` line (parsed by `StaticBuilder` for the default
  extension set), `/etc/frankenphp` and `download-options:` (both rewritten when staging).
- `build-static.sh`: the name of the binary it leaves in `dist/`, and the layout of `dist/` itself
  (`pkgroot/`, `buildroot/`, `source/`).
- `app.go`: `frankenphp.ExecuteScriptCLI()` has changed how it reads its arguments before.

Then run a real `platform:build`; the test suite only runs stand-in scripts.

## Workarounds to drop when upstream fixes them

- `macos-bin/ar` and `macos-bin/xargs`: static-php-cli's ngtcp2 build with Xcode 27's `ar` and GNU xargs.
- `-framework Kerberos` in `StaticBuilder`: until static-php-cli ships
  [#1241](https://github.com/crazywhalecc/static-php-cli/pull/1241).
- `-fno-lto` in `StaticBuilder`: until static-php-cli builds ICU without LTO on macOS.

`app.go`, `xcaddy` and these workarounds started in SolidInvoice's `frankenphp/` directory, so look
there too when a build breaks after a sync.
