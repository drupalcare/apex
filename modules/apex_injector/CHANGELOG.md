# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

_Pre-release alpha. Nine runtime commits landed between the alpha tag and
2026-08-23 without being logged._

### Fixed, 2026-10-11

- **An external `@import` is removed as a whole statement, and the author's
  next rule survives.** The old pattern removed only `@import url(http` and
  left the rest of the statement behind, an invalid prelude that made the
  browser drop the author's next rule; `@import "https://…"` and
  `@import url(//…)` were not caught at all. Every external spelling (url(…)
  or a quoted string, with `http:`, `https:` or `//`) now goes up to its `;`.
  Relative imports and `url(https://…)` in a property are kept. The
  sanitizer is documented as hygiene for a user who can already inject JS,
  not as a security boundary. Pinned in `InjectorSanitizerTest`.

### Security

- **Code injection is gated behind a dedicated permission**, not merely
  "administer themes". This module puts author-supplied CSS and JS on every
  page, so who may use it is a security decision.
- **The CSS sanitizer could be escaped.** Fixed.
- **Null bytes are stripped BEFORE pattern matching, not after.** Stripping
  afterwards lets a null byte split a forbidden token so the pattern never
  sees it, and the cleaned result is then what ships.

### Fixed

- **The JS toggle returned a 500 on every page** when enabled.

### Changed

- The generated-asset URL and the registration step each have one owner.
- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
