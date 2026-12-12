# APEX Off-Canvas

Provides configurable off-canvas navigation functionality for APEX theme
including position, animation, and width settings.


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

APEX Off-Canvas is part of the [APEX design
system](https://www.drupal.org/project/apex), a Drupal 11.3+ design system
providing region-aware tokens, runtime color schemes, accessibility, and
editorial controls.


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
drush en apex_off_canvas
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module declares **8 settings** under `apex_off_canvas.theme_settings`. The full list with types, labels and defaults is `config/schema/apex_off_canvas.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage

See the [APEX documentation hub](https://apex.flashwebcenter.com) for end-to-end
usage, screenshots, and integration examples.


## Troubleshooting

**A setting saves and nothing changes.** Five of eight settings were inert here
for exactly one reason, and it was not the values: **the module's defaults sat
in a layer the stored values could not outrank.** The fix was to move the
defaults into `@layer apex.tokens` so a stored setting wins. **When a setting
here appears inert, compare the layers, not the values.**

**The panel behaves oddly after several page loads in one session.** It used to
accumulate listeners: `detach()` left three bound to `document` as **anonymous
arrow functions**, so nothing held a reference and they could not be removed
even deliberately. Every re-attach added three more. They are tracked on an
`AbortController` now and aborted on detach.

**This module stands down when `apexPrimarySideMenu` exists.** That is
deliberate, and it means the scrim it would otherwise create is never built on
such a site. If you are debugging an overlay that is not in the DOM, check
whether this module is standing down before assuming it is broken.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
