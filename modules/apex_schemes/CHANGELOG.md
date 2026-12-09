# Changelog

All notable changes to this project will be documented in this file.


## [Unreleased]

### Added

- "Check the active scheme" page (`/apex-schemes/check`, permission "administer color schemes", linked from the color
  scheme list). It renders a sample (text, a link, a button, a menu link with an icon) in every region the active scheme
  styles, read from the scheme's own CSS, and checks each control in its hover and focus state with `js/hover-check.js`:
  text 4.5:1 (large text 3:1), icons 3:1. Runs in the site's front-end theme so the theme's own hover rules are used.

### Changed

- Scheme contrast checks now cover the hover states: button text on the hovered button background and menu text on the
  hovered menu background (4.5:1) in the scheme rule check, and link, button and menu hover pairs in the AI scheme
  check, whose button label limit is raised from 3:1 to 4.5:1 to match. A hovered header button that showed navy on
  navy (1:1) on 2026-10-24 passed both checks before this.

## Unreleased

### Added: contrast pairs and the active scheme's colors, server-side

- **`SchemeColorGeneratorInterface::contrastPairs()`** returns the WCAG
  text-on-ground pairs the generator corrects to, so callers stop keeping
  their own copy (`SchemeFullGridIntegrationTest` now reads it).
- **`ActiveSchemeColorsResolverInterface::resolve()`**
  (`apex_schemes.active_scheme_colors`) returns the negotiated scheme's region
  colors with cacheability: generated for predefined schemes
  (`PredefinedSchemeColorsInterface`), stored for custom ones, NULL for
  signature schemes, whose colors exist only in their style sheet.

### Fixed: `administer color scheme rules` could not create a rule

- **`ColorSchemeRuleAccessControlHandler::checkCreateAccess()` now also
  allows `administer color scheme rules`.** `checkAccess()` already gave that
  permission view, update and delete, and core's default is that an entity
  type's admin permission grants every operation
  (`EntityAccessControlHandler::checkAccess()`), but create access required
  `create color scheme rules` alone. It is one
  `AccessResult::allowedIfHasPermissions()` call with both permissions, so a
  refusal names both (an `orIf()` of two neutral results keeps one reason,
  `AccessResult.php:333-338`). `ColorSchemeRuleCreateAccessTest` pins who may
  create and what the refusal says.

### Removed: the unreachable rule enable/disable operation

- **The route `apex_schemes.ajax_operation`, its controller
  `ColorSchemeRuleController`, the `admin-operations` library and
  `js/admin-operations.js` are deleted.** Nothing could reach them: core
  offers Enable/Disable operations only for an entity that declares
  `enable`/`disable` link templates
  (`ConfigEntityListBuilder::getDefaultOperations()`), `ColorSchemeRule`
  declares neither, and nothing attached the library. A rule is still turned
  on and off with the "Enabled" checkbox on its edit form, which is now the
  only admin-UI writer of its status (the apex_ai_bridge `ToggleSchemeRule`
  tool also sets it); `ColorSchemeRuleAdminTest` pins that, and that a POST
  to the old path is a 404. The `edit color scheme rules` permission and
  `apex_schemes.access_check` are unchanged; the rule collection, add, edit
  and delete routes still use them.

### Fixed: style sheets from an older region renderer were still served

- **A predefined scheme's file name now carries the region renderer's
  output fingerprint** (`RegionVariableCssRendererInterface::outputFingerprint()`,
  a hash of the renderer's own output for a probe of every region), so any
  change to that output renames the file and the old one is never reused. It
  used to hash only the template and engine data, so files written before the
  region `color: var(--r-text)` change kept being served. The name also
  carries a hash of the whole engine's output for one reference scheme (the
  first shipped template) at the same mode and ground set, so a change to any
  engine code renames it too (~35 ms per mode/ground pair, once per request,
  only when library discovery is rebuilt; never per page view). Old files are left
  for cached pages and deleted by `SchemeFileGarbageCollector` after the
  threshold.
