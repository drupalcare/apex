# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

_Pre-release alpha. Twenty-four runtime commits landed between the alpha tag
and 2026-08-23 without being logged._

### Changed

- **"Disable padding for this region" is now two switches**, "Remove side
  padding (left and right)" and "Remove top and bottom padding", on every
  region, container and slot. Each `width__<key>_padding_off_on` became
  `width__<key>_padding_inline_off_on` and `width__<key>_padding_block_off_on`;
  the theme adds `apex-padding-inline-off` and `apex-padding-block-off`. The
  primary navigation still ships with both off. A site that had ticked the old
  box gets its padding back until the new boxes are ticked (no update path
  before release). Responsive image sizes follow the side padding only.

### Fixed

- **The theme settings page threw a TypeError when a width was stored as a
  string.** A theme without a settings schema stores `"1440"`, and the shared
  dimension builder takes a number. The saved value is now converted when it
  is numeric and falls back to the default otherwise. Pinned by
  `StoredWidthValueTypeTest`.

- **An untouched save of the theme settings stored every default.** The width
  defaults, including the 13 keys apex_theme's install config seeds, are now
  dropped before core's save, so a later change to a default reaches the site;
  every reader falls back to the same default, so the page does not change. A
  real choice is still stored. The theme settings subscriber takes two more
  constructor arguments; rebuild the container after deploying.
- **A custom spacing value came back when its Auto toggle was unticked.**
  Checking Auto now resets the hidden value and unit to their defaults
  (rule 27a). The reset deliberately runs before the drop (reset, drop, core),
  so the defaults it writes are dropped rather than stored.
- **The region block padding help text said "Default: 32px"; the default is
  24px.** The site width and the three spacing help texts are now derived
  from the constants. `HelpTextDefaultsDriftTest` fails on a hand-typed
  default under `src/` ("Default: 32px", "Default 32px", "Defaults to 32px",
  or a literal `@default` argument); on the previous tree it flags all four
  texts.
- The grouped regions' padding-off flags read the same default as the form
  (`ApexWidthDefaults::paddingOffByDefault()`); no grouped region changes.

### Changed

- **The page cap and the per-type / per-node gates follow the theme being
  rendered.** `WidthCalculatorInterface::calculateWidth()`, `getSiteWidth()`,
  `getBundleWidth()` and `getNodeWidth()` take `$themeName`, and
  `WidthCalculator` reads through core's `ThemeSettingsProvider` (constructor
  argument changed from `@config.factory`). `--apex-site-width` and the
  parent's resolved width now always agree. The node edit form still shows
  the default theme's width, on purpose: it renders in the admin theme.
- **The page cap is invalidated when a width override changes.**
  `ApexWidthHooks::pageAttachments()` now carries the route context and the
  `apex_node_width_list` / `config:apex_type_width_list` tags, shared with
  `CascadingResolvedWidthProvider` through its `CACHE_TAGS` /
  `CACHE_CONTEXTS` constants, so a cached page no longer keeps the old cap.
- **Switching per-type widths off in one theme no longer wipes another
  theme's.** The gate is per theme but the `apex_type_width` entities are
  site-wide; they are now deleted only when no other installed APEX theme
  still has `width__per_type_on`, and otherwise kept with a message naming it.
- **One owner for the page's node.** New `CurrentNodeResolver`
  (`apex_width.current_node_resolver`) feeds both the cap and
  `CascadingResolvedWidthProvider`, so a plain numeric `node` route parameter
  resolves the same for both (the provider used to ignore it). Both
  constructors changed.

### Fixed

- **One validator, not two, and the module WITHOUT the duplicate was the
  broken one.** The obvious reading of the duplication was backwards.
- **One owner for the fullwidth key spelling**, with the drift test placed on
  the side that keeps its literals.
- **Two re-resolvers of the site width removed; a third turned out to be dead
  code.**
- Markup removed from translatable strings (SEC-02).

### Changed

- **One owner for the dimension bounds, and site width is unbounded above.**
  The old 2560 cap was a select-list leftover already below a 5K display —
  magnitude is not a safety property, and the floor plus the px/rem allowlist
  are the real guards.
- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.

### Note

- Per-node widths are editor-entered content, so the feature **locks rather
  than deletes** when its toggle is switched off: it disables the toggle while
  data exists, shows the count, and offers an explicit "clear all" confirm
  form. That is the documented exception to rule 27a.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
