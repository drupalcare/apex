# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

_Pre-release alpha. Twenty-nine runtime commits landed between the alpha tag
and 2026-08-23 without being logged; the notable ones are reconstructed here
from the module's own git history._

### Fixed

- **An untouched save of the theme settings stored every default.** The
  form's defaults are now dropped before core's save, so a later change to a
  default reaches the site. A real choice is still stored.
- **View transitions never ran, on any page.** The feature shipped enabled and
  did nothing at all.
- **The scroll fade's initial reveal was a no-op**, so content that started
  above the fold could stay invisible.
- **The animated-border style select had never changed a pixel.** Every option
  rendered the same border.
- **The page-load animation's duration setting never reached the element it
  animates**, so changing it did nothing.
- **The text-animation speed is now declared once, and it is 10s.** The schema,
  the form builder and the render hook each said `5s` while `apex_theme`'s
  install config shipped `10s`, so **every install had always painted at 10s
  and none of the three declarations was ever reached**. Settled at the value
  sites actually render, which is why nothing changes on screen.
- **The six animation toggles now reset the values they gate.** Unchecking one
  used to leave its settings stored, so re-checking it silently restored
  options the site owner believed they had cleared.
- The animated-border color is validated on submit rather than accepted and
  sanitized later.
- The border-width bounds now agree across schema, form and render.
- Three scroll-animation defects that no gate could see, including a narrowing
  optimization that could hide content when an `IntersectionObserver` was late
  or silent, which a background tab and a cross-document view transition both
  cause ordinarily.

### Changed

- `ANIMATED_REGIONS` and the gradient roster each have one owner and are
  derived from, not restated.
- Config colors route through the shared `CssColorSanitizer`, and CSS keyword
  allowlists have a single owner.
- `hook_help()` text is translatable.
- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.
- `version:` removed from `info.yml`. drupal.org supplies it at packaging.

### Removed

- **The scroll-reveal API, which could only ever return FALSE.**

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