- **A custom scheme's style sheet is rewritten whenever it is asked for**
  (library rebuild, cron), not only when missing. The write is a no-op when
  the bytes match. Pinned by `SchemeGeneratorFingerprintTest`.

### Added: Selectify's widgets follow the region they sit in

- **Every GENERATED scheme now writes Selectify's 25 color variables into its
  own style sheet**. The predefined templates and the custom schemes a site
  builder creates alike, through `apex_schemes.selectify_bridge_css`, and only
  when `selectify` is installed. A site without it gets byte-identical output
  to before. The check runs at GENERATION time, where the style sheet is built;
  there is no save hook and nothing is decided at page load.

- **The site owner's Selectify accent wins, and that is the main gate.**
  Selectify's settings form offers a front-end accent palette. If the owner has
  chosen one, APEX emits nothing and their choice stands. Overriding it would
  make another module's setting inert, which is this project's most expensive
  defect class. The block appears only when Selectify itself would paint no
  accent, mirroring its gate verbatim from `SelectifyHooks.php:221`:
  `!empty($accent) && $accent !== 'none' && $accent_color_mode !== 'none'`.

  **Both keys are checked, not just the radio.** `accent_color` and
  `accent_color_mode` are independently settable to `none`, and testing only
  the mode would leave a state where Selectify paints nothing, APEX defers to a
  choice nobody made, and the widget falls back to raw browser chrome. An unset
  mode reads as `light`, matching Selectify's own `?: 'light'` fallback.

  ⚠ **Consequence:** Selectify ships `accent_color_mode: light`, so on a site
  that never touches that radio this block is silent by design. APEX colors
  those widgets only once the owner selects "None".

- **Every gradient is almost flat, and that is the design.** These controls
  are 50-70px tall, so a gradient across one is a trick on the eye. It
  suggests a curved surface. It is not a place to show a color transition and
  there is no room to show one: move the color far between the stops and it
  reads as a smear. Each gradient now travels about three percentage points
  from first stop to last, where the first version traveled up to **28**
  (`--selectify-checkbox-checked-bg`, 30% to 58% text) and the plain select
  surface traveled 18.

  **The states still look different**, which is the half a naive reading would
  break: checked and disabled keep a plainly distinct overall tone, because
  the subtlety applies to travel *within* one gradient, never to the distance
  between one state and another. `SelectifyBridgeGradientSubtletyTest` pins
  both halves, and each was proved able to fail. Restoring the old 82% stop
  goes red naming an 18-point travel, and flattening the checked box goes red
  saying the state is no longer visible. Every value is a `var()` over the three region variables the
  scheme has already resolved (`--r-text`, `--r-background`, `--r-border`), so
  a `<select>` in a dark footer reads that footer's ground while one in light
  content reads its own. Nothing is hardcoded. The gradient grammar (the
  angles, the stop positions, the radial origin) is carried from the
  maintainer's Solo schemes unchanged; only where the colors come from is
  new, because a dynamic scheme has no hand to write the hex.

- **The block is deliberately un-layered, and that is the design rather than
  an omission.** Selectify ships no `@layer`, and un-layered CSS beats layered
  CSS at any specificity because the cascade comparison stops at layer rank and
  never reaches the selector. Written into `@layer apex.components` it would
  have been dead CSS that nothing reports. The same defect that left
  `apex_form`'s four `--apex-msg-*` pickers inert. The selector leads with
  `body` to reach (0,3,1), because Selectify's own accent style sheets set these
  same variables at `body .selectify-select`, which is (0,2,1).

- **The error trio takes `--apex-form-error-color`**, not a mix of the three
  drivers. Red is not derivable from text, background and border, and mixing
  them would produce a color that is not red on the one control where being
  red is the entire point.

