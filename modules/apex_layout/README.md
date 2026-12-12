# APEX Layout

Provides layout calculation and configuration services for APEX theme. Handles
region column layouts, responsive breakpoints, and mobile layout ordering.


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

APEX Layout is part of the [APEX design
system](https://www.drupal.org/project/apex), a Drupal 11.3+ design system
providing region-aware tokens, runtime color schemes, accessibility, and
editorial controls.


## Requirements

<!-- APEX-DERIVED: requirements -->
- Drupal core `^11.3 || ^12`
- PHP 8.3+
- `apex:apex`
- `apex:apex_theme_settings`
- `drupal:node`
<!-- /APEX-DERIVED -->


## Installation

```bash
composer require drupal/apex
drush en apex_layout
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module declares **22 settings** under `apex_apex_layout.theme_settings`. The full list with types, labels and defaults is `config/schema/apex_layout.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->

The per-content-type keys (`layout__{region}_{n}col_{type}`) are not in that
file: `ApexLayoutConfigSchema` generates one per content type from the global
`layout__{region}_{n}col` keys.


## Usage


### The `--apex-grid-dynamic` contract

Multi-column layouts for the `top`, `main`, `bottom` and `footer` containers
share one CSS rule instead of one rule per layout:

```css
.apex-<region>__inner.apex-grid { grid-template-columns: var(--apex-grid-dynamic, 1fr); }
```

(`LayoutCssGenerator::buildGridActivationCss()`). The value comes from the
module and is set inline by the theme:

1. `ApexLayoutHooks` calls `LayoutCalculatorInterface::calculateLayout()` for
   each container, which returns a class such as `apex-grid-2-1`, then passes
   it to `classToGridColumns()`. The result is the template variable
   `<container>_grid_columns`.
1. The theme's container partial prints that value as `--apex-grid-dynamic` in
   the `style` attribute of the grid element. `apex_theme` does this in
   `partials/_main-container.html.twig` and the other three container partials.
1. `classToGridColumns()` returns:
   - `apex-grid-2-1` as `minmax(0,2fr) minmax(0,1fr)`
   - `apex-grid-3` as `repeat(3,minmax(0,1fr))`
   - an empty string for `apex-grid-1` and for any class that is not
     `apex-grid-<n>[-<n>...]`. An empty value leaves the variable unset, so the
     `1fr` fallback applies.

The class comes from theme settings, which a config import can set freely, and
the result is printed into a `style` attribute. The shape check in
`classToGridColumns()` is the guard against appended declarations, so do not
build the value anywhere else. A theme that skips the inline variable gets a
single column.

For end-to-end usage and screenshots see the
[APEX documentation hub](https://apex.flashwebcenter.com).


## Troubleshooting

**A layout rule wins or loses when it should not.** The generated CSS must stay
**inside its cascade layer**. Escaping the layer does not produce an error. It
produces a rule that beats things it should lose to, which looks like a
specificity problem and is not. Check the `@layer` the declaration landed in
before adjusting selectors.

**A header preset renamed in `apex_style` silently stops matching here.** It
used to: the preset name is shared across two modules and **nothing compared
them**, so a rename in one left the other pointing at a name that no longer
existed, with no test going red. That is pinned now. **When you rename anything
shared with `apex_style`, expect this test to be the one that catches you.**

**A megamenu option appears in one place and not another.** The two megamenu
rosters are **one list written twice**, and they are pinned to each other. If
they disagree, it is a bug rather than a configuration difference.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
