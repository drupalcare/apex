# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

_Pre-release alpha. Seven runtime commits landed between the alpha tag and
2026-08-23 without being logged._

### Fixed

- **`detach()` left file-extension decoration behind.**
  `apexDisplayFileExtensions.detach(.., 'unload')` cleared the `once` marker
  and iterated nothing, so `.apex-display-file`,
  `.apex-display-file--{ext}` and the inline `--apex-file-icon` survived
  unload on markup the behavior no longer owned. Its sibling
  `apexDisplayClickableImages` had always removed its class correctly, which
  is what made this an oversight rather than a policy. `detach()` now removes
  both classes (matched by prefix, so a renamed file cannot strand one) and
  the inline property. Pinned by `DecorateOnAttachTest`, observed failing
  against the unfixed behavior.

- **Region-visibility settings are enforced.** The feature was dead: the
  settings existed and nothing read them, so hiding a region did nothing.
- **An icon position value no browser accepts**, which therefore positioned
  nothing.
- **The Space key was being taken off 16 links a page.** Space is how a
  keyboard user scrolls, so this removed ordinary page scrolling wherever those
  links had focus.

### Changed

- Settings reads moved from the deprecated `theme_get_setting()` to
  `ThemeSettingsProvider` (D11.3).
- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