- **Signature and predefined schemes are untouched, on purpose.** A signature
  scheme is a finished style sheet that already carries its own hand-picked
  Selectify block, so a single shipped file would have overwritten that intent.
  The block travels with each dynamic scheme's file and is swept with it when
  the scheme is deleted.

  ⚠ **Consequence worth knowing:** a dynamic scheme created *before* `selectify`
  was installed does not carry the block until its style sheet is regenerated.
  `drush apex:schemes:regenerate` (alias `asr`) does that.

### Added: signature schemes, the designs the engine cannot derive

- **Sixteen hand-authored style sheets now ship with the module**, at
  `signature_schemes/<solo-category>/<id>.{css,yml}`, offered through
  `apex_schemes.signature_scheme_provider` on the same
  `apex_schemes.scheme_provider` tag every other provider uses. Tagging one
  more service was the whole integration: the picker, the negotiator, the
  conditional rules and `libraryInfoBuild()` all read the registry and needed
  no edit to see them.

  **Why they are not templates.** The engine reproduces a palette faithfully
  and an art direction only approximately: where a gradient runs, which
  corner it starts from, which single band carries the accent. Those
  decisions cannot be derived from five seed colors, so these files carry
  them verbatim.

- **Page mode and Region backgrounds switch off while a signature scheme is
  active, and the stored answers are kept.** Both controls describe how the
  engine renders five colors; neither touches a finished style sheet. They
  are disabled server-side rather than with `#states`, because `#states` is
  client-side only and the inputs would still POST. Drupal restores a
  disabled element's `#default_value` on submit, so both settings pause and
  come back intact when a generated scheme is chosen again, and nothing is
  reset and nothing is lost.

- **A region's own color or background still wins.** These files sit in
  `@layer apex.schemes` (5) and paint their fades through
  `--r-bg-<region>-image`, the same channel `apex_region_backgrounds`
  writes, so `apex.region-colors` (6) and `apex.region-backgrounds` (8)
  outrank them by plain cascade, with no precedence code anywhere.

- **Every color is fitted to WCAG AA against the background the file
  actually paints**: 4.5:1 for text and links, 3:1 for headings as large
  text. A color that falls short is moved along its own hue until it
  clears, never swapped for another role's color, which collapsed links
  into the body text when it was tried. Each adjustment is recorded in the
  file it was made in.

- **Selectors come from `apex.regions.yml`, not from region ids**, and
  `SignatureSchemeSelectorDriftTest` fails by name on any selector APEX does
  not render. The failure mode these files are most exposed to, because CSS
  never complains about a selector that matches nothing.

### Removed: the pre-v3 scheme pipeline, which had stopped answering

- **`ColorSchemeLoader` + `ColorSchemeRenderer` (and both interfaces) are
  gone**, with the two services and the container aliases behind them. The
  loader read predefined schemes from `<module>/color_schemes/<category>/`,
  a directory that no longer exists. Predefined schemes have been v3
  templates under `scheme_templates/` for some time, so `getScheme()`
  returned NULL for every id, and `getActiveScheme()` therefore rejected the
  very scheme the site owner had chosen. The renderer sat on top of it:
  `generateSchemeCss()` first tried `css/predefined/` (also gone) and then
  asked the loader, so it returned an empty string on every call, including
  the ~500 lines that dispatched a Solo-era `base` / `elements` /
  `dark_sections` / `social_icons` / `selectify` / `pager` schema no
  surviving template can produce. Two of those methods interpolated config
  values into CSS **without** the sanitizer every other method in the class
  used. Dead today, a live injection the day anyone revived them.
- **`ColorSchemeNegotiator::evaluateRules()` and `::getActiveScheme()`** went
  with it. `negotiate()` had already replaced both. It walks the same rules
  and returns a `ColorSchemeNegotiationResult` carrying cache metadata, and
  the old pair's only remaining fallback was the broken loader. Nothing
  outside the tests called either.
