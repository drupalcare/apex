# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

_Pre-release alpha. Thirteen runtime commits landed between the alpha tag and
2026-08-23 without being logged._

### Fixed

- A picture narrower than a mode's widest style no longer repeats a width in its `srcset`. Styles that do not upscale return the source width for every larger target; the formatter now lists each width once, as the HTML standard requires.

### Changed

- The Card XL and Content XL image styles are 1920px wide (1920x1280 and 1920x1440), up from 1440px. A picture in a two-thirds column is drawn about 960px wide, so high-density screens now get a sharp copy. Existing sites get it through `drush updatedb` unless they changed those styles themselves.

### Added

- Screenshot image mode `apex_shot` with six image styles (`apex_ri_shot_*`, 480 to 2400 px wide). They scale a picture to the width and keep its natural height, so a tall or wide screenshot is never cropped. Nothing existing changes: the Hero, Card and Content modes keep their crops. New installs get them from `config/optional`. Existing sites get them from `drush updatedb` (`apex_responsive_image_post_update_screenshot_mode`); a style or mode that is already there keeps its values.
- `ResponsiveImageDebugUnderStarkTest`: the debug overlay attaches under
  stark, the evidence that `pageAttachments()` is deliberately theme-agnostic.
- README `## Debug`: toggling the debug flag is `drush state:set` (or
  `state:del`) followed by `drush cr`. The flag is deliberately not
  cache-aware, as with core's own dev flags. Pinned by
  `DebugFlagRebuildContractDriftTest`.

### Fixed

- **The debug overlay froze on any fragment detach.** Ajax, BigPipe and
  dialog close detach fragments with the default `'unload'` trigger, and
  `detach()` cleared the poll interval and resize listener of every tracked
  image. It now releases only images the detached context is or contains,
  and removes their `once()` mark so a later attach can track them again.
  Pinned by `RiDebugSurvivesFragmentDetachTest`.
- **The module could never know the region it was rendering in, so it stops
  guessing.** It had been inferring a region and getting it wrong; an honest
  fallback replaced the guess.
- **`min_width` retired. It was a second copy of the image style's own
  width.** Two owners for one fact, and the copy could disagree.
- **The LCP image is kept out of lazy loading**, which otherwise delays the
  one image that decides the metric.
- Schema declared for the formatter's settings.
- Markup removed from translatable strings (SEC-02).

### Changed

- The `sizes` attribute is driven from the resolved width.
- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.

### Documented

- The **768/992 breakpoint-fallback divergence is intentional** and is now
  written down, so it is not "fixed" into agreement by someone reading it as
  drift.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
