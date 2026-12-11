# APEX Menu

Provides configurable menu block types for APEX theme including basic, standard,
sidebar, and mega menus. Every menu follows the W3C disclosure navigation
pattern, with its keyboard support built in.


## Table of contents

- Overview
- Requirements
- Installation
- Configuration
- Usage
- Accessibility
- Alignment rules
- Troubleshooting
- Changelog
- Maintainers
- License


## Overview

APEX Menu is part of the [APEX design
system](https://www.drupal.org/project/apex), a Drupal 11.3+ design system
providing region-aware tokens, runtime color schemes, accessibility, and
editorial controls.


## Requirements

<!-- APEX-DERIVED: requirements -->
- Drupal core `^11.3 || ^12`
- PHP 8.3+
- `drupal:block`
- `apex:apex`
- `apex:apex_theme_settings`
<!-- /APEX-DERIVED -->


## Installation

```bash
composer require drupal/apex
drush en apex_menu
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module declares **32 settings** under `block.settings.apex_menu_block:*`. The full list with types, labels and defaults is `config/schema/apex_menu.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage

See the [APEX documentation hub](https://apex.flashwebcenter.com) for end-to-end
usage, screenshots, and integration examples.


### Fold a sidebar menu on small screens

A long sidebar menu sits above the page content on a phone and pushes it
down. With **Fold on small screens** checked (block settings, Extra Features
tab, sidebar type only; setting `menu__sidebar_fold_on`, off by default),
the menu is closed behind one button below the block's breakpoint. The
button shows the block title when the title is displayed, otherwise
"Section menu". It is a disclosure button (`aria-expanded`,
`aria-controls`), and Escape inside the open menu closes it and returns
focus to the button. From the breakpoint up the button is not shown and
the menu is open as usual. Without JavaScript the menu stays open.


## Accessibility

Every APEX menu, of every type and mode, is a **disclosure navigation** as the
W3C ARIA Authoring Practices Guide (APG) recommends for site navigation: plain
lists of links, and a button with `aria-expanded` and `aria-controls` that
shows and hides each submenu. No menu, menubar or menuitem roles are used,
because site navigation does not provide the application-menu behavior those
roles promise to assistive technology. There is no setting to switch any of
this on; it is how the menu works.

| Key | What it does |
|---|---|
| Tab / Shift+Tab | Moves through the top-level links and buttons, and through an open submenu |
| Enter / Space on a button | Opens or closes its submenu |
| Escape | Closes the open submenu and returns focus to its button; on a small screen, a second Escape closes the menu |
| Down / Right, Up / Left | Next and previous item in the current group; Down on an open button enters its submenu (mirrored in right-to-left text) |
| Home / End | First and last item of the current group |

- Moving focus out of an open dropdown closes it.
- A submenu shown by mouse hover can be dismissed with Escape (WCAG 1.4.13).
- Keyboard focus alone never opens a submenu, so a button's `aria-expanded`
  always matches what is on screen.
- Every link and button has a visible focus ring.

Source: [APG disclosure navigation with top-level
links](https://www.w3.org/WAI/ARIA/apg/patterns/disclosure/examples/disclosure-navigation-hybrid/).
`ApexMenuOutputTest::testMarkupIsDisclosureNavigation` pins the markup for every
menu type.


## Alignment rules

"Start" is the left in a left-to-right language and the right in a
right-to-left one; "end" is the opposite.

| Menu type | Large screen: top level | Large screen: children | Small screen |
|---|---|---|---|
| Basic (no small-screen mode) | Centered | Start | Same as large |
| Standard | Centered | Start | Start |
| Mega | Centered | Start | Same as Standard |
| Sidebar | Start | Start | Start |

- **Centered top level** is the default of the block's "Menu alignment"
  setting (start, center, end or justify). Sidebar has no such setting.
- **Hamburger (Standard and Mega, small screen):** at the end of its bar,
  at least 44px tall, with block padding above and below the icon.
- **Dropdown arrow:** always centered in its box. Every kind of parent, a
  button alone or a link with its own toggle, uses the same box at the
  item's end, so all arrows line up in one column at every level.


## Troubleshooting

**The keyboard does not work in the menu.** Check the behavior against the
table under Accessibility first. Keyboard support was once an opt-in
menubar script that was broken in many independent ways at once; it was
replaced by the disclosure navigation described above.

**The lesson for anyone changing this module: a keyboard defect here is rarely
one defect.** Fixing the symptom you can see routinely leaves three you cannot.
Test the whole interaction (open, enter, move, exit, dismiss) on every menu
type and both modes, not the key you were told about.

**Hover mode ignores a setting the form offers.** It used to be offered a speed
it ignored. If a control appears for hover mode and does nothing, check whether
hover mode reads it at all before assuming a value problem.

**A console command from the debug field does nothing.** The field once
advertised two commands and **neither existed**. `ApexMenuDebugCommandDriftTest`
pins the advertised names against the ones that are actually registered.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
