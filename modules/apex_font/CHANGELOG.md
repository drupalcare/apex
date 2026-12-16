# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed: 2026-12-15

- **"Preload this font" shows for a global font used for headings.** It
  followed the Heading Font select only, which is empty when the headings use
  a global site font.
- **The heading preview follows the switch.** Turning "Use a global site font
  for headings instead" on or off now shows the font of the select in use;
  before, the card kept the other select's font until a select changed.

### Changed: 2026-12-14

- **Headings can use a global site font.** The Heading Font select still
  lists the 34 heading fonts only. Below it, "Use a global site font for
  headings instead" opens a second select with the 48 global site fonts. The
  choice is stored in `font__heading` as `apex-<id>`, like before; the
  checkbox and the second select store nothing of their own. A font used for
  both the text and the headings loads its file once. The help text names
  global fonts that have no bold face (today only Abel), read from each
  font's `weights` list.
- **The settings preview shows every font.** The preview built its Google
  URL and font family from the display name, so fonts whose name differs
  from their family (Big Shoulders Stencil Display Thin and 10 others) fell
  back to a default font. It now uses each font's `family` and `google_url`.
- **A font's file loads once even when two slots use it, and both slots now
  apply.** Before, a font chosen for two slots (for example global and
  special) attached one library, so only the first slot's variables were
  written. Each slot now writes its own `--apex-font-<slot>` and
  `--apex-font-<slot>-fallback` variables.
- **The 133 per-font stylesheets are gone.** Font settings are written inline
  from the font data, using the new `family` and `fallback` keys that every
  `data/fonts/*/*.yml` file now carries. `family` is checked against the same
  pattern as `label`, and `fallback` against the list of generic families.
  The `.<font-id>` utility classes are still written, one per distinct font.
  The Google font library now holds the font file only.
- **Big Shoulders Stencil Display and Text load in Google mode again.** Their
  `google_url` named the "Big Shoulders Stencil" family, which declares
  neither "Display" nor "Text", so the page requested a family the CSS never
  used. Both URLs now name their own family, which Google still serves with
  the 400, 700 and 800 weights (measured 2026-12-14). Font ids, labels and
  `weights: [700]` are unchanged, so no saved selection is renamed.

### Fixed: 2026-10-19

- **"Load font locally (GDPR)" silently loaded six fonts from Google's CDN.**
  `inter`, `dm-sans`, `source-serif-4`, `noto-serif` (global) and `fraunces`,
  `sora` (heading) shipped no woff2 and no `@font-face` CSS and declared
  `local_available: false`, so `FontAttacher` fell back to
  `fonts.googleapis.com` with the toggle on. Each now ships variable woff2
  files (latin + latin-ext, normal + italic where the family has an italic;
  Sora has none) fetched from Google Fonts, its upstream `OFL.txt` from
  google/fonts, an `@font-face` file in the `source-sans-3` variable pattern,
  and `local_available: true`. All 133 definitions are now self-hostable.
- **Added `EveryFontShipsLocalFilesDriftTest`**: fails when any
  `data/fonts/*/*.yml` lacks `local_available: true`, a woff2 in
  `assets/font-files/<id>/`, its `google-font-<id>.css`, or a file that CSS
  points at.

### Security: 2026-10-11

- **Font definitions are validated at load time.** Five fields are written
  unescaped into generated CSS or attached as a style sheet, so
  `FontDataProvider` now skips any font that fails one, and logs the file and
  field to the new `apex_font` logger channel (once per request while the bad
  file ships): `label` (letters, digits, spaces, hyphens), `letter_spacing`
  (`normal` or `<number>em`), `metric_overrides` (numbers), `generic` (serif,
  sans-serif, monospace, cursive, fantasy, system-ui) and `google_url` (https
  on `fonts.googleapis.com`). All 133 shipped fonts pass.
  `FontLabelAllowlistDriftTest` grades every shipped YAML file and proves
  itself on one planted bad value per field. `FontDataProvider` gained a
  constructor argument: rebuild caches after deploying.

### Removed

- **The duplicate `--apex-font-lh-adjust` default** in `assets/css/base/variables.css`. apex_theme owns the default (`1`); this module still writes the value computed from the font's x-height.

### Changed: 2026-09-28

- **Refreshed 74 self-hosted font bundles to the version
  google-webfonts-helper serves today**, same weights and subsets each
  directory already shipped; filenames carry the new upstream version.
  Total bundle size for those 74 families: 5,809,552 -> 6,561,524 bytes.
  License text was re-fetched for all 74 and found byte-identical
  (LF-normalized) to what was already bundled. No license changed.
- **Converted 9 families to a single variable woff2 per subset/style**
  (weight-range `@font-face`, e.g. `font-weight: 400 800;`), replacing their
  per-weight static files, because the variable file set is smaller than the
  static one for each: `bitter`, `cairo`, `exo-2`, `montserrat`, `nunito`,
  `playfair-display`, `raleway`, `source-sans-3`, `work-sans`. Every other
  `variable: true` family keeps static files because the variable file set
  would be the same size or larger (more subset x style combinations than
  weights).
- **Fixed `variable:` flags to match what Google Fonts ships today**: 15
  flipped `true` -> `false` (`alegreya-sans`, `alegreya-sans-sc`, `anton`,
  `barlow`, `barlow-semi-condensed`, `be-vietnam-pro`, `fira-sans`,
  `hind-siliguri`, `kanit`, `lato`, `mukta`, `poppins`, `prompt`,
  `titillium-web`, `ubuntu`), 1 flipped `false` -> `true`
  (`libre-baskerville`).
- **`source-sans-3`'s `google_url`** named the old "Source Sans Pro" family;
  now names "Source Sans 3".
