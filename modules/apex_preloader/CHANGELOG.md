# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

_Pre-release alpha. Twelve runtime commits landed between the alpha tag and
2026-08-23 without being logged._

### Fixed

- **A site without `basic_html` could not save the theme settings.** For an
  account with `administer filters`, the welcome message forced a text format
  the site lacked and core refused the save ("Text format field is
  required."). The format is now preselected only when it exists.
- **The welcome message ignored its stored text format.** A hardcoded
  allowlist (`plain_text`, `basic_html`, `full_html`) replaced any other
  format with `basic_html` at render time, and on a site without
  `basic_html` the message vanished. The stored format is now used as core's
  text fields use it: access is checked when it is saved, and a missing or
  disabled format renders nothing (core's ProcessedText). With no stored
  format, the module default `basic_html` applies, so a site without
  `basic_html` also shows nothing (it fails closed; see the README). A
  message stored in a missing or disabled format is now locked on the
  settings form, as core locks it. The message's format cache tags
  and the libraries its filters attach (e.g. `filter/caption`) now reach
  the page instead of being discarded by the isolated render.
- **Rule 27a had never run here: nine gated values outlived every style
  switch.** Changing the preloader style left the previous style's settings
  stored, so switching back silently restored options the site owner believed
  they had replaced.
- **`#default_tab` named an id no element carried**, and **the obvious fix
  named another module's pane**, which would have opened the wrong module's
  tab.
- CSS `url()` escaping has one owner (SEC-07).

### Changed

- The read path names the constant it reads rather than repeating its value.
- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- **Preloader tabs say why they are empty.** While the preloader is off, the
  Appearance, Colors, Timing and Message tabs show "The preloader is off." and
  a link to the switch.
- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
