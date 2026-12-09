# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

_Pre-release alpha. Eighteen runtime commits landed between the alpha tag and
2026-08-23 without being logged._

### Changed

- **Headings, page title and site name follow the body in fixed mode.** Each
  step above the body is the owner's size x the breakpoint's ratio^k, so h5..h1
  climb from the body at every width (h6 = the body), the page title and site
  name on "Auto" follow it through 4xl/3xl, and the heading margin is the
  owner's size. With no saved line height the body uses the curve's value for
  the owner's size. The h1..h6 variables are no longer written by PHP:
  apex_theme maps them onto the steps, and heading line heights are the body
  line height times each step's leading ratio. Unchanged inside the page
  wrapper at the default settings; headings outside it (dialogs, off-canvas)
  now follow the scale, as all text does.
- **API: the `TypographyConfigInterface` and
  `TypographyCssVariablesBuilderInterface` getters now take `$themeName`.**
- **The body follows the setting.** The body line height is also written on `body`, so text outside the page wrapper follows it. In fixed mode the text steps beside the body (`xs`, `2xs`, `lg`) are written per breakpoint from the owner's body size instead of keeping their default values.

### Fixed

- **Typography read the default theme, not the theme being rendered.** A page
  in another theme (a sub-theme chosen per section) got the default theme's
  base, site-name and title sizes and date format. `TypographyConfig` now
  takes the theme name and reads it through core's `ThemeSettingsProvider`.
  The node date also carries the rendered theme's `config:<theme>.settings`
  tag, so saving the date format invalidates rendered nodes.
- **`array_merge` renumbered the breakpoint-scale keys, so EVERY HEADING
  SHIPPED AT ITS MOBILE SIZE.** The scale existed, was configured, and was
  silently discarded by a renumbering nobody could see.
- **The page-title size had never worked**, and the front page was wrong with
  **no setting at all** to explain it.
- **A step value was silently bricking the whole settings form.**
- **The last field with no server-side bound** now has one.
- **Three kinds of output that nothing consumes**, one of which also
  contradicted its own toggle.
- **The fluid scale clamps its own inputs**, with one owner for the base
  font-size bound rather than four.

### Changed

- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
