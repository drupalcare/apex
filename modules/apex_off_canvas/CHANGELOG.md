# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

_Pre-release alpha. Eleven runtime commits landed between the alpha tag and
2026-08-23 without being logged._

### Fixed

- **Detaching the open panel left the page scroll locked** and the open
  button announcing `aria-expanded="true"`. The panel is now closed before it
  is released. Pinned by `OffCanvasSurvivesFragmentDetachTest`; the
  stand-down beside apex_menu is pinned by
  `OffCanvasWorksBesideASidebarlessMenuTest`.
- **A trigger button swapped in by a fragment never opened the panel.** The
  buttons were bound only when the panel initialized, so a header fragment
  replaced by Ajax or BigPipe brought an unbound open button, and ARIA state
  kept going to the cached, detached one. Buttons in any attached context are
  now bound once with one shared handler that reads the current panel, the
  cache reads the buttons live, and a released button loses its listener as
  well as its `once()` mark. Pinned by `OffCanvasSurvivesFragmentDetachTest`.
- **`detach()` leaked three listeners that could never be removed.** They were
  bound to `document` as anonymous arrow functions, so nothing held a reference
  to them. Every re-attach added three more.
- **Five of eight settings were inert**, because the module's defaults sat in a
  layer the stored values could not outrank.
- Inline SVG icons carry the suite's alignment class.
- Markup removed from translatable strings (SEC-02).

### Security

- SVG is sanitized **on save**, not only on render.

### Changed

- Defaults single-sourced across ten modules.
- `hook_help()` text is translatable.
- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