- **`ColorSchemeRuleForm` no longer injects the renderer.** Saving a rule
  called `generateSchemeCss()` "to generate CSS for the selected scheme";
  that call had been a no-op returning a discarded empty string. Predefined
  scheme CSS is written by `YamlColorSchemeProvider` through the engine, and
  custom scheme CSS by `CustomSchemeCssGenerator`. Neither is triggered by
  saving a rule.
- **The `apex:schemes:*` Drush commands now read the registry** rather than
  the loader, so `getCategories()` / the scheme catalog return the schemes
  that actually exist instead of empty arrays.
- **`drupal:block` dropped from `dependencies:`.** It was there for the
  `current_theme` visibility condition, which core moved to `system`; nothing
  in the module touches the block module.

> The five changes below under **The scheme-creation contract** are one piece
> of work, finished 2026-08-10 against
> `docs/color-scheme-system/scheme-creation-contract.html`. Read that page
> first: it is the authority, and each item here says which part of it applies.

### The scheme-creation contract

- **`Saturated`: a fourth background treatment**, at C 0.030, computed by
  the same code as `tinted` at the same hue with the same pinned canvas and
  the same paper reading column.
  `tinted` is a *detection threshold* by design: C 0.008, the least color
  that registers, so the only way to get a frame that read as a color was
  `random`, which gives up the ground lock entirely. Now there is a step for
  it that stays locked.
- **`Random`: a background treatment that follows none of the figures**, and
  the control that can hold it. The create form's `Neutral backgrounds`
  checkbox is a **Neutral / Tinted / Saturated / Random** select, shared by
  both generation methods. Random binds the backgrounds to no published
  figure and leaves how much color reaches the ground to the method that
  generated the scheme; page mode still decides which band every region sits
  in, and every foreground still clears WCAG AA.
- **The two pages ask the same question.** Theme settings lost "The scheme's
  own", the fourth option that let a template answer the background question
  instead of the dropdown, and which was the *default*, so out of the box no
  predefined scheme obeyed either dropdown. Picking a predefined scheme and
  typing five colors into the engine form are the same act; the only
  difference is who supplies the colors.
- **Six templates gave up ~326 hand-pinned region values**, and the pin
  mechanism went with them: `curator.regions`, `curator.ground_set`, the
  gradient object, and the per-shape background rules are all rejected now
  rather than ignored. A background has one source. The cost is named in each
  of the six files: they stop reproducing their Solo and hand-made originals
  exactly.
- **The two neutral seeds became the ink**: `ink_light` / `ink_dark`, and a
  job to go with the name. A region in the light band takes its body text from
  `ink_dark`, one in the dark band from `ink_light`; the ink contributes hue
  and chroma and the engine solves the lightness against that region's own
  ground. Body text used to be the *background's* hue, which left two of the
  five seeds changing nothing anyone could point at.
- **Color harmony shows the four colors it derived**, in the same five
  fields the engine method uses, editable before saving. Harmony's job is
  choosing five colors from one; after that it *is* the engine method.

### Added

- **`GroundSetProvider`: one source for all 32 region backgrounds and their
  borders**, for every scheme-creation path. `neutral` is served verbatim
  from the published reference in `data/ground-reference.json`; `tinted` is
  computed from the scheme's own primary hue, because there is one tinted
  ground set per hue and no file can enumerate them. Borders travel with the
  grounds because a border is not a free choice: it is the surface's own hue
  and chroma with the lightness solved to 1.40:1. `GroundSetReferenceTest`
  replays all 20 published figures: the 3 neutral ones byte-exact, the 17
  tinted ones within one 1/255 step per channel.
- **A "Region backgrounds" select and a page-mode select beside Generation
  Method**, shared by both generation methods. They used to live inside the
  engine panel, so only one method could answer them.
- **`GroundSet::Random`**: the answer a checkbox could not hold. It binds
  the backgrounds to no published figure and leaves how much color reaches
  the ground to the method that generated the scheme: the OKLCH ramps for the
  APEX engine, the model's own answer for AI. It loosens the color only —
  page mode still decides which band every region sits in, and every
  foreground is still solved against the ground it lands on.
