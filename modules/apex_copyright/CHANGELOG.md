# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- "Organization URL" setting (Copyright tab): when set, the organization name in the Copyright Text
  (`%site_name%`) links to it. Empty by default, so existing blocks are unchanged.

### Fixed

- The logo ("Show logo") rendered at 0x0: the image had only a max height, and the theme's `max-inline-size: 100%`
  inside the inline-flex wrapper collapsed an SVG logo sized by its viewBox. It now has a fixed 24px height and a
  width from its own proportions.
- The centerd layout no longer adds top padding above the block.

### Changed

- Pixel fields show "px" beside the number instead of in the label.
- Form help: Start year and Organization name now say they appear only where the Copyright Text contains `%year%` /
  `%site_name%` (an editor filled both and saw no year, because the text had no placeholder).
- The twelve APEX sub-themes now ship their copyright block text with `© %year% %site_name%.` in front of their own
  sentence, so a fresh install shows the year and the organization (only apex_theme did before).
- Every feature is ON by default (owner 2026-10-24: a user can switch a feature off, but never discovers one that does
  not show): logo, legal-link icons, "Powered by APEX", the developer credit and schema.org data, in the block's
  default configuration and in all fourteen APEX themes' shipped copyright blocks (apex_theme already shipped them on).

_Pre-release alpha. Nine runtime commits landed between the alpha tag and
2026-08-23 without being logged._

### Changed

- **Copyright text follows the typography setting.** The block's font size uses `--apex-text-xs` and its line height the leading tokens, so both track the setting.

### Security

- Legal-link URLs and extra classes are sanitized before they reach markup.

### Fixed

- **A logo `alt` nobody could set.** The field existed with no way to reach it.
- **Three pieces of JavaScript that never ran.**
- **A legal value that jammed the form**, blocking the save.
- **The two feature toggles now reset the values they gate**, so unchecking one
  clears its settings instead of leaving them to reappear.

### Changed

- Defaults are single-sourced rather than restated per consumer.
- Three attachments declare their theme-settings cache dependency.
- `hook_help()` text is translatable.
- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
