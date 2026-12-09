# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed

- **`region-colors.css` from an older region renderer is rewritten, not served.** The file name is stable and `attach()` regenerated it only when missing, so after a renderer change (the region `color` declaration) the old file stayed whenever the cache-rebuild regeneration did not run for the theme in use. `regenerate()` now stamps `RegionVariableCssRendererInterface::outputFingerprint()` in State (`RegionColorCssService::STAMP_KEY`) and `attach()` regenerates when the stamp differs. **Constructor change: `@state` added as argument 8; rebuild the container on every site.** Pinned by `RegionColorRendererStampTest`.

### Removed

- **`apex_color.fields:defaults` and the two accessors that reached it.** The
  config object shipped fifteen default hex values under the comment *"Every
  attribute must have a default so `apex_page` always emits a complete variable
  set."* None of that held. `ColorOptimizer::collectColors()` decides what reaches
  CSS. It skips an empty value (`:85-87`) and omits a region
  with nothing set (`:95-97`), so it is strictly sparse and no default could
  ever arrive. The key had one reader, `ColorFieldDefinitionProvider::
  getDefaultValues()`, with no runtime caller; the two cross-module consumers
  named in `config-inventory/group-04-color.md` and the Stage 1 record,
  `ColorSchemeRenderer` and `ResponseParser`, no longer exist anywhere in the
  repository. And the hexes contradicted the theme they claimed to seed:
  `apex_theme/css/base/apex-variables-regions.css:80-102` derives thirteen of
  the fifteen from `--r-background` and `--r-text`, which `apex_schemes`'
  `SchemeColorGenerator` owns, so a literal `#f5f5f5` for `form_background`
  would have broken that derivation. Unset means OMIT (rule 34).
  `ColorAttributeProvider::getAllDefaults()` goes with it: it returned fifteen
  empty strings into `drupalSettings.apexColor.defaults`, a key `live-editor.js`
  never read (control: it reads every one of the eight sibling keys).

### Added

- `DefaultsAbsenceDriftTest`: an **inverted** pin, not a deletion. Two unit
  tests used to assert the opposite, that every field has a default and every
  default is valid hex; they passed for months on a value nothing read. The new
  test fails if the YAML block, the schema mapping or either accessor comes
  back. Three tests, each probed RED, each with a control so a bad parse or a
  bad reflection read cannot pass it by returning nothing.


_Pre-release alpha. Eighteen runtime commits landed between the alpha tag and
2026-08-23 without being logged; the notable ones are reconstructed here from
the module's own git history._

### Security

- **Region colors are sanitized on the READ path** (SEC-03), so a value that
  reached storage by any route is cleaned before it becomes CSS.

### Fixed

- **Every color harmony now produces the geometry its label promises.** Some
  did not, so a named harmony returned angles that were not that harmony.
- **The persisted style sheet is addressable under CSS aggregation.** Without
  this the generated file could not be fetched on an aggregating site.
- **One field's label was stated twice in one file, and the copy nobody reads
  was the correct one.**
- Core-first hex validation replaces a hand-rolled regex; PHPStan level 6 is
  clean.

### Changed

- The settings key, the generator's vocabulary, and the generated-asset URL
  each have one owner. Three dead methods and an unearned cache context were
  removed.
- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.

### Changed

- `ColorAttributeProvider::getColorGroups()` now carries each category's legend swatch color instead of dropping it, so `apex_color.fields:category_legend.<key>.color` is the one owner of a value that was previously hardcoded twice over in `apex_color_editor`. The color is validated with `Color::validateHex()` before it leaves the service, because its consumer writes it into an inline `background-color`.
- `hook_page_attachments_alter()` merges its cache metadata into whatever is already on the attachments array rather than replacing it. `apex_color_editor` declares its own metadata on the same array, and an overwriting `applyTo()` dropped whichever module's hook ran first.
- `RegionColorManager` no longer injects the entity type manager or the theme manager, and `RegionColorManagerInterface` is down to one method. See Removed.
- The generated `region-colors.css` is no longer folded into an aggregate: `hook_css_alter()` now pins it with a marker, which excludes it from aggregation and stamps `data-apex-generated="region-colors"` on the rendered `<link>`. This costs one extra HTTP request, and only on sites that have actually saved a region color. With none saved, the style sheet is never generated or registered. It is what makes `apex_color_editor`'s save and wipe work on a production site; see that module's changelog. The other generated APEX style sheets are unaffected and still aggregate.

### Removed

- `RegionColorStateWriterInterface::resetRegion()`, which cleared one region's colors. There is deliberately no per-region reset: reset is whole-site, and `wipeAll()` is it.
- `RegionColorManagerInterface::getActiveRegions()`, a per-region block-storage scan whose only caller was an endpoint no UI reached. It took this service's `entity_type.manager` and `theme.manager` dependencies with it.
- `drupal:block` is no longer declared as a dependency. `getActiveRegions()` was the only thing in the module that touched block storage, and it is gone.
- `RegionColorManagerInterface::getRegionColors()` is no longer public API. Its one remaining caller is `getAllRegionColors()` in the same class, so it is now a private helper. Both deletions follow from `apex_color_editor` dropping the endpoints that were the external callers; see that module's changelog.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
