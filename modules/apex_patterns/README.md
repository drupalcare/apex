# APEX Patterns

Apex patterns: a library of ready-made sections built from Paragraphs Bundles,
and a page that shows each one: its picture, a one-line summary and the modules
it needs.


## Table of contents

- Overview
- Requirements
- Installation
- Configuration
- Usage
- Troubleshooting
- Changelog
- Maintainers
- License


## Overview

APEX Patterns is part of the [APEX design
system](https://www.drupal.org/project/apex), a Drupal 11.3+ design system
providing region-aware tokens, runtime color schemes, accessibility, and
editorial controls.

A **ready-made section** (a *pattern*) is a widget with its settings and style
already chosen: a hero, a three-column band, a tabbed block. Each one has a
stable id such as `pbp.hero.photo`, a family, the exact tree of paragraphs it is
made of, and the classes that style it. The registry ships with the module as a
data file (`data/patterns.json`), checked against `data/patterns.schema.json`.


## Requirements

<!-- APEX-DERIVED: requirements -->
- Drupal core `^11.3 || ^12`
- PHP 8.3+
- `apex:apex`
- `apex:apex_blueprint`
- `drupal:media`
- `paragraphs_bundles:paragraphs_bundles`
- `paragraphs_bundles:paragraphs_bundles_apex`
<!-- /APEX-DERIVED -->


## Installation

```bash
composer require drupal/apex drupal/paragraphs_bundles
drush en apex_patterns
```


## Configuration

The module stores no configuration. The only setting is the permission **View
the Apex patterns page**, which nothing grants by default.

<!-- APEX-DERIVED: settings -->
This module declares **no settings of its own**. Its schema file (`config/schema/apex_patterns.schema.yml`) is a documented placeholder, and the module stores nothing under its own keys.
<!-- /APEX-DERIVED -->


## Usage

**The Apex patterns page.** `/apex/patterns` is a standalone page built exactly
like `/apex/blueprint` and through the same code (apex_blueprint's document
service, head partial and style sheet): none of the site's theme, blocks or
scripts are on it. It has the title *Apex patterns* and one description line, a
jump list of the families, and every pattern as a compact card: a wireframe
drawn from the pattern's own paragraph tree, its name, one line, the modules it
needs and whether this site can use it. One closed *Details* block per card
holds when to use it, when not, an accessibility note and its classes. The page
needs an APEX theme (under any other theme it is a 404, like the blueprint page)
and wears the site's color scheme. Grant `view apex patterns` to the roles that
build the site. The page lists which Paragraphs Bundles modules are enabled, so
granting it to anonymous visitors tells them what your site runs.

**What "available" means.** A section is available when every paragraph type its
tree uses exists on the site. A section that is not available names the module
to enable. The owner of each paragraph type is read from the Paragraphs Bundles
files on disk, not from a list kept here.

**Translation.** Names, summaries, "use when", "avoid when" and accessibility
notes pass through `t()`. Because the registry is a data file, which translation
tools cannot read, `src/Service/Translation/PatternStrings.php` states each
string as a literal. After changing `data/patterns.json`, run `php
scripts/generate-pattern-strings.php`; a test fails until you do.

**Library data.** `data/patterns.json` also holds `library.groups` (the nine
groups the library page will show) and `components` (pieces that are not
sections: a button, a field, the breadcrumb; each names what renders it with
`source` and one of `element`, `block` or `bundle`). `data/samples.json` holds
neutral sample words and a list of sample image names, checked by
`data/samples.schema.json`. After changing it, run `php
scripts/generate-sample-strings.php` so the words reach `t()`. A pattern tree
never sets the 16 global Paragraphs Bundles style fields; a test fails if it
does.

**Using a pattern on a page: the node sets its own width.** A section is a
paragraph tree; on a site it lives inside a `pb_content` node. Every such node
sets its content width on the node itself, in the Paragraphs Bundles field
`pb_display_content_width` (`pb__nmw_800`, `pb__nmw_1024`, `pb__nmw_1280`,
`pb__nmw_1440`, `pb__nmw_1600`, `pb__nmw_1920`, `pb__nmw_2560`, or `pb__nmw_100`
for full width). Set it on every node, including nodes a script creates, and
never imitate a page width with theme CSS or a wrapper class. The library page
creates no node: it shows each sample at the width of the library's own content
area, so a section can look narrower or wider there than on a page whose node
asks for another width. Pages with a plain body and no sections (legal text,
403/404) are not `pb_content` nodes.

**A pattern's stage.** Each section in `data/patterns.json` names its preferred
stage: `stage: {width, ground}`. `width` is `open` (the ground reaches both
screen edges; words and pictures keep the content column) or `boxed` (the
ground is a panel inside the column). `ground` is `light`, `dark`, `accent` or
`tint`, all taken from the region's own colour roles, so each follows every
colour scheme. `dark` means inverted: the heading colour as the ground, which
turns light on an all-dark scheme. The classes are added to the section's root
`pb_display_css_classes` when it is inserted, from the one map `STAGE_CLASSES`
in `PatternTreeBuilderInterface`; never write them by hand. A section with no
stage is boxed on a light ground and adds no class. A section already saved on
a page keeps the classes it was saved with. The library lists sections grouped
by stage. `scripts/check-stage.py` checks the registry against the map and the
stylesheet.

**Library page.** `/apex/patterns/library` lists the nine groups;
`/apex/patterns/library/{group}` shows each item with a live sample built in
memory (never saved). `?region=<region>` shows the samples inside that region's
real wrapper classes; `/apex/patterns/library/{group}/preview` is the same list
with no site chrome, used by the width buttons (390, 768, 1440). Sample pictures
are drawn placeholders installed into `public://apex-patterns/samples/`; a site
may replace those files with its own photos under the same names. The library
has its own permission, `view apex pattern library` (plus `view media`),
separate from `view apex patterns`: a site can make the library public without
the patterns page, which lists the modules the site runs. Like `view apex
blueprint`, neither is granted by default.


**Pattern checks (release gate).** Run these before a release; each one fails
on a broken owner rule.
- `python3 scripts/check-stage.py`: every section has a stage, and the stage
  classes come only from `STAGE_CLASSES`.
- `python3 scripts/check-controls.py`: every section lists its `controls` and
  `serves`; no two sections share one control style or place for the same kind
  of control; every site type is served by at least eight sections.
- `python3 scripts/check-field-values.py <path to paragraphs_bundles>`: every
  value a tree sets on a list field is one of that field's allowed values (a
  value outside the list is saved as nothing).
