# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

_Pre-release alpha. Fourteen runtime commits landed between the alpha tag and
2026-08-23 without being logged._

### Added

- `MenuIconUnderStarkTest`: icons and the display CSS reach a stark page, the
  evidence that `pageAttachments()` is deliberately theme-agnostic.

### Security

- **The write/read asymmetry is closed** (SEC-06). A value sanitized on write
  but not on read is only as safe as every path that ever wrote it.

### Fixed

- **The settings page had six controls and five of them were decorative.** One
  worked. The page looked complete and configured almost nothing.
- **An unknown icon position rendered no icon at all on an item marked
  `has-icon`**, so the markup claimed an icon that was not there.
- **One writer for `$item['icon']`.**

### Changed

- Pixel fields show "px" beside the number instead of in the label.
- Per-menu opt-in; vestigial field config deleted.
- Defaults are single-sourced with `apex_menu_badge`.
- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.

### Note

- One fix in this module turned CI red and it was caught and repaired in the
  next commit. Recorded because the sequence is the useful part: a fix can be
  correct locally and wrong in the suite.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
