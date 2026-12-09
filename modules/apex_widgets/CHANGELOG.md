# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

_Pre-release alpha. Notable changes since the alpha tag are listed here as work proceeds toward 1.0.0 final._

### Fixed

- **Bar chart labels unshaded.** The label cells carry no background, so a
  theme's table-header shading no longer greys the label column only.
- **Before and after reads as a change.** Later values take the region's link
  role; the arrow shows only when the figures sit in a row (from a 36rem
  region), so stacked values line up.
- **Event dates: month first.** The month and year now come before the tiles.
- **Timeline: one line.** The entries' rules join into one continuous line
  (no gap, no theme list margin); open entries take the link role, done ones
  stay dashed.
- **Event dates: equal tiles.** The day tiles were as wide as their weekday
  (about 110, 88 and 72 px); `.apex-wg-date-tiles__days` is now a grid of
  equal tracks of at least 6rem, so every tile, including one that wraps, has
  the same width.
- **Timeline: a row on wide regions.** From a 48rem region the entries run
  side by side, each under a top line (dashed when done or closed), instead of
  one narrow column that left the rest of the region empty. The state word is
  normal weight, so it no longer outweighs the event.
- **Site variables everywhere.** The last hard-coded sizes now use the APEX
  variables: focus ring offsets (`--apex-focus-ring-offset`) in links, quote,
  search, steps and tier; the search button transition
  (`--apex-transition-fast`); the opening-hours status dot gap
  (`--apex-space-3xs`). The search legend no longer floats (it sits in a
  fieldset with no border, so a block does the same job), and on-this-page
  writes `currentcolor` in lowercase. Stylelint is clean on every widget file.
- **Spec sheet rows line up.** In `definition-list.css` a term and its value now
  share one row height, padding and rule, so the two columns align row to row.

### Added

- **Opening hours.** A settings page at `/admin/config/content/opening-hours`
  (form `OpeningHoursForm`, behind the new restricted permission
  `administer apex widgets opening hours`) that saves the new config object
  `apex_widgets.opening_hours` (per day closed or open and close times, a
  closing soon time, the timezone of the hours, notes), and the block
  `wg_opening_hours` that shows it as today's sentence with an optional
  button, or as the week's hours. Max-age follows the next change of state.
  Component `apex_widgets:opening-hours`, `css/opening-hours.css`. Existing
  sites get the settings, every day closed, from
  `apex_widgets_post_update_opening_hours()`; run `drush updb` and `drush cr`
  (new route, permission, menu link, block plugin). (2026-11-04)
- **Quote and event dates.** Paragraph types `wg_quote_bundle` (quote text,
  name, role, picture with required alt text or a monogram of the initials,
  link) and `wg_dates_bundle` (a date range shown as day tiles, and a place),
  the `apex_widgets:quote` and `apex_widgets:date-tiles` components, the
  `wg_date_tiles` field formatter for any date or date range field, and
  `css/quote.css` and `css/date-tiles.css`. Both types carry the CSS Classes
  field. New dependencies on the core `image` and `datetime_range` modules.
  Existing sites get both types from `apex_widgets_post_update_quote_and_dates()`,
  which installs the two modules first; run `drush updb` and rebuild the
  container (the element builder has a new service argument). (2026-11-04)
- **CSS Classes field on every widget.** All 10 paragraph types carry Paragraphs
  Bundles' `pb_display_css_classes` field (last on the form, hidden when viewed);
  its cleaned classes are added to the widget's outer element. Existing sites get
  it from `apex_widgets_post_update_css_class_field()`; run `drush updb`. (2026-11-04)
- **Product frame.** Paragraph type `wg_frame_bundle` (window title, search
  text, up to 6 chips, up to 3 buttons, a required record of name and value
  rows, status, caption), the `apex_widgets:frame` component and `css/frame.css`.
  Existing sites get it from `apex_widgets_post_update_product_frame()`;
  run `drush updb`. (2026-11-04)
- **Date strip.** Block `wg_date_strip`: Today, Tomorrow and the next days as
  links to a listing page with `?<param>=YYYY-MM-DD`, the `apex_widgets:date-strip`
  component and `css/date-strip.css`. Expires at the next midnight. A block
  plugin, so it needs a cache rebuild and no update. (2026-11-04)
- **The module.** Declares itself to the APEX Feature Registry, owns its
  defaults and name prefixes in `ApexWidgetsDefaults`, and fails a test when
  anything it creates inside Drupal is not prefixed `wg_` (front end:
  `apex-wg-`, behaviors: `apexWg`). (2026-10-07)
