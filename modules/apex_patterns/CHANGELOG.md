# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Removed

- Six style sets no pattern used: band, flip, icon-grid, quote, split and stat-strip (their `pb-sl-*` stylesheets and libraries). A check of 48 demo sites found no section using them. Closest replacements: parallax "band", grid "flip", the grid family, text "quote" and grid "quotes", the two-col family, and widget "figure". A site that added one of these classes by hand loses those styles.

### Changed

- Pattern styles now load per pattern variant, only on pages that use them. On Drupal 11.5 and later each style file loads after the lower-tier files of its family; on 11.3 and 11.4, which have no library `after` key, they are listed as dependencies instead, so the order is the same and the family's other variants load with it.
- slideshow.index: the play/pause button sits in the number row, before 01 and centered on the numerals, at every width (it floated over the slide). The line above the numbers is gone.
- slideshow.index and slideshow.image hold the slide picture's shape before it loads (`aspect-ratio: auto 4 / 3` and `auto 16 / 9`; a loaded picture keeps its own ratio). The `<img>` carries no width or height, so it was 0px tall until the file arrived: the page jumped, and on phones the play disc sat on the slide text.
- Type comes from APEX variables: 45 display sizes now use apex_theme's new `--apex-display-*` scale, small labels under 14px use `--apex-text-2xs` (14px), and 30 weights use `--apex-font-*` (650 becomes 600, 750 and 760 become 800, 250 becomes 200). Headlines are a little smaller on phones. Hard-coded values 312 to 215 (`scripts/check-tokens.baseline.json`).
- Every apex_widgets paragraph type now has a library pattern: bar chart, before and after, event dates, key figure and timeline join the six earlier widget patterns. Sample timelines and event dates count from today, so they never show a past event as coming up; the days are a machine hint (`days:+30..+32`), never a translated passage. Key figures and before-and-after values are set at the APEX 4xl type size.
- The 3D carousel caption no longer runs into the pause tab on phones under 360px.
- Spacing follows the site's space scale: 44 small gaps and paddings written in px or rem now use `--apex-space-*` (an exact step, or a multiple of `--apex-space-3xs`), and control offsets use the control size `--pb-px44`. Desktop sizes are unchanged; on phones the gaps shrink with the scale. Hard-coded sizes 361 to 312 (`scripts/check-tokens.baseline.json`).
- Each section's details now say how to use it. The pattern book's Details panel shows its Stage and Best for (both were only on the library card). The book and the library also add a "Use as is" note: the section was checked on its stage, and changing its classes, stage or layout can bring problems back. Both pages read the stage from one shared helper (`PatternStageTrait`).
- carousel.shelf hides its dots from 992 to 1439px, where they shared the bottom row with slideshow.image's dots. Its previous and next arrows stay in that row, and swipe still works, so every slide stays reachable.
- Words no longer touch the edge of their coloured box, in left-to-right and right-to-left pages (new edge audit, 9 library groups at 320, 390, 1000 and 1440). Fixed: the image-wide caption on a ground (the ground now keeps side room inside a full-width band), slideshow.live and carousel-3d captions (PB's node-reference card sets `padding: 0 !important` on its header), the monolith headline on phones, the parallax reel title, the gallery sheet caption, the mosaic tile chips, the kinetic link words at 320 (they scale to their row), Product Stage tiles at 320, the help desk support button, and carousel.marquee's names (now 12px clear of the pause key). Right-to-left: top-middle and bottom-middle placements, the overlay title and aurora's button sides and arrow now mirror.
- slideshow.index's play disc sits on the 25% line at every phone width, 320px included (below 352px it shared the center cell with slideshow.hero).
- Controls keep their own place at more widths: slideshow.index's play disc moves to the 25% line from 352px (it shared the center with slideshow.hero at 360), and carousel-3d.hero-poster's pin sits on the stage's 20% line from 992px (it shared the start edge with carousel.marquee at 1000). Event-date day numbers take the APEX 2xl type step. The key figure is centered in its stage.
- Fixed invisible words and icons on landing pages: the paper and light grounds set the region's background role to transparent, so every word or icon drawn in that role (caption bars, arrow discs) vanished. The ground now takes the region's own colour and paints nothing.
- Fixed button-styled links losing their text colour on a ground (simple.brief "Get started" read 1.03:1); muted text raised from 72-80% to 88% of the text colour (4.1:1 to 5.2:1); links on the light ground take a fifth of the heading colour (4.28:1 to 5.2:1).
- Listing sections on phones: filter fields were 224px tall (apex_builder's phone reset is weaker than its desktop flex-basis), leaving an empty band above Apply; they now take their own height. Latest items with a Grid-style view keeps the grid's columns instead of stacking every card in the second column.
- The six widget patterns insert sample content instead of empty widgets; repeated featured items reference different pages; lightbox-gallery is one column on phones (no sideways scroll at 375px).
- Each pattern can name its preferred stage (`stage: {width: open|boxed, ground: light|dark|accent|tint}`, registry 0.4.0). The classes come from one map, `STAGE_CLASSES`, and are added to the section's root when it is inserted or shown in the library; a boxed stage adds `pb-sl-stage--boxed`, which keeps the ground a panel in the column on any page. A pattern with no stage looks exactly as before. The library groups sections by stage and shows a Stage line on each item. New drift check `scripts/check-stage.py`; no update path (saved sections keep their classes).
- Each section lists its `controls` (kind, style, place, how it stays clear of text) and the site types it `serves` (2 to 5 of the 12 APEX site types). The library shows a "Best for" line. New check `scripts/check-controls.py` fails when two sections share one control style or place, or a site type has fewer than eight sections.
- Pattern polish: every section family restyled to its stage; controls given their own place and style; a closed alert no longer leaves an empty band; lightboxes and dialogs are no longer clipped by the full-width ground; the help desk sample fills its topics column.
- The four sections that cannot be inserted in one click yet (icon tabs, sign-up, help desk, video tour) now say why accurately: icon tabs are named "Tab N" by the tabs template, and the help desk's sample topic list is not the styled menu rail. They stay unoffered until the owner decides on the webform, block and video they need.
- New browser audits for the release gate: `scripts/pattern-fit-audit.js` (clipped and overflowing text), `scripts/pattern-control-audit.js` (44 px controls, 12 px from text), `scripts/pattern-space-audit.js` (empty bands). See README, "Pattern checks".
- A pattern that names a module in `requires.modules` is left out of the library and the pattern book until that module is enabled (insert already left it out). The price tiers pattern now requires apex_widgets, so apex_patterns alone never lists it.
- The pattern book uses the APEX parent's standalone-page services and head
  template instead of apex_blueprint's deprecated ones, and finds its own
  style sheet with `ExtensionPathResolver` (no internal extension list).

_Pre-release alpha. Phase 1 of the patterns module._

### Changed (final review A)

- The library routes need their own permission, `view apex pattern library` (with `view media`), instead of
  `view apex patterns`. A site can make the library public without opening `/apex/patterns`, which lists its
  modules. The help text names both permissions.

### Fixed (final review A and B)

- The library index counts are plural-aware ("1 item", "@count items") through `{% trans %}…{% plural %}`.
- Item names are h3 under a region band's h2 (`heading_level`, set by `PatternLibraryBuilder::group()` from the same
  `?region=` that draws the band), h2 otherwise. One item template; the level is a theme variable.
- Unavailable items and sample captions no longer use `opacity`: their text is solid, in the region's own color, and
  an unavailable item has a dashed inline-start border beside its "Not available on this site" note.
- The width bar shows "Scaled to N%. Choose Full page to read at normal size." next to the frame when the frame is
  scaled below 50%, and hides it otherwise.
- A sample builder that throws anything other than `\InvalidArgumentException` is logged to the new `apex_patterns`
  logger channel and the item shows "The sample could not be built on this site." instead of the page failing.
  (An exception thrown later, while the sample's render array is rendered, is not caught here.)
- `drupal:media` is declared as a dependency: the library routes require `view media`.

### Added (light/dark band labels and contrast ratios)

- The region switcher link and the band heading name the tone of the active scheme's region ("Footer Container ·
  dark"). Rule (`RegionBandResolver::tone()`): a region is light when its background has at least as much contrast
  against `#000000` as against `#ffffff`, otherwise dark. Colors come from `apex_schemes.active_scheme_colors`, the
  ratio from `apex_color.utility`; with either missing, a signature scheme, or a non-hex background, no label shows.
- Foundations: a "Contrast pairs" family (`source: contrast`, no token list). For the region in view (`?region`,
  default `content`) it prints each pair of `SchemeColorGeneratorInterface::contrastPairs()` with both field ids, both
  hexes, the measured ratio (2 decimals, rounded down), the minimum, a text Pass/Fail and a specimen. `ContrastPairsBuilder`.
- `apex_schemes` and `apex_color` stay optional: the three services are injected with `@?`.
- The scheme's cacheability is applied to the contrast sample and to the group pages (`url.query_args:region` kept).
- Unit test `RegionToneAndContrastTest` (written, not run).

### Added (preview widths on the library group page)

- A width bar above a group page's items: "Full page" (default) and one button per
  `PatternLibraryController::PREVIEW_WIDTHS` (390, 768, 1440), each a `<button aria-pressed>`. The widths are set
  once, in that constant, and reach `js/patterns-preview.js` through `drupalSettings.apexPatterns.preview`.
- A width shows the preview route (same `?region=`) in an `<iframe loading="lazy">` with a translated title, as wide
  as the width in CSS pixels; when wider than the page it is scaled with a transform, so media queries still see the
  real width. Its height follows the framed document through a same-origin ResizeObserver. The choice is kept in
  `sessionStorage` when available. Library `apex_patterns/preview`, attached on group pages only.
- The group template wraps the items in `.apex-patterns-library__stage` (`data-apex-patterns-stage` on the group
  page only). Without JavaScript nothing changes.

### Added (bare preview page for the width frames)

- Route `apex_patterns.library.preview` (`/apex/patterns/library/{group}/preview`): the group page with the same
  permissions, group pattern, APEX-theme 404 and `?region=` handling (`PatternLibraryController::preview()` shares
  one builder with `group()`), but no switcher and no back link. Cache metadata is the group page's, including
  `url.query_args:region`.
- Bare chrome: `ApexPatternsHooks` adds the `page__apex_patterns_preview` suggestion on that route only, rendered by
  `templates/page--apex-patterns-preview.html.twig` (the theme's `.apex-page` wrapper classes and `page.content`
  only), and a `preprocess_html` hook unsets `toolbar`, `navigation` and `top_bar` from `page_top` (an `OrderAfter` page_top hook
  does not get behind navigation's `Order::Last`).
  The hooks class now takes `RouteMatchInterface` in its constructor, and a new theme hook is registered: rebuild the
  container and clear caches after update.

### Added (region bands on the library pages)

- `?region=<machine>` on a library group page shows its items inside that region's own wrapper classes (read from
  `RegionsProviderInterface::getRegionWrapperClasses()`, never copied). Offered by `apex_patterns.region_band_resolver`
  (`RegionBandResolver::REGIONS` plus the first `bottom_*` region); an unknown value is a 404. A `<nav>` of links
  switches regions. The `url.query_args:region` cache context is added.
- Theme hook `apex_patterns_region_band`. `PatternLibraryController` takes the resolver as its last constructor
  argument: rebuild the container after update.

### Added (Foundations group of the library page)

- `foundations` section in `data/patterns.json` (13 token families) and `apex_patterns.foundation_sample_builder`
  (`FoundationSampleBuilderInterface`). Color roles come from `RegionsProviderInterface`, the scheme palette from
  `PaletteRole`, type, line height and space from the `FluidScaleCalculatorInterface` constants; the CSS-only families
  (layout spacing, radius, shadow, border, focus, z-index, widths, font weight) are listed once in the registry.
- `FoundationTokensDriftTest` holds those lists against the base theme CSS, both ways.
- Theme hook `apex_patterns_foundation`; `PatternRegistryInterface::foundations()` / `foundation()`.
  `PatternLibraryBuilder` takes the builder as its last constructor argument: rebuild the container after update.
- Library `apex_patterns/foundations` (`js/patterns-foundations.js`), attached by the builder: each token row shows the
  value the active theme resolves, plus the computed size for fluid lengths and the hex form of `rgb()` colors;
  "not set" when empty. Recomputed on resize, once per animation frame.
- The `--apex-space-xs-m` token is declared in the theme CSS but not in the calculator's pair constants; the registry
  carries it as `extra` until the owner adds it to the constants.

### Added (component samples for the library page)

- `apex_patterns.component_sample_builder` (`ComponentSampleBuilderInterface`): real samples for the 47 bundle, element
  and tag components. Bundle samples go through the sample tree builder (unsaved paragraphs); tag samples are
  `html_tag` markup with sample words; element samples are render arrays of that `#type`, never a real form. Each wears
  the family global class (plus a modifier for a three-part id) and is followed by up to six variant samples with a
  caption. `pbp.empty-state` (view) and `pbp.pager` (needs a real pager query) keep the "Sample coming" card.
  `PatternLibraryBuilder` takes the new service as its last constructor argument: rebuild the container after update.

### Added (samples for block, SDC, layout, region and field components)

- `ComponentSampleBuilder` now builds the remaining sources: real block plugins (a bare menu block uses the `main`
  menu; a block the viewer may not see, or one that builds nothing, keeps "Sample coming"), single directory components
  with props from their own schema (back to top, preloader; the frame contains their fixed positioning), core layouts
  with one sample paragraph per region, a note for a region (no standalone render), the sample person picture for the
  avatar, and the element pager. `view` and `oembed` field components stay "Sample coming" (they need a site's view
  display or a remote video URL).
- New `ComponentSampleBuilderInterface::availability()`: the library marks a component unavailable when its module or
  its plugin is missing. The builder takes eight more constructor arguments: rebuild the container after update.

### Added (sample pictures)

- `images/samples/`: six drawn placeholder pictures (9-14 KB each, GPL), one per entry of `images` in
  `data/samples.json`, written by `scripts/generate-sample-images.php`. `apex_patterns.install` copies them into
  `public://apex-patterns/samples/` as permanent files used by this module on install and deletes them on uninstall.
  A site may overwrite the installed copies with its own photos under the same names.

### Added (library page, first version)

- Routes `apex_patterns.library` (`/apex/patterns/library`, the group index) and `apex_patterns.library.group`
  (`/apex/patterns/library/{group}`). Permission `view apex patterns` AND `view media` (sample images are media); a
  404 under a non-APEX theme and for an unknown group.
- `apex_patterns.library_builder` (`PatternLibraryBuilderInterface`) and `PatternLibraryController`: sections render
  from the sample tree builder in the site's own theme; an unavailable section is grayed with the modules to enable;
  components show a "Sample coming" placeholder. Templates `apex-patterns-library` and `apex-patterns-library-item`;
  `css/patterns-library.css` styles the frame only. Cache: registry, availability, `node_list`, theme settings tags;
  contexts theme, user.permissions, languages:language_interface.

### Added (sample builder for the library page)

- `apex_patterns.sample_content` (`SampleContentInterface`): sample words from `data/samples.json` in the visitor's
  language (through the generated `SampleStrings`, service `apex_patterns.sample_strings`), and the installed sample
  images in `public://apex-patterns/samples/`. It never writes a file.
- `apex_patterns.sample_tree_builder` (`SampleTreeBuilderInterface`): a registry pattern becomes an UNSAVED paragraph
  tree filled with samples. It never writes the 16 global style fields; the pattern's registry classes go into
  `pb_display_css_classes` on the root. Every paragraph gets a temporary negative id from the one page-wide
  `apex_patterns.sample_id_sequence` and `enforceIsNew(TRUE)`, so Paragraphs Bundles DOM ids are unique on a page.
  Node references use the newest published node the viewer may see; views and webform references stay empty.
  Samples must not be render-cached per pattern, lazy-built or placeholdered (a cached copy would replay its ids).
- `SampleSaveGuardHooks`: a paragraph with a negative id is never saved (presave throws).
- `unprinted_fields` in `data/samples.json` (+ schema), keyed `bundle.field`: fields the template never prints.
- `SampleTreeBuilderKernelTest` over every available pattern; `SampleStyleFieldsDriftTest` keeps the builder's
  style-field list equal to `NoGlobalStyleFieldTest`'s.

### Added (library data model, registry 0.3.0)

- `library.groups` (nine groups, ids fixed) and `components[]` in `data/patterns.json`, with schema, for the library
  page. A component uses the id grammar `pbp.<family>.<variant>` (or `pbp.<family>`), a required `source`
  (`bundle`, `element` or `block`) and the matching key. Families may carry `parts[]` and `states[]`. Three fixture
  components (`pbp.button.primary`, `pbp.breadcrumb`, `pbp.field.text`) and their families (button, breadcrumb, field)
  prove the shape; the full list follows. New entries have status `idea`.
- `PatternRegistryInterface::libraryGroups()`, `components()` and `component()`. A registry file without `library`
  or `components` now fails loudly.
- `data/samples.json` and `samples.schema.json`: neutral sample words per content kind and a list of image names (the
  files come later). `scripts/generate-sample-strings.php` writes `SampleStrings`; `SampleStringsDriftTest` guards it.
- `NoGlobalStyleFieldTest`: no tree sets one of the 16 global style fields.

### Added (APEX chrome and remaining components, registry 0.3.0)

- Optional component keys `module`, `classes` and `requires` in `data/patterns.schema.json`: chrome keeps the real root
  class(es) its own module or theme prints (never an invented `pb-sl-` class); `requires` names modules the item needs.
  `PatternRegistryDataTest` refuses `classes` without `module` (planted case, proved red).
- 24 new components (72 in all) and 21 new families: chrome 14 (header, main and dropdown navigation, off-canvas menu,
  search and login overlays, footer, copyright line, social row, back to top, skip link, cookie banner, toast, preloader),
  actions 1 (share), media 4 (two videos, avatar, logo strip), data and forms 2 (filter bar, empty state), page layout 3.
  Idea-only, no renderer found: cookie banner, both videos, avatar, logo strip, filter bar, empty state, listing layout.

### Added (library component list, registry 0.3.0)

- 48 components (45 new beside the three fixtures) in `data/patterns.json`, status `idea`, each with the renderer it
  names checked against code: chrome 6, text 12, actions 7, media 3, cards 8 (incl. 4 existing card sections),
  data and forms 15, page layout 1. 28 new families (`pb-sl-<family>`); the `card` family gains `parts`.
- Every pattern and component is listed in exactly one library group (sections 52, cards 4 patterns + 4 components).
  `PatternRegistryDataTest` refuses an id in two groups and an id in none.
- Foundations stay empty: the schema has no place for tokens.
- Later added by the chrome step above: APEX-module chrome with its own root class, and `requires` for items whose
  module may be absent. Still no renderer in code: cookie banner, logo strip, price, both videos, avatar, filter
  bar, empty state, listing layout.

### Changed (library review fixes, registry 0.3.0)

- `element` now means a Drupal render element `#type` only. The `source` list gains `tag`, `region`, `layout`, `view`,
  `field` and `component`, each with one key of the same name (`tag: h2`, `region: header`, `layout: apex_2col`,
  `view: view`, `field: oembed`, `component: apex_back_to_top:button`). 26 components moved to their real source.
  The schema now states the source/key rule (`oneOf`) and `classes` requires `module` (`if`/`then`).
- Chrome families (15, including `layout`) are `external: true` and their `global_class` is the module's real root
  class, equal to `classes[0]` of their components. Other families keep `pb-sl-<family>`. `parts` may extend an
  external class. `PatternRegistryDataTest` enforces both, and refuses a pattern in an external family.
- Removed `preset` from three shapes, since a preset sets global style fields: `pbs.circle`
  (`pb_display_border_radius` = `pb__circle`), `pbs.bordered` (`pb_display_border` = `pb__border_3px`),
  `pbs.squircle` (`pb_display_border_radius` = `pb__round_xlarge`). The look stays on the `pb-sl-shape--*` class.
  `NoGlobalStyleFieldTest` now walks shape presets too.
- New top-level `labels` map (slug to readable name) for every component variant and state word; the data test refuses
  a word without a label and a label no component uses. The labels are translatable (`TranslatableFields`).
- `PatternRegistry::libraryGroups()` is memoised like `components()`.

### Changed (library data model)

- Registry version 0.2.0 to 0.3.0.
- Removed the global style fields from five trees, so the look must move to the family CSS. Removed keys and values:
  - `pbp.alert.countdown`: `pb_display_padding` = `pb__padding_large`.
  - `pbp.hero.left-panel`: `pb_display_width` = `pb__pmw_600`.
  - `pbp.hero.caption`: `pb_display_width` = `pb__pmw_500`.
  - `pbp.image-overlay.single`: `pb_display_bg` = `#000000`, `pb_display_bg_opacity` = `80`, `pb_display_text` = `#FFFFFF`.
  - `pbp.image-background.cta`: `pb_display_padding` = `pb__padding_large`, `pb_display_bg` = `#ffffff`,
    `pb_display_bg_opacity` = `82`.
- The Apex patterns page lists every family, so the three new families appear as empty sections until their
  components are shown there.

### Changed (Apex patterns page)

- **`/apex/patterns` is now a standalone document built like
  `/apex/blueprint`**, through apex_blueprint's shared code (new dependency:
  `apex:apex_blueprint`): same rendering path, head partial, palette, hero,
  chips and footer. Titled "Apex patterns" with one description line, a
  family jump list and 56 compact cards (wireframe, name, one line, required
  modules, availability; use/avoid/accessibility/classes in one closed
  *Details* block). The paragraph tree and "assumes/guarantees" no longer
  appear on the page (they stay in `data/patterns.json`). Full SEO as the
  blueprint page (title, description, robots, canonical, Open Graph, JSON-LD
  `CollectionPage` + `ItemList` of the families); no JavaScript.
- Under a non-APEX theme the page is now a 404 (it was an unstyled 200),
  like the blueprint page. The wireframe colors are mapped to the blueprint
  palette so they read in dark and light schemes.
- User-facing name "Ready-made sections" is now "Apex patterns" (route title,
  permission, help, feature label, description).
- `BlueprintLookDriftTest` pins the `bp-*` classes the page borrows.

### Added

- **The registry of ready-made sections** (`data/patterns.json`, 56 sections in
  19 families, plus 15 grid shapes), copied from the APEX pattern registry
  with its product keys only, and `data/patterns.schema.json` to check it.
  `PatternRegistry` reads it, caches it by the file's modification time and
  fails loudly when it is missing or broken.
- **`/apex/patterns`**, behind the new `view apex patterns` permission
  (granted to nobody by default): every section by family, with a wireframe
  drawn from its own tree (`WireframeBuilder`), its guidance, its classes, what
  its style assumes and guarantees, its paragraph tree, and whether this site
  can use it.
- **Availability** (`PatternAvailability`): a section is available when every
  paragraph type in its tree exists on the site. The module that ships each
  paragraph type is read from the Paragraphs Bundles files on disk
  (`BundleModuleResolver`), not from a copied list.
- **Translatable words**: the registry's names, summaries and notes reach `t()`
  through the generated `PatternStrings`, so translation extraction can see
  them (`scripts/generate-pattern-strings.php`; `PatternStringsDriftTest`).
- Tests: registry data and schema, translation drift, availability, wireframe
  vocabulary against the style sheet, and the page's access and content.

### Changed (review round)

- The book style sheet is attached only under an APEX theme (negative-control
  test under Stark); the page adds the `theme` cache context.
- Project-internal text was removed from the shipped registry (release-gate
  records, maintainer quotes, test-site and site names, authoring-tool paths);
  `ShippedTextTest` keeps it out. The README no longer suggests granting the
  page to anonymous visitors (it lists enabled modules).
- Specification controls name their card, family sections are no longer
  landmarks, counts use plural forms, the registry cache key includes the file
  size, and the module resolver scans every module.
- Transitional drift tests against the project's registry and pattern-book
  generator (`SourceRegistryDriftTest`, `WireframeRulesDriftTest`), removed in
  Phase 3.

### Notes

- The pattern style sheets (`pb-sl-*`) are not part of this release; they move
  in the next phase.
