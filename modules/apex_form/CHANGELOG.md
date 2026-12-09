# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Every inline status message has a copy button before its close button
  (library `apex_form/message-copy`, attached by each message design). Message
  designs style the copy and move buttons like the close button.

_Pre-release alpha. Fourteen runtime commits landed between the alpha tag and
2026-08-23 without being logged._

### Added

- **"Filter links" box for the side regions.** A search box at the top of Off-canvas navigation, Sidebar First or Sidebar Second, switched on per region in theme settings (three new settings, off by default). Typing lists the region's matching links with their menu path; clearing it restores the blocks. Built by `RegionFilterBuilder`, added in `ApexFormHooks::preprocessPage()`, library `apex_form/region-filter`. Rebuild caches after deploy (new service and constructor argument).

### Changed

- `images/apex-logo.svg` (the Icon button's picture) is the new APEX mark, a byte copy of `apex_theme/logo.svg`. `ApexLogoDriftTest` now pins the copy's `viewBox` to the theme logo's instead of a fixed `0 0 800 800`.

### Fixed

- **A hung toolbar-logo request no longer blocks later editors.** The shared
  logo request for the "Icon" CKEditor 5 button aborts after 15 seconds
  (`FETCH_TIMEOUT_MS`); the failure is not memoized, so the next editor
  retries, and the button keeps its text label meanwhile. Pinned by
  `FetchCarriesTimeoutDriftTest`.
- **Turning auto mode on deletes the manual form-element values (rule 27a).** The border and padding rows are only hidden by `#states` while "Auto mode" is checked, and a hidden field still posts, so the old custom border width, style, radius and padding stayed stored and came back when auto mode was unticked. the form-element reset at the top of `apex_form_theme_settings_submit()` (before core's save) writes them as NULL and the shared `SettingsDefaultDropper` removes them and clears what an earlier save stored. Pinned by `FormElementsSettingsFormTest::testTurningAutoModeOnDeletesTheManualValues()`.
- **Buttons inside a paragraphs_bundles paragraph take the theme's colors again, and a resizable textarea keeps its minimum height.** paragraphs_bundles' and core's CSS is un-layered, so it beat every `@layer apex.*` rule: `.paragraphs-bundles .button` and `all: unset` left an `a.button` and a webform submit transparent, and core's `.resize-vertical { min-height: 2em }` replaced the theme's 8rem floor. Two un-layered style sheets of `revert-layer` hand `color` and `background-color` (on `.button`, PB's own `.pb-ui-btn` excepted) and `min-height` back to the theme. The PB one is a dependency of the paragraphs_bundles library, added by `ApexFormHooks::libraryInfoAlter()` under an APEX theme only. Pinned by `PbButtonRevertDriftTest`, `ResizeRevertDriftTest` and `PbLayerRevertTest`. Rebuild caches after deploy. Needs checking: Firefox and Safari resolution of `min-height: revert-layer` against apex-base's logical `min-block-size`; only Chrome is measured (128px).

### Changed

- **Stacked-link tap-target spacing moved here from apex_theme.** `.apex-field--items-stacked` items are a flex column spaced by apex_theme's `--apex-stacked-link-row-gap`, and an item holding a link is at least `--apex-target-spacing-min` (24px) tall (WCAG 2.5.8), on both the wrapper and child forms of `.field__items` / `.field__item`.
- **Form text follows the typography setting.** Help and description text uses `--apex-leading-relaxed` (derived from the setting's body line height) instead of a fixed number, and the CKEditor 5 content area takes the same body line height as the page.

### Added

- **Material icons in text.** An "Icon" CKEditor 5 toolbar button
  (`apex_form_icon`, build `apexFormIcons`, so the admin editor keeps the
  element) places `<apex-icon name="…">`; the "Show APEX icons" filter
  renders it on APEX pages as one of 24 cleaned Material Symbols SVGs in
  `icons/` (Apache-2.0, `LICENSES.md`, SHA-256 pinned). Unknown names render
  nothing and are logged once per text; arrows mirror in RTL. "Add APEX
  styles" now also enables the filter and the Icon button, recorded so
  Remove restores both config objects byte for byte. The accessibility
  helper flags a block that holds only an icon.

- **"Add / Remove APEX styles" on the Basic HTML and Full HTML format forms.**
  A link on the text format form opens a confirm form (routes
  `apex_form.styles_add` / `apex_form.styles_remove`; core's
  `administer filters` access, and refused when the format's editor is not
  CKEditor 5). Add appends the `ApexContentStyles` entries to core's Style
  list after the site's own (a label or element the site already uses is
  skipped), adds the Style button when missing, and updates the allowed HTML;
  it saves only a pair `CKEditor5::validatePair()` accepts, and refuses when
  the allowed HTML would gain anything beyond the APEX classes on `<p>` and
  `<a>`. What Add wrote is recorded in the editor's
  `third_party_settings.apex_form`; Remove deletes only that, so the round
  trip restores both config objects byte for byte, and a style the site wrote
  itself is never removed. A failed editor save puts the format back. Uses
  core's `@internal` `CKEditor5::validatePair()` and `HTMLRestrictions`
  (accepted by the owner), pinned on D11 and D12 by `ApexStyleInstallerTest`;
  `ApexStylesActionTest` covers access and the UI round trip.

- **Front-end editor content looks as it does on the page.** On APEX pages a
  blockquote, table, hr, inline code and code block in CKEditor 5 take
  apex_theme's styling instead of CKEditor's own gray, light content styles.
  `css/components/apex-form-ckeditor5-content.css`, loaded with the
  `apex_form/ckeditor5` library (APEX themes only), is deliberately
  un-layered and holds only `revert-layer` declarations, so it adds no
  values of its own. Pinned by `CkeditorContentRevertDriftTest` and, under a
  dark scheme, by `CkeditorContentElementsTest`.
- **Content styles for CKEditor 5 on APEX pages.** `ApexContentStyles` is
  the one list of nine styles (lead; callout info/success/warning/danger;
  button link primary/secondary; accent and small text) and the shape core's
  Style plugin stores. Lead, small and primary reuse apex_theme's
  `apex-text-lead`, `apex-text-small` and `button`. Library
  `apex_form/content-styles` paints the rest from tokens (callouts in the
  region's own text pair, no tint); the accessibility helper now flags a
  callout that does not start with a bold label; `ApexFormContentHooks` attaches it to `processed_text` that uses an
  `apex-form-` class under an APEX theme only, and `apex_form/ckeditor5`
  depends on it for the front-end editor. Pinned by
  `ContentStyleVocabularyDriftTest` and `ContentStylesAttachTest`.
- **Accessibility helper for CKEditor 5 on APEX pages.** An always-on
  CKEditor 5 plugin (`apex_form_a11y_helper`, `elements: false`) lists
  suggestions in a plain list after the editor, named in the editable's
  `aria-describedby`, and announces only a change in their number, with the
  field label: empty heading, content starting below H2 or a skipped heading
  level, link with no text, vague ("click here", "here", "read more",
  "more") or bare-address link text, table with no header cells.
  Read-only: it never changes the content or blocks a save.
  `ApexFormHooks::editorJsSettingsAlter()` removes it under non-APEX themes.

### Fixed

- **The accessibility helper names the callout it means.** It now quotes the
  start of each callout that lacks a bold label, so the author can tell which
  callout it means.
- **No duplicate forced-colors focus rule on the secondary button link.** The
  theme already provides it, so the module's copy was removed.
- **Vertical tabs carry what core's dropped style sheet did.** apex_theme no
  longer loads the style sheet of core's `core/drupal.vertical-tabs` (its
  `#000` selected title read 1.24:1 on a dark form), so the title underline
  on hover and focus lives here, and the selected tab shows a thick
  inline-start bar in the region text besides its weight, so selection is
  not color alone (WCAG 1.4.1): weight alone renders as no change where the
  font has no medium face.
- **The front-end editor wrote in CKEditor's Helvetica, `medium` and 1.5,
  not the page's text.** CKEditor's un-layered `.ck-content` rule beat every
  `@layer apex.*` rule. `--ck-content-font-family`, `-font-size` and
  `-line-height` are now `initial` on the editor, so its text inherits the
  page's values (apex_typography, apex_font).
- **Form control borders reach 3:1 (WCAG 2.1 1.4.11).** Checkboxes, radios,
  the text format wrapper and every CKEditor field edge (editable, toolbar,
  URL field) read apex_theme's `--apex-form-border-color` instead of
  `--r-border` (1.25:1 on a dark form) or the editor's own 75% token, which
  is gone. Dividers, panels and labeled buttons stay on `--r-border`.
- **CKEditor 5 follows all fifteen region variables.** Dropdowns and lists
  are the region's menu (menu background, text and their hover pair), the
  link balloon's action buttons and the
  switch are the region's button (fill, text and their hover pair), panel
  and separator edges take `--r-border`, CKEditor's secondary surface
  `--r-background`, the active focus `--r-link-hover`, and headings keep
  `--r-heading` from apex_theme. Fallbacks where a theme pair fails: a
  pressed toolbar button keeps a light tint of the button fill with the text
  color, because core outlines it in its icon color and the button text
  measured 1.32:1 against a dark toolbar.
  Menu and button fills can be `transparent` where a region fades, so each
  is painted as a layer over `--r-background` (the ground the engine then
  solves their text against); a dropdown's current choice (CKEditor 47
  renders it as a pressed list-item button) takes the pressed-button tint
  with the text color and a check mark, and plain list buttons' "on" pair
  inverts the region text pair; the switch track is the text color (on) and the form control
  border (off); h4-h6 in the editor, below large-text size at 320px, take
  the text color; focus draws a solid link-color ring (an outer shadow on
  buttons and fields, an inset one on the editable) without moving content.
