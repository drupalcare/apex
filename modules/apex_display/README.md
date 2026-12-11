# APEX Display

Provides region visibility controls for grouped regions (top, bottom, footer).
Allows showing regions on all pages, homepage only, or all pages except home.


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

APEX Display is part of the [APEX design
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
drush en apex_display
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module declares **7 settings** under `apex_apex_display.theme_settings`. The full list with types, labels and defaults is `config/schema/apex_display.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage

See the [APEX documentation hub](https://apex.flashwebcenter.com) for end-to-end
usage, screenshots, and integration examples.


## Troubleshooting

**Hiding a region does nothing.** That was a real defect and the shape to
recognize: **the settings existed, were saved, were shown back in the form, and
nothing read them.** A feature you can configure and watch do nothing is this
suite's most common defect class, which is why `RegionVisibilityRenderTest`
asserts the rendered page rather than the stored value.

**Pressing Space does not scroll the page.** It used to not, on 16 links per
page: the module was intercepting the key. **Space is how a keyboard user
scrolls**, so an interception like this removes ordinary navigation rather than
adding a shortcut. If a key stops behaving normally over this module's markup,
that is a bug and not a feature.

**A clickable-image or file-extension icon is in the wrong place.** One icon
position value was one no browser accepts, so it positioned nothing at all.
Check the computed style rather than the setting.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
