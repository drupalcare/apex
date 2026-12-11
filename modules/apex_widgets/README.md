# APEX Widgets

Content widgets an editor places on a page: a figure with its source, a
before-and-after comparison, a definition list and an on-this-page navigation
block, plus a link list and a numbered steps list. Every name the module creates
inside Drupal starts with `wg`, so a site builder can tell at a glance which
paragraph types, fields and blocks it owns.


## Table of contents

- Overview
- Requirements
- Installation
- Configuration
- Usage
- Layout rule
- Troubleshooting
- Changelog
- Maintainers
- License


## Overview

APEX Widgets is part of the
[APEX design system](https://www.drupal.org/project/apex), a Drupal 11.3+
design system providing region-aware tokens, runtime color schemes,
accessibility and editorial controls.

The widgets fill gaps the suite does not already cover. Before each one was
built, the paragraph bundles, the Views display formats and core were checked
for an existing equivalent; anything that was an option on an existing
feature was handed to that feature's owner instead of being rebuilt here.

Names follow one rule: things created inside Drupal start with `wg_`
(paragraph types `wg_<name>_bundle`, fields `wg_<group>_<name>`, plugins and
blocks `wg_<name>`); front-end names start with `apex-wg-`; JavaScript
behaviors start with `apexWg`. `WgPrefixDriftTest` enforces it.


## Requirements

<!-- APEX-DERIVED: requirements -->
- Drupal core `^11.3 || ^12`
- PHP 8.3+
- `apex:apex`
- `paragraphs:paragraphs`
- `drupal:link`
- `drupal:options`
- `drupal:text`
- `drupal:image`
- `drupal:datetime_range`
<!-- /APEX-DERIVED -->


## Installation

```bash
composer require drupal/apex drupal/paragraphs
drush en apex_widgets
```


## Configuration

<!-- APEX-DERIVED: settings -->
This module declares **39 settings** under `field.formatter.settings.wg_figure_default`. The full list with types, labels and defaults is `config/schema/apex_widgets.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->

That count is the keys of every mapping in the schema file together: the
figure formatter's `arrangement`, the two field types' default-value
properties and the on-this-page block's two call-to-action keys. None of
them is a site-wide setting.

The one site-wide settings object is `apex_widgets.opening_hours`, the
weekly opening hours (see *Opening hours* under Usage). It is edited at
**Configuration > Content authoring > Opening hours**
(`/admin/config/content/opening-hours`), which needs the restricted
permission *Administer opening hours* (`administer apex widgets opening
hours`). Grant it only to roles trusted to change what every visitor reads
as the place's hours; no other permission, including *Administer site
configuration*, opens that page.

`ApexWidgetsDefaults` owns every default, limit and name prefix; the config
schema, the plugins and the field storage derive from it.


## Usage

**Paragraph types:** add them inside a page's paragraphs field, or inside
a paragraphs bundles grid or column, which accept any paragraph type:

Every widget has the CSS Classes field (from Paragraphs Bundles): the classes
you type are added to the widget's outer element, so one theme rule can style
them all.

- **Figure** (`wg_figure_bundle`): one number with its prefix, unit, label
  and optional source link and date. A row of figures is a grid of these.
  The source link is checked again every time it is shown, so a value
  stored without validation (sync, migration) never becomes a link. The
  date is shown with the `wg_date` date format (*Regional settings
  > Date and time formats*; default `j F Y`).
- **Spec sheet** (`wg_spec_bundle`): term and description rows as one
  definition list, with an optional title and note.
- **Before and after** (`wg_compare_bundle`): one measure before and after a
  change, with an optional third value such as a target.

- **Timeline** (`wg_timeline_bundle`): dated milestones in the order
  entered, each with what happens and an optional state (open, closed,
  done) printed as a word, for deadlines, on-sale dates and history.

- **Link list** (`wg_links_bundle`): labeled entries, each with an optional
  link, note and tone, in one of five layouts: rows, chips, an inline strip,
  a legend (a swatch in the entry's tone) or an A to Z index (a letter bar
  plus one heading per letter; letters with no entry are plain text, and
  entries are sorted in the site language when the PHP intl extension is
  present). Several groups are several link lists inside a grid or column
  bundle. A link may be a content item (autocomplete), a path starting
  with `/` or an `http(s)` address; it is checked at save and again every
  time it is shown, and a link that fails renders as plain text.
- **Steps** (`wg_steps_bundle`): steps in order as one numbered list (`ol`),
  each with a title, an optional text and an optional link; stacked, or
  connected with an arrow between steps.
- **Price tier** (`wg_tier_bundle`): one tier with a name (the heading), a
  price with an optional unit, a list of facts, an optional note and an
  optional link (its text is required). A featured tier prints the word
  "Recommended", never color alone. A row of tiers is a grid bundle of these.
- **Bar chart** (`wg_bars_bundle`): rows of a label and a number (the Figure
  field), as a bar table (one bar per row, each against the largest) or one
  proportion bar split by each row's share. Every value also shows as text,
  in a real table or a legend, and the bars are decoration. A value that is
  not a plain number (`21,400`, `3.2`) shows as text with no bar. Bar lengths
  round to steps of 5% and are classes in `css/bars.css`, never inline
  styles. Optional caption, column headings and a formatted source note.
- **Search form** (`wg_search_bundle`): a search box that sends the visitor
  to a results page on this site (the Search page, required: a path such as
  `/program-finder` or a content item; never a web address, never a `?` or
  `#`). That page's own filters (a View's exposed filters) do the search;
  the form stores nothing. Optional title, lede, keyword label and
  placeholder, a choice list (label, parameter and options: the term is the
  value sent, the description the text shown; "Any" is added first) and
  shortcut buttons (a heading, a parameter and one shortcut per line, each
  a button that searches for its own text). Parameter names must start with
  a letter and use only letters, numbers, `-` and `_` (32 at most); the
  keyword parameter defaults to `keys`. Every control has a real label; the
  search page and the parameter names are checked on save and again when
  the form is shown.
- **Product frame** (`wg_frame_bundle`): a text picture of a software screen
  for a product page: a title bar (window title), a search bar (text, up to
  6 chips and up to 3 buttons) and a record of name and value rows with an
  optional status and caption. The record is required; without a row nothing
  shows. It is an illustration, not a screenshot: chips and buttons are
  plain text, nothing in it is a link or a control, and the caption should
  say so. Plain `<figure>` with a `<dl>`; the title bar is decoration.
- **Quote** (`wg_quote_bundle`): one quotation as a `<figure>` with a
  `<blockquote>`, and a caption with the name, role and an optional link.
  The quote text is required; without it nothing shows. An optional picture
  (alt text required) or, without one, a monogram of the name's initials
  (decoration, hidden from assistive technology). Needs the core Image module.
- **Event dates** (`wg_dates_bundle`): a required date range shown as day
  tiles (number and weekday, each a `<time>`), the month and year, and an
  optional place. Up to 7 days show one tile each; a longer range shows its
  first and last day. Needs the core Datetime Range module. Compose a hero
  with a two-columns bundle: these dates left, a simple bundle with the
  heading, text and links right.

The spec sheet, comparison, link list, steps, price tier and search form
headings follow the outline: h2 when the paragraph sits directly on the page, h3
when it is nested inside another paragraph (a section, column or grid).

**Field types:** `wg_figure`, `wg_definition`, `wg_milestone` and
`wg_entry` can also be added to any content type, with the *Figure*,
*Definition list*, *Timeline* and *Link list* formatters. Dates are shown with
the `wg_date` date format.

**Formatter:** *Date tiles* (`wg_date_tiles`) on any date or date range
field shows the same day tiles as the Event dates paragraph (up to 7 days as
tiles, a longer range as its first and last day).

**Formatter:** *Date status* (`wg_date_status`) on any date or date range
field shows the current state: "Opens in 23 days", "Open", "Closes in 4
days", "Closing soon" (from 7 days before the end; configurable) or
"Ended". The wording is computed on the server and each render expires at
the next change. A date-only end counts the whole last day.

**Block:** *On this page* (`wg_on_this_page`) lists the current node's
titled paragraphs bundles sections, linking to the id each section already
carries. It needs paragraphs bundles for those ids, shows only sections the
visitor may see, renders nothing with fewer than two, and accepts an
optional call-to-action link. The block label is printed inside the
navigation as its h2 heading and names it (`aria-labelledby`), so the
block's own title is hidden by default. Block settings choose a column or
a wrapping row of links (chapter bar), whether it stays in view while the
page scrolls (below the header, at `--apex-scroll-offset`), and the heading
level. Linking headings inside one section is not built: those headings
carry no id today (WIDGET-CATALOGUE.md W05, needs design).

**Block:** *Previous and next page* (`wg_menu_pager`) links the pages
before and after the current one in a chosen menu: among its siblings, or
through the whole menu in reading order. Only pages the visitor may see are
stepped through; at the first and last page only one side shows.

**Block:** *Date strip* (`wg_date_strip`) shows Today, Tomorrow and the next
days (3 to 7 in all, default 5) as links to a listing page on this site, each
with `?<parameter>=YYYY-MM-DD` added (the parameter defaults to `date`). The
listing's own filter reads it; this block stores nothing. The listing page is
required and must be a path starting with `/` (no web address, `?` or `#`);
the parameter must start with a letter and use only letters, numbers, `-`
and `_`. The day named in the address carries `aria-current="true"`. The
block expires at the next midnight in the timezone Drupal uses for the
visitor, and varies by timezone, path and that one query argument, so
"Today" is never stale. Core's Internal Page Cache ignores max-age (see
Troubleshooting).