- **CKEditor 5 showed light text on a white box under a dark scheme.** The
  editor kept CKEditor's own white background while apex_theme's region text
  rule painted its paragraphs light (1.35:1 measured). The editor and its
  floating UI (link balloon, tooltips) now take their `--ck-color-*`
  variables from the region tokens, the region text rule skips
  `.ck-content`, and the style sheet loads only with CKEditor 5 under an APEX
  theme (`apex_form/ckeditor5`). Admin themes keep CKEditor as it was.
  Measured at WCAG 2.1 AA on two schemes in dark, light and mixed: text
  4.5:1 including the placeholder; 3:1 for the field and toolbar borders,
  the focus ring, and a pressed button's icon and outline (the pressed state
  is not shown by color alone). Left as CKEditor's own, deliberately: the
  disabled-state cue and the widget drag handle.
- **The four message-color pickers were inert.** The module injected into
  `@layer apex.components` while the theme declared the same four properties
  **un-layered**, and un-layered CSS beats every layer at any specificity, so
  the theme won every time. A stored `#00ff00` computed as `#dc3545`.
  **Invisible precisely because the two default sets agreed**, so the page
  looked right.
- **The dimension bounds were stated three times and two disagreed.** One
  owner now, with the third copy removed from the render path.
- Auto-mode visibility, rem values and unit-flip drift.
- The Drupal 12 compatibility shim (`LegacyRequirementsHook`) is deleted.

### Changed

- CSS keyword allowlists have one owner (SEC-08).
- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