- **`schemes__ground_set` theme setting**, applying the same treatment to
  whichever predefined scheme is active. It asks exactly the question the
  create form asks and offers exactly the same four answers: there is no
  "leave each template's own grounds alone", because a predefined scheme is
  five curated colors and nothing else. The shipping default is `neutral`.
- **`OklchConverter::maxChroma()`**: the largest chroma sRGB holds at a
  given lightness and hue. `oklchToHex()` clamps each channel independently,
  so an out-of-gamut request silently returns a color with a *different
  hue*; anything asking for an absolute chroma must ask this first.
- **`ExportedSchemeCssMatrixTest`**: the first test that opens the generated
  style sheet. It drives all three creation paths across the whole matrix (3
  page modes x 4 background treatments), reads the file back off disk, and
  compares its 32 region backgrounds against what `GroundSetProvider` says
  the chosen pair means; it also checks the filename carries the mode, the
  treatment and, on the predefined path, the input fingerprint, that the
  canvas and the six reading regions stay paper, and that text, heading,
  link and button_text clear WCAG AA against the ground each lands on. That
  last check had never run against real grounds: the older grid test uses an
  empty ground provider.

### Changed

- **The model no longer gets a vote on the page mode.** The AI reply carries
  a `mode` of its own (the prompt asks for it), and the parser was building
  the scheme from *that* instead of from the Page mode dropdown. The entity's
  `scheme_mode`, and therefore the generated filename, came from the dropdown
  regardless, so a model answering `dark` under a `light` dropdown produced a
  file named light carrying dark grounds, and a page that looked like a dark
  scheme somebody had chosen. `SchemeResponseParserInterface::parse()` now
  takes the editor's `SchemeMode` as a **required** third argument, not
  defaulted, because a default is how the editor's answer got lost the first
  time. The reply's own `mode` key is still required for shape (it is what
  tells a five-color intent apart from a model that sent 32 finished
  regions) and its value is ignored, so a model's typo no longer costs a
  generation.
- **A region carries one background, and the cascade copies one field.** The
  content-band cascade used to copy `background_outer` and the two `*_image`
  twins from `main_container` as well, so the bands could read as a curator's
  gradient outer shell. `curator.regions` is rejected now, so nothing has
  produced any of those three fields since. The branch read keys that cannot
  exist and wrote a `background_outer` that was a byte-for-byte copy of
  `background`. Under `random`, the one treatment that leaves the bands
  unpinned and therefore reaches this code, which put a sixteenth key on
  thirteen regions, which `apex_schemes.region_colors` has no schema for, and
  overrode the `--r-background-outer` **apex_theme derives itself** in Duo,
  flattening Duo's inset frame on those bands.
- **Every creation path now ends at the engine.** The color-harmony path
  stops at choosing five colors and hands them over; it used to assemble 32
  regions itself and read the page's polarity off the base color's HSL
  lightness, so it obeyed none of the ground rules and a dark seed silently
  produced a dark site.
- **A semantic palette: one seed, one job.** `primary` drives every heading,
  `secondary` every link, `accent` every button. A seed that cannot clear
  4.5:1 on a ground is nudged, keeping its hue, rather than swapped for a
  seed another role owns. Hovers are now a *state* of their base: same hue,
  stepped away from the ground, instead of a second brand color. Measured
  before the change: `link` and `link_hover` were identical in 32 regions out
  of 32 in the light band.
- **All 49 non-heritage scheme templates re-curated**, with the prose in each
  file rewritten to describe the colors actually there. Worst intra-template
  hue separation went from 0-8 degrees in a dozen files to 20 at the
  tightest.
- **Renamed, no shims:** the scheme entity's `engine_mode` -> `scheme_mode`
  and `engine_neutral_grounds` -> `ground_set`, since neither is
  engine-scoped any more.

### Removed