**Block:** *Opening hours* (`wg_opening_hours`) shows the site's weekly
opening hours, set once on the Opening hours settings page: per day closed
or an opening and closing time (24 hour clock, closing later than opening
on the same day; hours past midnight are not supported), the minutes before
closing that count as "closing soon" (0 to 240, 0 turns it off, default
30), the timezone of the hours (default: the site timezone; never the
visitor's) and optional plain-text notes. Every day starts closed, and the
block shows nothing until at least one day is open. Each placement chooses
a display:
- *Today*: one sentence ("Open today until 6pm.", "Open today until 6pm.
  Closing soon.", "Closed now. Opens tomorrow at 10am.", "Closed today.
  Opens Friday at 10am."), the notes, and an optional button with a label
  and a path on this site starting with `/`. The block expires at the next
  change of state or the next midnight, whichever is first.
- *Week*: the hours as a description list in the order of the site's first
  day of the week, neighbouring days with the same hours joined ("Tuesday
  to Thursday"), then the notes. Cached until the hours change.
Both displays read the same settings, so they cannot disagree. The block's
title is its heading. A block has no CSS Classes field: give the wrapper a
class through the block placement (block_classes) and style under it.

The widget styling and the on-this-page scroll-spy load only under
`apex_theme` or a theme based on it. Under any other theme the content still
renders, as plain semantic markup, without them.


## Layout rule

Every widget paragraph template (`templates/paragraph--wg-*-bundle.html.twig`)
must print its output inside `<div class="pb-content__full">` within
`{% block content %}`. That is the wrapper Paragraphs Bundles (PB) prints for
its own blocks, so PB's layout rules and the node width rules (for example
`.node--view-mode-full .pb-content__full:not(.pb-width-own)`) apply to the
widget and it lines up with the PB sections around it. Do not add new CSS to
reproduce the width.

`.pb-ui-inner` is not used. It brings PB's text and link colour contract
(`.paragraphs-bundles .pb-ui-inner :where(h2, a)`), which repaints the
widget's own headings and links.

A new widget template without the wrapper fails `WidgetLayoutWrapperDriftTest`
(tests/src/Unit), which reads every `paragraph--wg-*-bundle.html.twig`.


## Troubleshooting

**The module cannot be uninstalled.** Core refuses to uninstall a module
while any field of a field type it provides exists, even an empty one. The
module's own paragraph types use those types, so delete the Figure, Link list,
Steps, Price tier, Bar chart, Search form, Product frame, Quote, Event dates,
Spec sheet, Before and after and Timeline paragraphs and their paragraph types
(or their `wg_content_*` fields), run cron so the deleted fields are purged,
then uninstall. Rolling back therefore means deleting widget content.

**The spec sheet or comparison fields have no effect in Manage display.**
Each of those paragraph types renders its fields together as one widget, so
the fields are hidden in the display on purpose. Override the template
`paragraph--wg-spec-bundle.html.twig` or
`paragraph--wg-compare-bundle.html.twig` in a theme to change the markup.

**A date status, the date strip or the opening hours sentence is stale for
anonymous visitors.** Core's Internal Page Cache module stores whole pages for
anonymous visitors and does not honor a render's max-age (core issue 2352009),
so with it enabled the sentence changes only when the page cache is cleared.
Dynamic Page Cache and render caching do honor it. Needs checking on each site
that enables page_cache.

**On this page shows nothing.** It needs a node page, paragraphs bundles,
and at least two published sections with a title. Only paragraph types
paragraphs bundles manages are listed, because only those carry the section
id a link can jump to.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the
[APEX design system](https://www.drupal.org/project/apex).
