# APEX Form

Provides form styling for APEX theme. Handles views exposed forms, comment
forms, and field display layout system for label/items positioning.

On APEX pages it also adapts CKEditor 5: the editor takes the colors of the
region it sits in, writes in the page's own font family, size and line
height, and lists accessibility suggestions after the editor.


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

APEX Form is part of the [APEX design
system](https://www.drupal.org/project/apex), a Drupal 11.3+ design system providing
region-aware tokens, runtime color schemes, accessibility, and editorial
controls.


## Requirements

<!-- APEX-DERIVED: requirements -->
- Drupal core `^11.3 || ^12`
- PHP 8.3+
- `apex:apex`
- `apex:apex_theme_settings`
<!-- /APEX-DERIVED -->


## Installation

```bash
composer require drupal/apex
drush en apex_form
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module declares **21 settings** under `apex_apex_form.theme_settings`. The full list with types, labels and defaults is `config/schema/apex_form.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage

See the [APEX documentation hub](https://apex.flashwebcenter.com) for end-to-end
usage, screenshots, and integration examples.


### CKEditor 5 on APEX pages

Everything below applies only when the active theme is `apex_theme` or one of
its sub-themes; admin themes (Gin, Claro) keep core's editor.

- **Typography.** CKEditor's content style sheet is un-layered and sets
  `.ck-content` to Helvetica, `medium` and 1.5 through `--ck-content-*`
  variables. `css/components/apex-form-ckeditor5.css` sets those three to
  `initial` on the editor, so the text inherits the page's own values from
  `apex_typography` and `apex_font`. Nothing is restated.
- **Accessibility helper.** An always-on CKEditor 5 plugin
  (`apex_form_a11y_helper`, `elements: false`, so no text format changes)
  lists suggestions in a plain list after the editor (named in the
  editable's `aria-describedby`): an empty heading, content that starts
  below H2 or skips a heading level, a link with no text, a link whose text
  is vague ("click here", "here", "read more", "more") or a bare web
  address, a table with no header cells, an APEX callout that does not
  start with a bold label, and a paragraph, list item or table cell holding
  only an icon. A change in the number of
  suggestions is announced once, with the field label; opening the editor
  announces nothing. Image alternative text is left to core's image plugin.
  It never changes the content and never blocks saving.
- **Content styles.** Nine styles for core's CKEditor 5 Style plugin, listed
  once in `src/Editor/ApexContentStyles.php`: lead paragraph; callout info,
  success, warning and danger; button link primary and secondary; accent and
  small text. Lead, small text and the primary button link apply
  apex_theme's own classes (`apex-text-lead`, `apex-text-small`, `button`);
  `css/components/apex-form-content.css` paints the rest from the region and
  status color tokens, and loads only on APEX pages: with the front-end
  editor, and with formatted text that uses one of its classes. A callout's
  color is an extra cue only; start it with a bold label ("Warning:"), which
  the accessibility helper asks for when it is missing. Offering the styles
  on a text format is a separate, explicit step.
- **Icons in text.** An "Icon" toolbar button places an icon in the text,
  stored as `<apex-icon name="home"></apex-icon>` (the pattern of core's
  `<drupal-media>`). The icons are the SVG files in the active theme's
  `wysiwyg-icons/` folder and its base themes' (file name = icon name; a
  sub-theme file replaces its parent's of the same name). apex_theme ships
  24 Google Material Symbols. Clear caches after adding files. The "Show
  APEX icons" filter renders the sanitized SVG with
  `class="apex-wysiwyg-icon"`, sized 1em, so an icon is as big as the text
  around it under automatic or fixed typography; an unknown name renders
  nothing, and under a non-APEX theme no icon renders. Icons are decorative
  (`aria-hidden`): the meaning stays in the words beside them. Arrows mirror
  in right-to-left text.


### Filter links box in the side regions

A "Filter links" box can sit at the top of three regions: Off-canvas
navigation, Sidebar First and Sidebar Second. Each region has its own
checkbox, off by default:

- Off-canvas navigation: theme settings, the region's own settings
  (`form__filter_nav_offcanvas_on`).
- Sidebar First and Sidebar Second: theme settings, Layout tab, Main
  container (`form__filter_sidebar_first_on`, `form__filter_sidebar_second_on`).

The box is a core search element, so it takes the theme's form styling. As
the visitor types, the region's blocks are hidden and the box lists every
link in the region whose text holds all the typed words, each with the menu
path above it ("Patterns › Hero › Coverline"). Clearing the box or pressing
Escape brings the blocks back as they were; menus keep their own open and
closed state. The number of matches is announced to screen readers, and the
Down and Up arrow keys move between the box and the results.

The box is added only when the region has content, and only under an APEX
theme. It is printed hidden and shown by its script, so a page without
JavaScript never shows a box that does nothing.


### Adding styles and icons to a text format

APEX never changes a text format by itself. On the edit form of Basic HTML
or Full HTML (`administer filters`), the "APEX styles and icons" box links to
**Add APEX styles**: it appends the styles, the Style and Icon buttons, turns
on the "Show APEX icons" filter after "Limit allowed HTML tags", and updates
the allowed HTML. **Remove APEX styles** takes back exactly what Add put in.

To do it by hand instead: on the format's edit form, enable "Show APEX
icons", order it after "Limit allowed HTML tags", and drag the Icon button
into the CKEditor 5 toolbar; core adds `<apex-icon name>` to the allowed
HTML.

**Uninstalling apex_form:** run **Remove APEX styles** on every format first
(or switch the filter off by hand). Core refuses to uninstall a module whose
filter is in use by a format, and existing `<apex-icon>` elements in content
then render nothing.


## Troubleshooting

**A message color I set is not the color the page shows.** This is the
module's worked example of a whole class of bug, and it is worth reading before
touching any CSS here. The four colors are declared **twice** and both
declarations are load-bearing: `MessageColorAnalyzerInterface::DEFAULT_*` is
the owner and fills the form; `apex_theme/css/components/messages.css` restates
them as a plain rule so messages stay readable when this module is not
installed at all. CSS cannot read a PHP constant, so the duplication is
structural.

**The override half broke because of the cascade, not the value.** The module
injected into `@layer apex.components` while the theme's copy is **un-layered**
— and **un-layered CSS beats every layer at any specificity**, because the
comparison stops at layer rank and never reaches the selector. All four pickers
were inert; a stored `#00ff00` computed as `#dc3545`.

**Both halves are pinned now.**
`FormStylingRenderTest::testTheMessageColorsAreUnlayeredSoTheOwnerSettingWins`
guards the override, and `MessageColorThemeDefaultsDriftTest` guards the
agreement. **The agreement matters as much as the override**: two copies
agreeing is what makes the form honest. Let them drift and the form shows a
color the site has never rendered: the form lying about current state, which
nothing anywhere reports.

**A dimension will not accept a value the form seems to allow.** The bounds
were once stated three times with two disagreeing. They have one owner now; a
rejected value that looks in range is a bug worth reporting.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.

The 24 icon SVGs in `icons/` are Google's Material Symbols under Apache-2.0
(`icons/LICENSE-APACHE.txt`); see [LICENSES.md](./LICENSES.md).
