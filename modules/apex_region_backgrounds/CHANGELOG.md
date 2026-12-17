# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

_Pre-release alpha. Twenty-two runtime commits landed between the alpha tag and
2026-08-23 without being logged._

### Fixed

- **Unchecking "Create gradient" deletes the gradient it gates (rule 27a).** The second color, its opacity and the angle are only hidden by `#states`, so they stayed stored and re-checking the box restored the old gradient. `ThemeSettingsSubscriber::resetGradientSubmit()`, registered before core's save, writes them as NULL for every rendered region whose toggle is off, and the shared `SettingsDefaultDropper` removes them and clears what an earlier save stored. A region without a Backgrounds tab on the form is left untouched. The test that pinned the defect is now `RegionBackgroundsSettingsFormTest::testUncheckingTheGradientToggleDeletesItsValues()`.
- **A region's gradient or image no longer disappears when Duo is switched
  on.** The paint was always correct and was covered: the theme paints
  `.apex-page--duo .apex-container > .apex-container__inner` with an opaque
  `background-color: var(--r-background)`, directly over the shell this module
  paints. Mono paints no inner layer, which is why the region looked right
  until Duo was enabled. A region with a gradient or an uploaded image now
  also clears that inner layer. Measured on dd.local: the breadcrumb's inner
  went from an opaque `rgb(235, 237, 240)` to transparent, and the gradient
  and photo beneath it became visible.
- **The clear is `background-color`, never `--r-background`.** Both make the
  inner transparent, but `--r-background` is an inherited property, so setting
  it would hand `transparent` to every descendant that reads it: the table
  tints and the other `color-mix()` surfaces inside that region. It would also
  make this module a second author of a variable the scheme engine owns.
- **Only where something would actually be covered.** A solid color is not
  cleared: Duo's inner paints the same scheme color, so clearing it there
  would strip the Duo framing from every region that merely has a color set.
  `apex_page` is excluded. It is the cascade root and has no shell/inner
  pair.
- **The controls worked; the machinery around them did not.** The settings
  saved and read back correctly while the pipeline that turns them into CSS
  was defective.
- **A half-finished gradient no longer blanks the region.** A partially
  configured gradient used to produce an empty background rather than falling
  back.
- CSS `url()` escaping has one owner (SEC-07).
- Markup removed from translatable strings (SEC-02).

### Changed

- The background image settings say they apply only to an uploaded image.
- **126 schema keys take their bound from one constant.**
- The generated-asset URL and the registration step each have one owner.
- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
