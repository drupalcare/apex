# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Changed

- Copy link uses the parent's shared copy routine and Google Material copy
  icon (`apex/clipboard`). Fixes "Link copied" being announced when the
  fallback copied nothing.

### Changed

- The Solid and Outline fills show each brand's logo alone (apex_social's logo-only artwork), sized at 55% of the
  tile or ring; Fill style "None" keeps the disc. The fill decides, as in apex_social; there is no separate setting.

_Pre-release alpha. Ten runtime commits landed between the alpha tag and
2026-08-23 without being logged._

### Fixed

- **An untouched save of the theme settings stored every default.** The
  form's defaults are now dropped before core's save, so a later change to a
  default reaches the site. A real choice is still stored. The platform and
  content-type lists have a schema default (the empty list) and are stored as
  the sequence the schema declares, not core's checkboxes map.
- **Share links opened in the same tab on any site that did not seed the
  setting.** "Open in new window" defaults to on, but an unset key read as
  off; it now reads as the default the form already shows.

- **The solid tiles painted an invisible glyph on any site with no scheme,
  and the fix had to be made twice.** The knock-out read `--r-background`,
  which is DEFINED and transparent without a scheme, so the `Canvas` fallback
  never fired: a `var()` fallback guards a missing value, never a bad one.
  Platform icons were corrected first; the stroke-based utility buttons (copy,
  web share, print, QR) kept the same bug three lines below the fix and were
  corrected on 2026-09-09 after the maintainer saw them as filled tiles with
  nothing in them.

- **Four form bounds the schema never declared.** The form enforced limits the
  storage layer knew nothing about, so a value legal in config was rejected by
  the form.
- **A margin fix that had to MOVE code rather than change it**: the
  declaration was correct and in the wrong place.
- Per-platform knock-out color, and a real bounce animation.
- The mobile-breakpoint toggle resets the value it gates.
- Markup removed from translatable strings (SEC-02).

### Changed

- Config colors route through the shared `CssColorSanitizer`.
- Defaults single-sourced.
- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.

### Fixed

- The four utility icons (copy, web share, print, QR) rendered as solid
  blobs under the shipped `solid` fill. The fill override applied to every
  shape inside an icon, including the stroke-based line drawings, painting
  them the same color as their own stroke.
- The bottom-bar page margin shipped on every page of the site regardless
  of whether a share bar rendered there: 88px of dead space on a site with
  no platforms enabled. It now travels with the bar that needs it.
- The QR dialog's close button was invisible at rest (1.02:1) because it
  used the button-pair text color over the dialog's own background.

### Changed

- `hook_page_attachments()` is gone; the new `ShareFixedLayoutCss` service
  builds the fixed-position CSS and `ShareRenderer` attaches it.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
