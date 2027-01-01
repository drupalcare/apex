# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.2] - 2027-01-01

### Fixed
- `drush apex:uninstall` asks core first whether every module can be
  uninstalled. When fields or content still use one, the command names the
  reasons, changes nothing and ends with an error. Before, it removed the
  themes and then failed on the modules.
- `drush apex:uninstall` works when the fallback theme is not installed yet.
  Before, it stopped with "The current default theme apex_theme cannot be
  uninstalled".
- `drush apex:uninstall` refuses an APEX theme, or a theme that needs an APEX
  module, as `--fallback-theme` before it changes anything. Before, it stopped
  halfway with an error.

## [1.0.1] - 2026-12-31

### Added
- APEX Patterns: the Screenshot image pattern shows a picture at its natural
  height, so a tall or wide screenshot is never cropped. It uses the new
  `apex_shot` mode of APEX Responsive Image and its six image styles. Existing
  sites get them from `drush updatedb`. The pattern also needs the
  `pb_apex_shot` view mode of Paragraphs Bundles 2.2.1.
- APEX Font: headings can use a global site font. "Use a global site font for
  headings instead" opens a second list with the 48 global fonts.
- APEX Font: a "Preload this font" checkbox under each "Load ... font locally"
  checkbox (Font Awesome, Material Symbols, Global, Heading and Special fonts,
  the site name font in Header, and the page title font in Title). It shows only
  while that font loads locally and is off by default, so existing sites preload
  nothing until an administrator ticks it. A ticked box adds one
  `<link rel="preload">` for that font's local file.

### Changed
- APEX Font: the 133 per-font stylesheets are replaced by inline settings
  written from the font data. The font utility classes are still written. A
  font used in two places loads its file once, and both places apply.
- APEX Theme Settings: the server prints the left menu and opens the right
  section, so the page no longer rearranges while it loads. A reload, a save or
  an error returns to the same section. Fields share one layout on every tab,
  help folds behind an info button, and number boxes show their unit. Field
  names and saved values are unchanged.
- Number-and-unit fields on admin forms name their inputs after the setting for
  screen readers and error messages, instead of "Value" and "Unit". Color
  swatches are named after their setting too.
- The APEX capabilities script and the APEX Animation scroll fade script now
  load at the end of the page instead of in the page head. Both are Drupal
  behaviors, so they run at the same point as before.

### Fixed
- APEX Responsive Image: a picture narrower than a mode's widest style no
  longer lists the same width twice in its `srcset`.
- APEX Font: Big Shoulders Stencil Display and Text load in Google mode. The
  settings preview shows every font, including those whose name differs from
  their font family.
- APEX Subtheme Helper: the Government task links and the University utility
  rail now record each menu link's access result before a denied link is
  skipped, so a cached list built for one visitor is never shown to another
  visitor who may see different links. The University rail also keeps the
  attachments of its generated URLs, so the Log out link carries its security
  token and no longer stops on a confirmation page.
- APEX Overlay Login: the login form no longer disappears from the login
  overlay when a site has the overlay block placed in more than one theme (for
  example a sub-theme and its base theme). Only placements in the active theme
  are counted when picking the one overlay that renders, and the block's
  configure form warns only about another placement in the same theme. The
  login link's trigger text and menu-link setting now come from the active
  theme's placement, so a theme with no overlay placement of its own leaves
  its login link as a plain link.
- APEX Style: the sticky primary navigation and the sticky header now stick
  below a fixed admin bar (core Toolbar, core Navigation's top bar, or Gin's)
  instead of under it, and grow or shrink with the bar. The script that
  measures the bar is sent only to users who have Toolbar or Navigation and
  its permission; visitors get nothing new. Anchor jumps now stop below the
  sticky navigation (`--apex-scroll-offset` is written). Needs APEX Theme
  1.0.1 for the `--apex-offset-top` token.
- Pattern icons no longer return 404: the `--pb-sl-icon-*` tokens are
  registered with `@property`, so their image paths resolve against
  `pb-sl-base.css`.
