# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

_Pre-release alpha. Twelve runtime commits landed between the alpha tag and
2026-08-23 without being logged._

### Security

- **A speculation-rules XSS fix**, plus core-first sanitization throughout.

### Fixed

- **An untouched save of the theme settings stored every default.** The 15
  performance defaults are now dropped before core's save, after the toggle
  reset, so a later change to a default reaches the site. A real choice is
  still stored. The theme settings subscriber takes two more constructor
  arguments; rebuild the container after deploying.
- **Seventeen settings, none inert, and four defects underneath them.**
- **A switched-off toggle now resets the values it gated.**
- Markup removed from translatable strings (SEC-02).

### Changed

- The Embed Facades help says what the setting does and no longer quotes
  download sizes and scores without a source.
- Defaults single-sourced.
- `hook_help()` text is translatable.
- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
