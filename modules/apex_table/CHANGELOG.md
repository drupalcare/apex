# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed

- "Responsive horizontal scroll" (`table__responsive_on`) now also covers tables typed into a text field. They got the
  content-table styling but never the scroll wrapper, because they do not pass through the table templates, so a wide
  table pushed the whole page sideways on a phone. Each one now gets the template's wrapper
  (`Render\ContentTableWrapper`, a `#post_render` callback added in `preprocess_field` only when the setting is on).
  Verified on 70 tables: none narrowed, none wrapped twice, striping intact, no page overflow at 390/768; setting off
  prints no wrapper.

_Pre-release alpha. Eleven runtime commits landed between the alpha tag and
2026-08-23 without being logged._

### Fixed

- **Two settings you could tick and watch do nothing.**
- **The header-background fallbacks are gone and the fact has ONE owner.**
  Inline `var(--x, fallback)` defaults were a second copy of a value the theme
  already declares.
- **One owner for "context value, else global"**, and the test that named the
  defect **had been passing because its fixture could not fail**.
- Markup removed from translatable strings (SEC-02).

### Changed

- The override "Table style" and "Cell padding" settings say which tables they
  apply to.
- The "Responsive horizontal scroll" help no longer says tables in text fields
  are left out; they scroll too.
- The read path names the constant it reads rather than repeating its value.
- Config colors route through the shared `CssColorSanitizer`.
- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
