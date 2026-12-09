# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Changed

- The selector Copy button uses the parent's shared copy routine
  (`apex/clipboard`) instead of its own copy.

### Deprecated

- `apex_blueprint.standalone_document` and `apex_blueprint.stylesheets` (and
  their interfaces) forward to the APEX parent's `apex.standalone_document` and
  `apex.standalone_stylesheets`; they are removed in the next major version.

_Pre-release alpha. Six runtime commits landed between the alpha tag and
2026-08-23 without being logged._

### Changed (shared standalone-page code)

- The APEX-theme guard, the document head (description, canonical, social
  cards, JSON-LD) and the isolated rendering moved out of
  `BlueprintPageController` into `StandaloneDocument`
  (`apex_blueprint.standalone_document`), and the `<head>` markup into
  `templates/apex-blueprint-head.html.twig`, so `/apex/patterns`
  (apex_patterns) uses the same code instead of a copy.
  `BlueprintStylesheets::urls()` takes optional extra style sheets, linked after
  `blueprint-page.css`. The rendered `/apex/blueprint` HTML and response
  headers are byte-identical to before (checked with a Functional capture,
  normalizing only the per-install asset query string, port and site id).

### Added

- **Public blueprint page** at `/apex/blueprint`, behind the new
  `view apex blueprint` permission (granted to nobody by default). A
  standalone HTML document: no theme, toolbar or script, wearing the site's
  active color scheme and APEX's design tokens. Regions in `page.html.twig`
  order (pinned by `BlueprintPageOrderDriftTest`), each container stacking at
  its own breakpoint, and each region's features shown only when the exact
  setting exists on the site (`RegionFeatures`, pinned by
  `RegionFeaturesPatternDriftTest`). Indexable: description, canonical,
  robots, Open Graph, Twitter card and JSON-LD; a `nofollow` APEX credit.
  404 under a non-APEX theme.

### Changed

- **The admin "Theme Blueprint" tab is a quiet page map**: one button per
  region colored by its state (Enabled, Disabled, Empty, as on the Region
  Overview) beside one region's details (purpose, examples, CSS classes with
  Copy, Place a block here). It follows the admin theme, light and Gin dark
  (maintainer's ruling 2026-10-04); the marketing hero is gone.
- **Region purpose and examples moved to `RegionDescriptionsInterface`**, the
  one home both blueprint pages read.

### Fixed

- **Every selector the layout view taught matched nothing.** This module's
  entire job is showing a builder which selectors to target, so a wrong
  selector is not a cosmetic defect: it is the feature being wrong while
  looking authoritative.
- **The four container banners taught half a selector set**, so a builder
  following them styled some of what they had been shown and not the rest.
- Two emoji reached the page as escaped text rather than glyphs.

### Changed

- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.

### Fixed

- **The blueprint taught selectors that matched nothing.** It showed a
  `<div class="apex-region__inner">` wrapper per region (that class is on no
  element of a rendered page), machine-name DOM ids where the theme emits
  hyphenated ones, and a `page-wrapper__inner` that exists nowhere. It now
  shows the canonical selector set from `RegionsProvider::buildRegionSelectors()`
  (the same selectors the color scheme engine writes, and no DOM id.
- Eight of 31 region labels disagreed with `apex.regions.yml`; the roster is
  derived from `RegionsProviderInterface` now instead of restated.
- The four container `id`/`label` pairs were declared and never rendered; the
  template reads them.
- Removed a dead `{% if regions.hidden %}` branch and its legend swatch for a
  region type retired by the No Legacy Code policy.
- Removed an unreachable `ensureExists()` branch in the theme-settings
  subscriber that carried a second, never-rendered accordion title.

### Changed

- All user-facing text is translatable: the intro, the feature cards, the
  starting-combination list, every region's purpose and examples, the section
  headings and the inline field labels.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
