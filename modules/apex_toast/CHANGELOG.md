# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Every toast has a copy button (copies the message text) and a move button
  that switches all toasts between the top and bottom edge, keeping the side.
  The visitor's edge is kept for the browser tab. Both are always on.

_Pre-release alpha. Seven runtime commits landed between the alpha tag and
2026-08-23 without being logged._

### Changed, 2026-10-11

- **A toast moves the message's nodes instead of copying them as an HTML
  string.** The server-rendered message is no longer read with `innerHTML` and
  re-parsed into the toast; its child nodes are moved with `append()`. The
  toast renders the same markup; the nodes keep their listeners and any
  reference held to them, and the hidden server-rendered list no longer holds
  a second copy of the text. Pinned by `ToastMovesMessageNodesTest`.

### Changed

- Three attachments declare their theme-settings cache dependency.
- Settings reads moved from `theme_get_setting()` to `ThemeSettingsProvider`.
- Inline SVG icons carry the suite's alignment class.
- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.

### Fixed

- **An untouched save of the theme settings stored every default.** The
  form's defaults are now dropped before core's save, so a later change to a
  default reaches the site. A real choice is still stored.

### Note: the two suspected defects were not real

- **All five settings work.** A walk spent an hour disproving a suspected
  defect that turned out to be **the tester's own clock**, and a later sweep's
  finding against this module **was wrong**. The row was right for the wrong
  reason. Recorded because a module with no defects still deserves a truthful
  history, and because two separate reports against it were both mistaken.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