- **`SchemeResponseParser::normalizeScheme()`**: the AI bypass. It assembled
  32 regions field by field from the field provider's defaults and never
  called the engine, so a model replying with a full scheme produced
  backgrounds obeying none of the ground rules. Undetected, because every
  test mocked the engine instead of calling it. A reply that is not engine
  intent is now refused, and the model's own words are logged.
- **The AI panel's two "Website Style" selects.** They asked the page-mode
  question a second and third time, so one scheme could carry three
  different answers depending on which button was pressed, and the one that
  got saved was the engine's.
- **Eleven public methods with no caller anywhere**, left behind by the
  scheme-picker rewrite and the contract work:
  `ColorSchemeRegistryInterface::getSchemeOptionsForCategory()`,
  `::getAllSchemeOptions()`, `::getSchemeCssUrl()` and `::rebuild()`;
  `ColorSchemeFormBuilderInterface::buildCategorySelect()` and
  `::buildSchemeSelect()`: the picker element replaced both;
  `ColorSchemeMetadataProviderInterface::getColorFieldsByCategory()`;
  `ColorSchemeProviderInterface::getCategory()`, which both providers had
  stopped answering meaningfully (the YAML one returned an empty string,
  because a scheme's category comes from its own template);
  and `CustomSchemeCssGeneratorInterface::getCssFilePath()`. An interface
  method nothing calls is a promise the module has to keep for free.

### Added

- **This module now owns the whole color scheme surface**, including the
  add and edit forms. They used to be re-attached by the optional `apex_ai`
  via `hook_entity_type_alter()`, so no scheme could be created without the
  AI module, on a page whose own help text says no API keys are required.
  All four routes, both form handlers and both link templates ship here.
  `ColorSchemeCreationWithoutAiTest` pins it and deliberately does not
  install `apex_ai`.
- **AI generation is an optional integration, expressed in the container.**
  `AiColorService` takes `@?apex_ai.gateway`; with the AI module absent the
  argument is NULL, the service answers "unavailable", and the form omits
  its AI option. There is no `apex:apex_ai` entry in `info.yml`. Drupal has
  no optional-dependency key, and a hard one would make this module
  uninstallable without that one.
- Moved in from `apex_ai`, none of which ever called an AI provider:
  `ColorHarmonyGenerator`, `CustomSchemeCssGenerator`,
  `CustomColorSchemeProvider`, `RegionColorFormBuilder`,
  `ColorSchemeEditForm`, the `color_scheme` CRUD and library hooks, the
  theme-settings submit handler, and the admin CSS/JS. Plus the AI-shaped
  code that is nonetheless scheme-shaped: `SchemePromptBuilder`,
  `SchemeResponseParser`, `AiColorService`, `SchemeAiController`.
- The Ajax endpoints. `/ajax/random` needed only `create color
  schemes` because color theory costs nothing; `/ajax/generate` and
  `/ajax/from-image` need `use ai color generation`, and 503 when no AI
  transport is installed or configured.
- The image path on the form applies the three fid guards its own controller
  already enforced (owner, local stream scheme, image MIME) before reading
  a file and sending it to a third party. It previously applied none.
- `AiSchemeResult`, replacing an untyped result array. Its `$error` is
  log-only: a provider's message can carry a partially masked echo of the
  submitted key.

- **`SchemeMode`**: the single owner of the page-mode vocabulary
  (`light` / `dark` / `mixed`). The list had been written out **twelve
  times** across `apex_schemes` and `apex_ai`, including once as English
  prose inside the AI prompt. Adding a fourth mode previously meant finding
  all twelve, and missing one would not have failed anything: the stray copy
  would have gone on rejecting the new mode at whatever layer it guarded, so
  a scheme would render wrong rather than error.
- **`SchemeModeOwnershipTest`**: structural drift guard; fails if the list
  reappears in any file but the owner. It found the twelfth copy on its
  first run.
- **`PaletteRole`**: the single owner of the five-color seed contract
  (`primary` / `secondary` / `accent` / `ink_light` / `ink_dark`),
  their order, the count, the three hue-carrying roles, and the neutral
  last-resort palette. **Every creation method (human, color-harmony
  maths, AI) hands the engine exactly these five plus a mode.** The count
  is not a convention: the engine expands exactly five OKLCH ramps, so a
  producer supplying four or six is a scheme that cannot be built.
  Previously written out in eight places.
- **`PaletteRoleOwnershipTest`**: structural guard plus the count and
  completeness invariants.
- **`SchemeSeed`**: the typed handoff every creation method makes: five
  colors plus a mode, validated on construction. An invalid seed cannot
  exist, so a producer supplying four colors or an unknown mode fails
  where the mistake is instead of at render time. `toTemplate()` is now the
  single place a seed becomes a v3 template.
- **`SchemeMode::tryNormalize()`**: the forgiving counterpart to
  `isValid()`, sharing one normalization rule. `isValid()` stays strict for
  *stored* values (config, YAML) so a non-canonical mode cannot settle into
  the database; `tryNormalize()` tolerates casing and whitespace for
  *typed or generated* input.

### Changed

- **Theme-settings picker: 111 filter pills removed.** Eight fieldsets
  (Contrast, Mode, Style, Saturation, Category, Color, Use case, Mood) for
  ~50 schemes, with 13 labels appearing in two groups at once. Search is now
  the only filter, above the list, with a description naming what it covers;
  the tag vocabulary is unchanged and still searchable. Page mode is a
  select **below** the list, shared with the scheme create form.
- **The mode pills were the real defect.** They sat in the filter grid but
  wrote the `schemes__mode` theme setting: one control meaning both "show
  me these" and "render my site like this", and their "All" option meant
  "follow the selected scheme's polarity" while reading as "show
  everything". Filtering by mode was never coherent: the engine writes CSS
  for all three modes of every scheme, so no scheme *is* light or dark.
- `ApexSchemesDefaults::MODE` and its schema default move from `''` to
  `light`; `''` only ever meant "no pill selected".
- Color family and contrast level are now folded into each row's
  `search_text`. They were absent, so the pills could filter by them but
  typing them found nothing.
- **Removed:** the `apex_schemes:pill` SDC (nothing consumed it once the
  pills were gone), `buildPickerFilters()`, `buildOrderedFilters()`, seven
  dead `data-*` row attributes, their row fields, and a stale
  phpstan-baseline entry.
- `ColorScheme`, `SchemeColorGenerator`, `SchemeTemplateParser`,
  `ColorSchemeCssFileService`, `YamlColorSchemeProvider`,
  `ColorSchemeFormBuilder` and `ApexSchemesHooks` now derive the mode list
  from `SchemeMode` instead of declaring it.
- **Per-layer fallbacks are deliberately preserved**, not unified:
  `SchemeMode::coerce()` takes the fallback as an argument because the theme
  setting (`''`), the CSS-file services (`light`) and the engine (`mixed`)
  answer different questions. Collapsing them would have looked like
  de-duplication while silently changing behavior at two of the three.

### Changed (v3 scheme engine, breaking)

- **Breaking change:** Removed v2 services `TonalPaletteGenerator`, `ColorHarmonyEngine`, `AudiencePaletteModifier`, and `SchemeExpressionResolver`. The pipeline is now v3: curated **five-color palette** → **OKLCH tonal ramps** via **`OklchTonalRampBuilder`** → **mode** (light/dark/mixed) → **`RoleToneMapper`** (defaults / roles / `region_overrides` from `data/role_tone_mappings.yml`) → **WCAG** correction → **`SchemeStyleRulesValidator`**.
- **Templates** must use **`schema_version: 3`** with a **five-key** `palette` block (`primary`, `secondary`, `accent`, `ink_light`, `ink_dark`). Older template shapes are not accepted by `SchemeTemplateParser`.