- **Figure.** Field type `wg_figure` with its widget and formatter, the
  `apex_widgets:figure` component and the `wg_figure_bundle` paragraph type.
  A source URL other than an absolute http(s) address, and a date that does
  not exist, are refused at validation. (2026-10-07)
- **Spec sheet.** Field type `wg_definition`, the
  `apex_widgets:definition-list` component and the `wg_spec_bundle`
  paragraph type: all rows as one definition list. (2026-10-07)
- **Before and after.** The `apex_widgets:compare` component and the
  `wg_compare_bundle` paragraph type, built on `wg_figure`. (2026-10-07)
- **On this page.** Block `wg_on_this_page`, listing the page's visible,
  titled paragraphs bundles sections, with a scroll-spy that marks the
  section in view. (2026-10-07)
- **Timeline.** Field type `wg_milestone` (calendar date, text, optional
  state) with its widget and the `wg_timeline` formatter, the
  `apex_widgets:timeline` component and the `wg_timeline_bundle` paragraph
  type. Dates are checked at save and again at render; the shared
  `wg_date` date format replaces `wg_source_date`. (2026-10-07)
- **Date status.** Formatter `wg_date_status` for date and date-range
  fields ("Opens in 23 days", "Closing soon", "Ended") with the
  `apex_widgets:date-status` component; each render's max-age expires at
  the next change of wording. (2026-10-08)
- **On this page options.** Block settings `wg_toc_orientation` (column or
  wrapping row), `wg_toc_sticky` and `wg_toc_heading_level`; values that
  arrive by import without the form fall back to the defaults.
  (2026-10-08)
- **Previous and next page.** Block `wg_menu_pager` with the
  `apex_widgets:menu-pager` component: previous/next links in a menu's
  order (siblings, or the whole menu depth first), built on core's menu
  tree with its access checks. (2026-10-08)
- **Link list and steps (batch 1 of the new parts, 2026-11-04).** Field
  type `wg_entry` (label, optional link, optional note, optional tone) with
  its widget and the `wg_entry_list` formatter; paragraph type
  `wg_links_bundle` in five layouts (rows, chips, inline, legend, A to Z
  index) and `wg_steps_bundle` (one numbered list, stacked or connected);
  the `apex_widgets:links` and `apex_widgets:steps` components; shared tone
  colors in `css/tones.css`. Links are checked at save and again at
  render. Existing sites get the two types from
  `apex_widgets_post_update_link_and_steps_lists()`, through the new
  `OptionalConfigImporter` service; new sites from `config/optional`.
  Adds the core dependencies `link` and `options`. The constructor of
  `WidgetElementBuilder` has a new argument: rebuild the container.
- **Price tier (batch 2a, 2026-11-04).** Paragraph type `wg_tier_bundle`
  (name, price, unit, facts, note, link, featured), the `apex_widgets:tier`
  component and `css/tier.css`. A featured tier prints the word
  "Recommended"; the link needs a text and passes the URL policy at render.
  Existing sites get it from `apex_widgets_post_update_price_tier()`; new
  sites from `config/optional`. No constructor or service change.
- **Bar chart (batch 3a, 2026-11-04).** Paragraph type `wg_bars_bundle`
  (caption, column headings, rows of the `wg_figure` field, layout, formatted
  source), the `apex_widgets:bars` component and `css/bars.css`. Layouts: a
  bar table and one proportion bar (largest-remainder shares, always 100%).
  Every value is also text; bar lengths are step classes (5% steps), never
  inline styles. Existing sites get it from
  `apex_widgets_post_update_bar_chart()`; new sites from `config/optional`.
  Adds the core dependency `text`. No constructor or service change.
- **Search form (batch 3b, 2026-11-04).** Paragraph type `wg_search_bundle`
  (13 fields), the `apex_widgets:search` component, its template and
  `css/search.css`. A plain GET form to an internal results page: no token,
  no form_build_id, nothing read from the request, so the page stays
  cacheable. Constraints `wg_search_action` (internal page only, no query or
  fragment) and `wg_query_param` (parameter names), attached in
  `hook_entity_bundle_field_info_alter()`; both re-checked at render.
  New `UrlPolicy::isAllowedFormAction()`. `WidgetElementBuilder` gains the
  `UrlPolicyInterface` argument: rebuild the container after deploy.
  Existing sites get it from `apex_widgets_post_update_search_form()`; new
  sites from `config/optional`.
