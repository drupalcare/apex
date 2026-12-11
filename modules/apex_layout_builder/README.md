# APEX Layout Builder

Pre-built Layout Builder layout plugins using CSS Grid with APEX design tokens.
Provides 1-4 column grids, card, and media object layouts. Respects its own
configurable collapse breakpoint.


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

APEX Layout Builder is part of the [APEX design
system](https://www.drupal.org/project/apex), a Drupal 11.3+ design system
providing region-aware tokens, runtime color schemes, accessibility, and
editorial controls.


## Requirements

<!-- APEX-DERIVED: requirements -->
- Drupal core `^11.3 || ^12`
- PHP 8.3+
- `apex:apex`
- `apex:apex_theme_settings`
- `drupal:layout_builder`
<!-- /APEX-DERIVED -->


## Installation

```bash
composer require drupal/apex
drush en apex_layout_builder
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module declares **3 settings** under `apex_apex_layout_builder.theme_settings`. The full list with types, labels and defaults is `config/schema/apex_layout_builder.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage

See the [APEX documentation hub](https://apex.flashwebcenter.com) for end-to-end
usage, screenshots, and integration examples.


## Troubleshooting

**The settings form will not save and the value it objects to is one I never
typed.** That was the lockout, and it is the shape worth recognizing. When the
form's range and the schema's range disagree, a stored value legal per schema
but outside the form's bounds comes back as the field's default and fails
validation. **So the form becomes unsaveable and the only exit is editing
config directly.** The schema owns the bound now and the form derives it, so
the two cannot disagree.

**A layout's collapse behavior does not match the theme.** The collapse
default is read from the **default theme** rather than assumed, so a site whose
default theme differs from the admin theme gets the right value. If it looks
wrong, check which theme is default before checking the setting.

**A breakpoint differs between this module and `apex_block`.** It should not.
They share one owner. A disagreement is a bug.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