- APEX Theme Settings: a switch that is off shows its knob again. Gin shifted
  it out of the pill, which left the switch empty.
- APEX Theme Settings: radio buttons no longer hang over the edge of their box.
- Menu icons are sized by height, so wide icons are no longer shown at half
  size.

## [1.0.0] - 2026-12-13

### Added

- `apex/clipboard` library: the suite's one copy-to-clipboard routine
  (`Drupal.apex.clipboard`, Clipboard API on https, textarea fallback on
  plain http), a shared icon-button base, and the Google Material
  `content_copy`, `check`, `arrow_upward` and `arrow_downward` icons in
  `images/icons/material/`. Used by apex_share, apex_form, apex_toast,
  apex_blueprint and the apex_menu debug tool.

### Added

- **Settings rail.** On wide screens the logo and the search stay in place and the
  section links scroll under the search.
- **APEX features page at `/apex/features`.** One standalone page lists every
  APEX module, enabled or not, with its human and machine name, category,
  feature count and state, so a site builder sees what the site is missing.
  Each module declares its features in its own `<module>.features.yml`; the
  count is computed from that file, never typed. Access needs the new
  permission `view apex features`, which is granted to nobody by default.
  Granting it to anonymous visitors shows which modules a site runs.
- **Shared standalone-page plumbing in the parent** (`apex.standalone_document`,
  `apex.standalone_stylesheets`, `@apex/apex-standalone-head.html.twig`,
  `css/standalone/standalone-page.css`), moved from apex_blueprint so the
  blueprint, patterns and features pages share one owner.

### Security

- **`SvgSanitizer` drops comment and processing-instruction nodes, and turns
  CDATA into text.** It walked only element children, so these nodes were
  written back unchanged. Printed with `|raw` into HTML, `<!--->` ends a
  comment at once and `<?` ends at the first `>`, so a payload like
  `<!---></svg><iframe srcdoc=…>-->` broke out of the SVG (stored XSS in the
  `apex_social`, `apex_menu` and `apex_menu_icon` icon sinks). Only element
  and text nodes now survive.
- **`title` and `desc` keep text only.** They are HTML integration points, so
  a nested `<title>` became HTML's RCDATA title and swallowed the rest of the
  page. Their element children are now removed.
- **`isValidSvg()` is `sanitize() !== ''`.** One code path decides, so
  validation accepts what renders and strips the rest. It no longer accepts a
  DOCTYPE with an entity that `sanitize()` rejected.
- **An exported file's prolog no longer empties the icon.** A leading XML
  declaration, comments and a DOCTYPE without an internal subset are dropped
  before parsing. The declaration and the DOCTYPE were parse errors, so all 13 theme logos and any
  Illustrator export sanitized to an empty string. A DOCTYPE with an internal
  subset is still rejected. The other 245 shipped SVGs sanitize to the same
  output as before.

### Added

- **`RegionsProviderInterface::getRegionWrapperClasses()`** returns the classes
  the theme prints for a region (`region` list plus `inner`), from the same
  rule as `buildRegionSelectors()`, so a component library can render inside a
  real region wrapper without parsing selectors.

### Changed

- **Theme settings page redesign (admin CSS and JS).** The settings form now
  wins over Gin's own styles through one specificity prefix, so switches,
  fields and the section rail render as designed under Gin. Field and group
  help text starts folded behind a round "i" button beside its label
  (`apex-admin-settings-help.js`, `aria-expanded`/`aria-controls`; the text
  keeps its id, so `aria-describedby` still reads it). Fields share one grid,
  three columns or two as the fields of that panel fill best, every number
  with a unit shows it inside its box, and a change
  that shows or hides settings is announced to screen readers. Every new value is a
  token (`apex-admin-tokens.css`); the switch knob and an open scheme group
  show their state without relying on color alone.
- `CoreTemplateHooksAreThemeGuardedTest` now also scans `page_attachments`,
  `page_attachments_alter`, `page_top`, `page_bottom` and `css_alter`, sees
  hooks declared with `order:` arguments, and verifies service-delegated
  guards (`GUARDED_BY_DELEGATE`) instead of exempting them.

