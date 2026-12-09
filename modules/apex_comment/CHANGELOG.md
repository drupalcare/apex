# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

_Pre-release alpha. Ten runtime commits landed between the alpha tag and
2026-08-23 without being logged._

### Changed

- **Comment text follows the typography setting.** Body and author line heights use `--apex-leading-relaxed` / `--apex-leading-tight`, which derive from the setting's body line height.

### Fixed

- **A relative comment date no longer stays stale in the render cache.** With the "relative" date format and the date shown, the comment's cache max-age now ends when its "... ago" text changes; other formats stay permanent. The anonymous page cache is not covered: it takes its expiry from the site's page cache setting.
- **An untouched save of the theme settings stored every default.** The
  form's defaults are now dropped before core's save, so a later change to a
  default reaches the site. A real choice is still stored.

- **A detach/attach cycle appended a second replies toggle.** The behavior
  builds its whole toggle UI in JS: a wrapper and button appended into each
  parent comment's footer, plus a click listener, but `detach(.., 'unload')`
  removed only the `once` marker, which is the one thing stopping `attach()`
  running again. Drupal's Ajax detaches and re-attaches around replaced
  content, so the second pass appended **another** toggle into the same footer
  and left the first button's listener live on an element nothing pointed at
  any more. The listener could not have been removed even deliberately: it was
  an anonymous arrow passed straight to `addEventListener`. `detach()` now
  un-builds exactly what `attach()` built. One `AbortController` per pass for
  the listeners, and a `WeakMap` of the wrappers and marker classes, driven by
  the elements `once.remove()` returns. Pinned by `CommentRepliesToggleTest`,
  which was written first and observed failing (2 toggles where 1 was
  expected) against the unfixed module.

- **`'relative'` was not a dead alias. It was squatting a machine name sites
  are free to use.** `comment__date_format` holds a core `date_format`
  config-entity id, and a site builder may create one with any machine name.
  Core ships no `relative` format and reserves no name, so a site that created
  its own got **"3 hours ago" instead of the pattern it wrote**, with nothing
  in the UI, the schema or any test to explain it. Only `apex_relative` is
  synthetic now.
- **A badge that could not appear** under any configuration.
- CSS that core deletes, and a date format that outlived the switch which used
  to select it.
- Inline SVG icons carry the suite's alignment class.
- Markup removed from translatable strings (SEC-02).

### Changed

- Three return types tightened; four PHPStan baseline entries retired.
- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
