# Changelog

All notable changes to this package are documented here.

## 1.2.0

### Added

- **`translations:push` reports what is new.** After a push the command lists the keys that did
  not exist in Translation Manager before (up to 50, then a count of the rest) and prints a link
  to the **Import History** page for that push.
- **All locales of one run are sent as a single push.** The command sends one `batch` id with
  every locale, so Translation Manager shows the run as one entry instead of one per locale.

Both need a Translation Manager that supports import history; older servers ignore the extra
field and the command prints the same summary as before.

## 1.1.1

### Fixed

- **Locale codes and group names from the API were used as path segments unchecked.**
  A group named `../../config/app` would have written outside the lang directory. They
  are validated now — see `TranslationsClient\SafePathSegment`.
- Replaced a dead link to a repository that does not exist with the Translation Manager
  UI: **[translation.metasync.site](https://translation.metasync.site/)**.

## 1.1.0

Translations are edited in the Translation Manager UI — **[translation.metasync.site](https://translation.metasync.site/)**.

### Fixed

- **Values containing double quotes were corrupted on pull.** The generated PHP used
  `addslashes()`, which also escapes `"`. That character is not special inside a
  single-quoted PHP literal, so the added backslash was never consumed by the parser and
  survived into the translation: `class="btn"` reached the page as `class=\"btn\"`.
  Only `\` and `'` are escaped now.
- **A key containing a quote produced an unparsable lang file.** Keys were interpolated
  without escaping, so `it's` emitted `'it's' => ...` — a syntax error in a file every
  request loads, taking the whole application down until the next deploy.
- **A partial pull reported success.** A locale whose request failed, or that came back
  as something other than a data object, was skipped while the command still exited `0`.
  A deploy step could therefore ship a half-updated `lang/` directory without a warning.
  The command now exits non-zero and names the locales it could not pull. The same
  applies to `--locale=xx` naming a locale the Translation Manager does not know.

### Changed

- Lang files are written to a temporary file and renamed into place. An interrupted pull
  now leaves the previous file intact instead of a half-written one.
- Non-string scalars keep their type instead of being cast to a string, so a boolean no
  longer lands in the lang file as `'1'` or `''`.
- PHP array rendering moved into `TranslationsClient\PhpArrayExporter`, covered by tests.

### Added

- Test suite (`composer test`).

## 1.0.1

- Removed the hardcoded version from `composer.json`.

## 1.0.0

- Initial release: `translations:push` and `translations:pull`.