- **`big-shoulders-stencil-display`/`-text`'s `google_url`** was changed to
  the single "Big Shoulders Stencil" family. That claim that the Display and
  Text families no longer exist upstream was wrong, and the change is
  corrected under 2026-12-14 below. The `weights:` list stays `[700]` until
  the 400 and 800 faces are shipped locally. Flagged for a product decision.
- **Added `FontWeightCoverageDriftTest`**: every weight a `data/fonts/*.yml`
  declares must resolve to a shipped face (exact weight or a covering
  range). It found 18 pre-existing gaps across 12 families
  (`dosis`, `lora`, `merriweather`, `mukta`, `titillium-web`, `amita`,
  `cinzel`, `dancing-script`, `fredoka`, `kalam`, `lobster-two`,
  `yanone-kaffeesatz`) where the yml promised a weight the bundle never
  shipped. None introduced by this batch, all present before it. Each gap
  was closed by bundling the missing weight from google-webfonts-helper at
  the family's current version, verified against Google Fonts' own variant
  list before download.

### Added: 2026-09-27

- **`font__special_local_on`, `font__site_name_local_on` and
  `font__title_local_on`.** Special, site-name and page-title fonts could
  previously only load from Google's CDN; they now offer the same
  self-hosting toggle `font__global_local_on`/`font__heading_local_on`
  already had, through the same `shouldLoadLocally()`/`hasLocalSupport()`
  mechanism. No second implementation. Defaults stay off (unchanged CDN
  behavior). 50 font families gained shipped woff2 + `@font-face` CSS +
  license text so the new toggles have something to serve: 46 SIL OFL-1.1,
  4 Apache-2.0 (`crushed`, `irish-grover`, `redressed`, `slackey`). Custom
  import URLs (`font__import_url_1/2/3`) stay Google-only, since they are
  URLs to Google's style sheet by definition; the form now says so.

_Pre-release alpha. Nine runtime commits landed between the alpha tag and
2026-08-23 without being logged._

### Removed: 2026-09-09

- **Bootstrap, Animate.css, AOS and GLightbox**, and the generic CDN-library
  mechanism they were the only entries in (`CDN_LIBRARIES`,
  `getCdnLibraries()`, `buildCdnLibrary()`, `attachCdnLibraries()`,
  `buildCdnLibraryOptions()` and four option getters). Nothing in the APEX
  suite consumed any of the four, measured 0 files, against a control that
  found 55 using `apex-icon`. Animate.css and AOS duplicated `apex_animation`;
  GLightbox duplicated the `vvjl` module. `https://cdn.jsdelivr.net` is no
  longer contacted at all, and its preconnect hint went with it.
- **Font Awesome 4.7 (local and CDN), 5.9 and 6.7.** The 4.7-from-CDN option
  pointed at `maxcdn.bootstrapcdn.com`, which has not served Font Awesome in
  years. The 1,059 KB 4.7 bundle carried `.eot`/`.svg`/`.ttf`/`.otf` for
  browsers below this project's support floor.

### Added: 2026-09-09

- **Material Symbols**, Google's icon set, in three styles (outlined, rounded,
  sharp) as variable fonts. Available from this module **or** from Google
  Fonts, chosen by `font__material_symbols_local_on`. Only the selected style
  is ever downloaded by a visitor. Licensed Apache 2.0, text shipped beside the
  binaries and pinned in `LICENCE-CHECKSUMS.txt`.
- **A local option for Font Awesome** (`font__awesome_local_on`). 7.0.1, woff2
  only, 240 KB, so a site can use Font Awesome while contacting no
  third-party host.

### Changed: 2026-09-09

- **Font Awesome is CSS-only on both paths.** The 5/6/7 entries previously
  attached `all.min.css` AND `all.min.js`, two complete implementations of the
  same icon set. The local bundle is webfonts + CSS, so the CDN option matches
  it: "local or CDN" only means something if the two behave alike.
- **The `fa7` entry now carries a Subresource Integrity hash.** It had none.
- **Preconnect hints follow the setting.** `getActiveCdnDomains()` previously
  advertised cdnjs whenever Font Awesome was enabled, including when it was
  served locally, and on stale values from removed versions. Both are fixed and
  pinned by mutation-probed tests.

### Added

- **License text for every bundled font.** The module ships 208 third-party
  font binaries (78 families, 6.6 MB) and shipped no license, notice or
  attribution file for any of them. Each family now carries its own upstream
  license: 76 × SIL OFL 1.1, `ubuntu` under UFL 1.0, and Font Awesome 4.7
  under OFL 1.1 + MIT, beside its binaries, indexed in `LICENSES.md` and
  pinned by `BundledFontLicenceDriftTest`. The fonts were always
  GPL-compatible; compatible is not compliant, and both OFL and MIT require
  the text to travel with the files.
- **`assets/font-files/LICENCE-CHECKSUMS.txt`**: a SHA-256 per license file,
  LF-normalized, so that "family X ships X's licence" is an assertion rather
  than a claim. Without it, copying one family's `OFL.txt` over another's
  passed every test while shipping the wrong copyright notice and the wrong
  Reserved Font Name.

### Security

- **Preconnect hints are emitted only for CDN domains actually in use**, rather
  than for every domain the module knows about.

### Fixed

- **The "Title Font" setting restyled the site name, and the page title never
  changed at all.** Both halves were wrong: it altered something it should not
  have, and did nothing to the thing it was named for.
- Markup removed from translatable strings (SEC-02).

### Changed

- Settings reads moved from `theme_get_setting()` to `ThemeSettingsProvider`.
- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.

### Removed

- **Four documents that still described the fixed bug as live.** A document
  that outlives its defect sends the next reader chasing a problem that no
  longer exists.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
