# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

_Pre-release alpha. Six runtime commits landed between the alpha tag and
2026-08-23 without being logged._

### Changed

- `preprocessMenuLocalTasks()` now hands `menu-local-tasks.html.twig`
  `primary_attributes` / `secondary_attributes` Attribute objects instead of
  the `apex_tabs_classes` / `apex_tabs_secondary_classes` class arrays; the
  template folds its own structural classes in with `.addClass()` (rule 18).
  Rendered class set unchanged.
- **The tab vocabulary has one owner**: the module's own tests had asked for
  it, in writing, before it existed.
- Settings reads moved from `theme_get_setting()` to `ThemeSettingsProvider`.
- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.

### Note

- A Stage 2 record for this module once carried a **recorded PASS on a tier
  that was red**. The lane's auditor caught it. Recorded here because the
  failure was in the reporting, not the code.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