- `scripts/pattern-fit-audit.js`, `scripts/pattern-control-audit.js` and
  `scripts/pattern-space-audit.js`: run in the browser on
  `/apex/patterns/library/{group}/preview` at 320, 390 and 1440 pixels wide.
  They report clipped or overflowing text and headings over three lines
  (fit), controls under 44 pixels or within 12 pixels of text (control), and
  empty bands above, inside or below a section (space).
- `scripts/pattern-control-style-audit.js`: same pages and widths; reports any prev/next, dots, play/pause or close style or place two patterns share.

- `scripts/check-pattern-pictures.py --original-size`: no pattern ships a
  picture at its original size (rule below). The pre-commit hook runs it
  whenever `data/patterns.json` is staged.

### Picture sizes (rule)

Every picture a pattern ships uses an APEX responsive image mode. Where a
responsive mode is not possible (a background image, or a plain image field no
formatter draws), it uses a fixed image style instead, such as `pb_wide_xxlg`.
No pattern uses `pb_original_size`. The one exception is the parallax
patterns, which keep their original-size picture by the owner's decision.

## Troubleshooting

**A section I expect is marked "Not available on this site".** The paragraph
type its tree uses is not installed. The card says which module to enable.

**The page shows the old list after an update.** Rebuild caches after deploying
a new version, as with any module update. The parsed registry is cached under
the data file's modification time, but the finished page and the map of which
module ships each paragraph type are cached until a rebuild.

**The page answers 403.** The permission is granted to nobody by default.

**The page answers 404.** The page needs an APEX theme as the default theme, as
`/apex/blueprint` does.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)

APEX Patterns is designed and built by [Flash Web
Center](https://www.flashwebcenter.com). Need a pattern made for your site? [Get
in touch](https://www.flashwebcenter.com).


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
