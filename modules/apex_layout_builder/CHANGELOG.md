# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

_Pre-release alpha. Twelve runtime commits landed between the alpha tag and
2026-08-23 without being logged._

### Fixed

- **The Layout Builder admin styles load only under an APEX theme** (owner
  decision, 2026-10-10). `pageAttachments()` attached them under Olivero and
  Gin too; it now opens with the `isApexTheme()` guard. The hook service gains
  `@apex.theme_detection` as its second argument, so run `drush cr` after
  deploying. Pinned by `LayoutBuilderAdminCssThemeScopeTest`.
- **The bound has one owner, the schema, and the form derives it. The
  lockout is gone.** A stored value outside the form's range used to make the
  form unsaveable, so the only way out was editing config directly.
- **The collapse default is read from the default theme** rather than assumed.
- Breakpoints have one owner, shared with `apex_block`.
- CSS corruption from a botched find/replace repaired; Layout Builder dark mode
  added.
- **The Layout Builder editor's dark colors follow the ADMIN theme, not the
  visitor's OS.** They keyed off `@media (prefers-color-scheme: dark)`, which
  is the front-end signal: it missed Gin's forced dark, and, worse, it fired
  on a light admin whenever the OS was dark, which is what a stock site running
  Claro always does. Now `html.gin--dark-mode`.

### Changed

- Pixel fields show "px" beside the number instead of in the label.
- Typography and layout-builder defaults deduplicated.
- `hook_help()` text is translatable.
- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
