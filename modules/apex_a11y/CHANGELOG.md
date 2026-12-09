# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

_Pre-release alpha. Twelve runtime commits landed between the alpha tag and
2026-08-23 without being logged; they are reconstructed here from the module's
own git history._

### Changed

- **"Skip to main content" is now enabled by default.** It is the
  WCAG-recommended primary skip target; the other three skip links remain
  opt-in. `ApexA11yDefaults::SKIP_LINK_DEFAULTS` is the one owner of those
  states and the schema derives from it.
- **Copyright's accessibility settings moved to their own Accessibility tab**,
  so the list of accessibility options has a single owner instead of being
  split across two tabs.
- Relicensed **MIT to GPL-2.0-or-later**, with the rest of the free APEX suite.
- Settings reads moved from `theme_get_setting()` to `ThemeSettingsProvider`.
- The theme-settings schema is now assembled from per-module fragments rather
  than one monolithic file.
- `version:` removed from `info.yml`. drupal.org supplies it at packaging.

### Fixed

- **An untouched save of the theme settings stored every default.** The
  form's defaults are now dropped before core's save, so a later change to a
  default reaches the site. A real choice is still stored.
- **Unchecking a label toggle now deletes the label it gated.** Previously the
  value survived its own toggle, so re-enabling the toggle silently brought
  back text the site owner believed they had removed.
- **A stored ARIA or skip-link label longer than 128 characters could block
  every subsequent save of the theme settings form**, including other
  modules' settings. The schema allowed 255 on thirteen fields while the form
  enforced 128, and core enforces `#maxlength` server-side, so an over-long
  value reachable via `drush cset` or a config import came back as the field's
  default and failed validation on a field nobody had touched. Both now derive
  from `ApexA11yDefaults::TEXT_MAXLENGTH`.
- Markup removed from translatable strings, so translators receive whole
  sentences rather than fragments wrapped around HTML.
- Non-ASCII characters stripped from this module's CSS and JS.
- Three PHPStan level-6 errors cleared.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