### Fixed

- **`SettingsDefaultDropper` drops a setting submitted as NULL.** It asked `FormState::hasValue()`, which is `isset()`, so a key a rule-27a toggle reset wrote as NULL looked unsubmitted and was stored as `key: null`. Presence is now `NestedArray::keyExists()` on the submitted values, NULL counts as the default for every key, and a stored `key: null` is cleared (checked on the raw data, since `Config::get()` cannot tell it from an absent key). A key absent from the submission is still left alone.

### Changed

- **`RegionVariableCssRendererInterface` gains `outputFingerprint()`**: a hash of what `render()` emits, measured from a probe of every region and color attribute. A consumer that reuses a generated file by name folds it into the name, so a renderer change never leaves an old file served (apex_schemes does). Any other implementation must add it.

- **The resolved site width is read from the theme being rendered.** `ResolvedWidthProviderInterface::getResolvedWidth()` now takes `string $themeName`, and `ResolvedWidthProvider` reads it through core's `ThemeSettingsProvider` (constructor argument changed from `@config.factory`). It used to read `system.theme:default`, so a page rendered in another theme got the default theme's width in tokens, layout collapse, typography and image `sizes`. The answer is tagged `config:<theme>.settings` with the `theme` context; the system.theme config tag is gone. No BC shim (pre-release).

- **`FluidScaleCalculatorInterface::buildManualTypeScale()` returns the type scale steps, not the headings.** The `h1_size`..`h6_size` and `h1_lh`..`h6_lh` keys are removed; `xl_size`, `2xl_size`, `3xl_size` and `4xl_size` are added (step k = the owner's body x the breakpoint's ratio^k). `body_size` and `h_margin` are the owner's body size, and `body_lh` is the saved line height or the curve's value for that body. The heading map moved to apex_theme's `apex-typography-base.css`, and `ApexTokenHooks` no longer writes `--apex-hN-*`. In auto, a step's clamp() minimum is capped at its maximum, so no clamp inverts below a 14px base.

- **The typography setting reaches `body`, not only `.apex-page`.** When the owner changes the scale, `ApexTokenHooks` also writes the body size and the text steps beside it (xs, 2xs, lg) on `body`, so reading text outside the page wrapper follows the setting. Core's toolbar keeps its own sizes; navigation text without its own size rule inherits body's (see the class docblock).
- **Default type tokens now equal the scale; the 14px floor never lifts small text or a small body above the owner's size.** `ApexTokenHooks` writes the scale only when the owner changed the base or width, and no longer writes the no-op `--apex-body-line-height: var(--apex-leading-base)` in auto mode (rule 34).

### Added

- Initial release of APEX, the platform kernel every APEX sub-module and
  the APEX theme build on

**Phase 1 Services:**

- PageBuilder service (apex.page.builder) - Extracts apex_preprocess_page()
  logic
- HtmlBuilder service (apex.html.builder) - Extracts apex_preprocess_html()
  logic
- BodyClassBuilder service (apex.body_class.builder) - Generates context-aware
  body classes

**Phase 2 Services:**

- MenuBuilder service (apex.menu.builder) - Extracts apex_preprocess_menu()
  logic
- BreadcrumbBuilder service (apex.breadcrumb.builder) - Extracts
  apex_preprocess_breadcrumb() logic
- NodeBuilder service (apex.node.builder) - Extracts apex_preprocess_node()
  logic
- BlockBuilder service (apex.block.builder) - Extracts apex_preprocess_block()
  logic

**Phase 3 Services:**

- FieldBuilder service (apex.field.builder) - Extracts apex_preprocess_field()
  logic
- FormElementBuilder service (apex.form_element.builder) - Extracts
  apex_preprocess_form_element() logic
- CommentBuilder service (apex.comment.builder) - Extracts
  apex_preprocess_comment() logic
- InputBuilder service (apex.input.builder) - Extracts apex_preprocess_input()
  logic

**Phase 4 Services:**

- FormBuilder service (apex.form.builder) - Extracts apex_preprocess_form()
  logic
