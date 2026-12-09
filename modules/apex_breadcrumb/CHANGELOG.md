# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

_Pre-release alpha. Eight runtime commits landed between the alpha tag and
2026-08-23 without being logged._

### Fixed

- **The scroll feature had never rendered a pixel.** It shipped as a setting
  that did nothing.
- **The route roster was written down three times in one file**, so the three
  copies could disagree about which route maps to which parameter name.
- The Drupal 12 compatibility shim (`LegacyRequirementsHook`) is deleted.

### Changed

- Defaults are single-sourced rather than restated per consumer.
- Settings reads moved from `theme_get_setting()` to `ThemeSettingsProvider`.
- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.

### Added

- **Parent pages in the trail.** A new theme setting, off by default, shows the
  pages above the current one in its URL. It reuses core's path-based builder.
- **Other breadcrumb builders win.** The builder's priority drops from 100 to 1, so
  any other builder on a site runs first, leaving only core's fallback below it.
- `EntityRouteParameterNamesMatchCoreTest`, which reads core's canonical link
  templates live rather than copying them into an expectation.
- **Term pages show their name.** With "Show Current Page Title" on, a taxonomy
  term page now ends its trail with the term's name. Core's term builder still
  builds the trail; a `hook_system_breadcrumb_alter()` implementation appends
  the name. Kernel test: `TermBreadcrumbAlterTest`.

### Fixed

- **The horizontal-scroll feature works.** `breadcrumb__scroll_on` had never
  changed how a trail renders: `hook_preprocess_breadcrumb()` added an
  `apex-breadcrumb--scroll` modifier to `$variables['attributes']`, and no
  breadcrumb template can print it. Core's `breadcrumb` theme hook declares
  only `links`, and `apex_theme`'s `<nav>` carries a hard-coded class list. The
  toggle ships ON, so every install loaded a style sheet that matched nothing.
  The style sheet now styles `ul.apex-breadcrumb__menu` directly and the
  template's conditional `attach_library` is the single gate, which is the gate
  that was already working.
- The "Show Current Page Title" help text no longer promises taxonomy terms.
  Core's `TermBreadcrumbBuilder` is registered at priority 1002 against this
  module's 100 and `BreadcrumbManager` stops at the first builder that applies,
  so the feature has never reached a term page.
- `ApexBreadcrumbFeatureProvider::getLibraries()` no longer names
  `apex_breadcrumb/breadcrumb`, which this module has never defined.
- `ApexBreadcrumbBuilder::applies()` adopts Drupal 11.3's optional
  `CacheableMetadata` argument and declares the `route` and `theme` contexts
  and the `config:{theme}.settings` tag its decision varies by. Previously the
  cacheability was declared only in `build()`, so a page where the builder
  *declined* cached core's fallback trail with no dependency on the setting
  that caused the decline: turning the feature on left already-rendered pages
  stale, and the two outcomes varied by disjoint context sets, which made the
  breadcrumb block trip `VariationCache`'s "Trying to overwrite a cache
  redirect" warning once one session saw both. Also clears the "will require a
  new `CacheableMetadata` argument" deprecation.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
