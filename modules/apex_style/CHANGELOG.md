# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

_Pre-release alpha. Twenty-two runtime commits landed between the alpha tag and
2026-08-23 without being logged._

### Added

- **Display Breadcrumb region before the Title region** (Global > Interface
  Behavior, `style__breadcrumb_before_title_on`, off by default). The theme's
  page template swaps the two regions from this value, so the reading order
  matches what is shown; the body gets `apex-style__breadcrumb-before-title`.
- **Enable Sticky Header** (Header > Region Configuration,
  `style__header_sticky_on`, off by default). Works only while the Primary
  Navigation region is empty: apex_theme's `_header.html.twig` adds
  `apex-header--sticky` only then, so the header and the sticky navigation
  never stack on small screens.

### Fixed

- **Sticky Primary Navigation now works with the header/menu order flipped.**
  The two settings are independent: the form no longer disables the sticky
  box, the submit handler no longer forces it off, the library attaches
  whenever sticky is on, and `nav-sticky.css` re-asserts `position: sticky`
  over the flip rule's `position: relative`.
- **An untouched save of the theme settings stored every default.** The
  form's defaults are now dropped before core's save, so a later change to a
  default reaches the site. A real choice is still stored. The reading-mode
  list has a schema default (the empty list) and is normalized with core's
  checkboxes helper first.
- **Centered login and sticky navigation were off on any site that did not
  seed them.** Both default to on, but an unset key read as off; it now reads
  as the default the form already shows. The twelve verticals seed neither.
- **An unchecked border kept `border_color: null` in config.** The reset
  wrote NULL on every save; the default is now dropped, so the key is gone
  for every container whose border fields are on the form. A container with
  no block in its regions is not on the form, so its seeded
  `border_color: ~` stays until it is, by design: a save never touches a key
  it did not show.
- **Saving the form reset borders it never showed.** A container's border
  fields are on the form only while one of its regions holds a block, and the
  reset read their absence as "unchecked" and overwrote the stored border.
- **An unset border width now renders `ApexStyleDefaults::BORDER_WIDTH`**
  instead of a hand-typed 1.
- **Five body-class checkboxes were ticked and emitted nothing.**
- **The flip-header feature now styles something**, and it can **no longer
  cancel sticky nav**, which it silently did before.
- **The sticky shadow means stuck**, and the sticky sentinel no longer leaks.
- **The border fieldset sizing works**, and nothing from this module is deleted
  by another any more.
- **"None" means none**, and a refused value now says so instead of failing
  silently.
- The roster owns which regions sit where.

### Removed

- **Six CSS files that ship in no library**: downloaded by nothing, styling
  nothing.
- An admin library nothing attaches, and two class names nothing styles.
- A page-title variable only frozen code reads.

### Changed

- **The region "CSS Classes Only" field takes its own row** on the theme
  settings form. `RegionStyle::buildCssClassesFormField()` adds the wrapper
  class `apex-admin-field--full-row`, which `apex-admin-settings.css` lists
  with the other full-width items.
- **A test renamed:** `StyleRenderTest::testEnablingABorderOnTheStockThemeRendersNothingVisible()`
  is now `testEnablingABorderOnTheStockThemeRendersTheOwnerDefaults()`. The
  theme's seed was fixed (f4e38145), so the old name described a symptom
  that no longer exists; the test now pins seed == owner default.
- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