- FormElementLabelBuilder service (apex.form_element_label.builder) - Extracts
  apex_preprocess_form_element_label() logic
- FieldsetBuilder service (apex.fieldset.builder) - Extracts
  apex_preprocess_fieldset() logic
- ContainerBuilder service (apex.container.builder) - Extracts
  apex_preprocess_container() logic
- FieldMultipleValueFormBuilder service
  (apex.field_multiple_value_form.builder) - Extracts
  apex_preprocess_field_multiple_value_form() logic

**Phase 5 Services:**

- MenuPrimaryBuilder service (apex.menu_primary.builder) - Extracts
  apex_preprocess_menu\_\_nav_primary() logic
- MenuPrimarySidebarBuilder service (apex.menu_primary_sidebar.builder) -
  Extracts apex_preprocess_menu\_\_nav_offcanvas() logic
- MenuAccountBuilder service (apex.menu_account.builder) - Extracts
  apex_preprocess_menu\_\_account() logic
- MenuLocalTaskBuilder service (apex.menu_local_task.builder) - Extracts
  apex_preprocess_menu_local_task() logic

**Phase 6 Services:**

- FieldNodeCreatedBuilder service (apex.field_node_created.builder) - Extracts
  apex_preprocess_field**node**created() logic
- FieldCommentBuilder service (apex.field_comment.builder) - Extracts
  apex_preprocess_field\_\_comment() logic
- FilterCaptionBuilder service (apex.filter_caption.builder) - Extracts
  apex_preprocess_filter_caption() logic
- SearchResultBuilder service (apex.search_result.builder) - Extracts
  apex_preprocess_search_result() logic
- ViewsViewTableBuilder service (apex.views_view_table.builder) - Extracts
  apex_preprocess_views_view_table() logic
- MaintenancePageBuilder service (apex.maintenance_page.builder) - Extracts
  apex_preprocess_maintenance_page() logic

**Architecture & Features:**

- Comprehensive service architecture following APEX PATCH-001 through PATCH-010
- Full separation of business logic from APEX theme presentation layer
- Dynamic CSS/JS file generation and attachment
- Google Font integration service
- Region layout calculation service
- Skip link management
- Speed/animation configuration service
- Theme settings processing and variable preparation
- Keyboard navigation detection for menus
- Breadcrumb enhancement (entity-based, deduplication, page title append)
- Node date format override and reading mode support
- Block system with page title detection and logo management
- Field entity reference type detection and CSS class generation
- Form element state detection (has-value, is-required, has-error) with 17+
  field type mappings
- Comment relative date formatting and reply counting
- Input element type classification (text, boolean, file) with size-based and
  file type detection
- Form entity reference field marking for Ajax behaviors with data attributes
- Form element label standardized class application
- Fieldset uniform field type detection and inline-ready identification
- Container Ajax wrapper detection, child counting, form actions button
  counting, and field type classification
- Multi-value field item counting and table drag detection
- Primary menu hover/click modes, alignment, expansion direction, megamenu
  configuration, and branding
- Primary sidebar menu hover/click interaction modes
- Account menu popup login block for anonymous users with login link removal
- Local task (tabs) styling with route-specific classes and active state
  detection
- Field node created prefix removal for cleaner output
- Field comment counting with current user picture display for authenticated
  users
- Filter caption class addition for image captions
- Search result teaser mode rendering for search displays
- Views table sortable heading detection and class application
- Maintenance page site name management and library attachment

### Changed

- N/A (Initial release)

### Deprecated

- N/A

### Removed

- N/A

### Fixed

- N/A

### Security

- All services follow OWASP Top 10 security standards
- Input validation via strict typing
- Output sanitization via Drupal APIs
- No SQL injection vectors (Entity Query API only)
- XSS prevention (Twig auto-escape)
- CSRF protection (Form API integration)

## Development history: never released

_Everything above is 1.0.0, the first release. The sections below are the pre-release development log, kept because they record when each service arrived. No version below this line was ever published._

### Added

