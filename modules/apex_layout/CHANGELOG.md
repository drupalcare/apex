# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

_Pre-release alpha. Seventeen runtime commits landed between the alpha tag and
2026-08-23 without being logged._

### Fixed

- **The emitted CSS now stays inside its cascade layer**, so it competes where
  it is meant to rather than winning or losing by accident.
- **The toggles reset the settings they gate.**
- Region collapse is width-aware; the hard site-width layout rules are
  restored.
- Two dead Solo-port leftovers deleted.
- Inline SVG icons carry the suite's alignment class.

### Added

- A test pinning that **the two megamenu rosters are one list written twice**.
- A test that fails when `apex_style` renames the header preset. Previously
  it could be renamed and **nothing went red**.

### Changed

- The column layout settings say which setting applies to how many columns.
- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
