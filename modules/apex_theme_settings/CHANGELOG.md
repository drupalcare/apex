# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

_Pre-release alpha. Nineteen runtime commits landed between the alpha tag and
2026-08-23 without being logged._

### Changed

- **Settings that depend on another setting now say so.** Directly under that
  setting they sit in one group with a line down the side; further away they
  carry a caption such as "Shown when Auto mode is off". Each
  panel picks two or three columns from the fields it holds, and a switch
  stays with the fields it shows (`FieldLayout`).
  Display only: field names, order and saved values are unchanged.
- **The settings page no longer rearranges itself.** The server now prints
  the left menu and opens one section (`SettingsRail`), where a script used to
  rearrange the visible page. The open section is in the address
  (`?section=KEY`), so a reload or a save returns to it, and a failed save
  opens the section with the error. The admin tabs come with the page on APEX
  settings pages (`SettingsPageTabsHooks`), so they no longer push the form
  down. Submitted fields and saved settings are unchanged. Opened without
  `?section`, the page starts at the first section; it no longer remembers
  one for the browser tab. The region overview shows its own icon in the menu.
  Limits: the tabs and conditional fields inside a section are still set up by
  core's scripts, and below 62rem the menu needs the script to unfold, unless
  scripting is switched off.

### Fixed

- **Accordion icon fill validated with core.** `AccordionIconRegistry` keeps a
  path's own `fill` only when `Color::validateHex()` accepts it, and falls
  back to `currentColor` otherwise.
- **Tests follow the rail layout and the disabled off-canvas block.** The
  pipeline test checks the `data-apex-section` markers instead of the removed
  "Settings - APEX Theme" subtitles; the untouched-save roster drops the eight
  `nav_offcanvas` background keys, which a stock install no longer has.
- **One owner for container membership, and it was FOUR copies, not the three
  the finding predicted.**
- **The site logo's alt text is no longer filed under a region that can
  vanish**, which took the alt text with it.
- **The settings form's section order is stated ONCE.**
- Core's logo/favicon handling is guarded, and the two copy-pasted form helpers
  have one owner.
- Markup removed from translatable strings (SEC-02).
- Inline SVG icons carry the suite's alignment class.

### Removed

- **Eleven methods nothing calls.**

### Changed

- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