- Initial development release
- Core service architecture
- Documentation (README.md, CHANGELOG.md)
- Service interfaces following PATCH-003 standards
- PHPStan static analysis at the level `phpstan.neon` configures
- Drupal 11 compatibility
- PHP 8.3+ strict typing

---

**Migration Status from APEX Theme:**

| Component                                   | Status                | Service                                |
| ------------------------------------------- | --------------------- | -------------------------------------- |
| apex_preprocess_page()                      | ✅ Complete (Phase 1) | apex.page.builder                      |
| apex_preprocess_html()                      | ✅ Complete (Phase 1) | apex.html.builder                      |
| Body class logic                            | ✅ Complete (Phase 1) | apex.body_class.builder                |
| apex_preprocess_menu()                      | ✅ Complete (Phase 2) | apex.menu.builder                      |
| apex_preprocess_breadcrumb()                | ✅ Complete (Phase 2) | apex.breadcrumb.builder                |
| apex_preprocess_node()                      | ✅ Complete (Phase 2) | apex.node.builder                      |
| apex_preprocess_block()                     | ✅ Complete (Phase 2) | apex.block.builder                     |
| apex_preprocess_field()                     | ✅ Complete (Phase 3) | apex.field.builder                     |
| apex_preprocess_form_element()              | ✅ Complete (Phase 3) | apex.form_element.builder              |
| apex_preprocess_comment()                   | ✅ Complete (Phase 3) | apex.comment.builder                   |
| apex_preprocess_input()                     | ✅ Complete (Phase 3) | apex.input.builder                     |
| apex_preprocess_form()                      | ✅ Complete (Phase 4) | apex.form.builder                      |
| apex_preprocess_form_element_label()        | ✅ Complete (Phase 4) | apex.form_element_label.builder        |
| apex_preprocess_fieldset()                  | ✅ Complete (Phase 4) | apex.fieldset.builder                  |
| apex_preprocess_container()                 | ✅ Complete (Phase 4) | apex.container.builder                 |
| apex_preprocess_field_multiple_value_form() | ✅ Complete (Phase 4) | apex.field_multiple_value_form.builder |
| apex_preprocess_menu\_\_nav_primary()       | ✅ Complete (Phase 5) | apex.menu_primary.builder              |
| apex_preprocess_menu\_\_nav_offcanvas()     | ✅ Complete (Phase 5) | apex.menu_primary_sidebar.builder      |
| apex_preprocess_menu\_\_account()           | ✅ Complete (Phase 5) | apex.menu_account.builder              |
| apex_preprocess_menu_local_task()           | ✅ Complete (Phase 5) | apex.menu_local_task.builder           |
| apex_preprocess_field**node**created()      | ✅ Complete (Phase 6) | apex.field_node_created.builder        |
| apex_preprocess_field\_\_comment()          | ✅ Complete (Phase 6) | apex.field_comment.builder             |
| apex_preprocess_filter_caption()            | ✅ Complete (Phase 6) | apex.filter_caption.builder            |
| apex_preprocess_search_result()             | ✅ Complete (Phase 6) | apex.search_result.builder             |
| apex_preprocess_views_view_table()          | ✅ Complete (Phase 6) | apex.views_view_table.builder          |
| apex_preprocess_maintenance_page()          | ✅ Complete (Phase 6) | apex.maintenance_page.builder          |

---

**APEX Architecture Compliance:**

- ✅ PATCH-001: Naming conventions (apex.\* services)
- ✅ PATCH-002: CSS architecture (BEM + APEX hybrid)
- ✅ PATCH-003: Service architecture (interface-first, readonly properties)
- ✅ PATCH-004: File organization (PSR-4, Service/[Domain]/)
- ✅ PATCH-005: JavaScript architecture (ES2022+ standards)
- ✅ PATCH-006: Region system (semantic naming)
- ✅ PATCH-007: Quality assurance (PHPCS, PHPStan, ESLint, Stylelint)
- ✅ PATCH-008: Documentation standards (comprehensive docs)
- ✅ PATCH-009: Performance & security (caching, OWASP)
- ✅ PATCH-010: Integration & extension (DI, events)

---

For more information, see [README.md](README.md).
