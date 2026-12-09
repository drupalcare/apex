# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

_Pre-release alpha. Eleven runtime commits landed between the alpha tag and
2026-08-23 without being logged._

### Security

- **The write/read asymmetry is closed** (SEC-05).

### Fixed

- **The one measured case in the suite where the form and the schema actively
  disagreed** about a bound. Not two copies drifting, but two rules
  contradicting each other.
- A cascade fix plus **three silent failures**.
- The last two open items turned out to be **one defect with two faces**.

### Changed

- Migrated onto the **shared dimension field builder**, so the unit toggle,
  conversion and clamping are no longer this module's own code.
- Inline SVG icons carry the suite's alignment class.
- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
