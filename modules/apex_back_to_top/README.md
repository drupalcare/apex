# APEX Back to Top

An accessible back-to-top button with an optional scroll-progress ring. Its
position, shape, colors and appearance threshold are set in the active theme's
settings, so a site builder configures it without touching code.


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

APEX Back to Top is part of the
[APEX design system](https://www.drupal.org/project/apex), a Drupal 11.3+
design system providing region-aware tokens, runtime color schemes,
accessibility and editorial controls.

The button appears once the visitor has scrolled past a configurable distance
and returns them to the top of the document. The optional progress ring shows
how far through the page they are; the ring is on by default and can be
turned off in the theme settings. Both respect
`prefers-reduced-motion`, and the button is reachable and operable from the
keyboard.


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
drush en apex_back_to_top
```


## Configuration

Settings live under the active theme, at
`/admin/appearance/settings/<theme>`, in the **Back to top** section. There is
no separate module configuration form. The button belongs to the theme's
chrome, so it is configured where the rest of the chrome is.

`BackToTopDefaults` owns every default value and every bound. The config
schema, the settings form and the decision service all derive from it, so a
bound is changed in one place.

<!-- APEX-DERIVED: settings -->
This module declares **20 settings** under `apex_apex_back_to_top.theme_settings`. The full list with types, labels and defaults is `config/schema/apex_back_to_top.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage

Enable the module and the button is placed automatically; there is no block to
position and no template to edit. To change when it appears, adjust the scroll
threshold in the theme settings. See Troubleshooting for what that setting
actually controls, which is not what most people expect.


## Troubleshooting

**The button appears almost immediately however high I set the threshold.**
The threshold is not a number the JavaScript compares a scroll offset against.
A sentinel element is injected whose *height is* the threshold, and visibility
is whatever an `IntersectionObserver` reports about that element. Anything that
collapses the sentinel's box collapses the threshold with it. A previous
`overflow: clip` on its wrapper reduced the observed rectangle to zero height
and the button appeared at roughly 54px of scroll no matter what the setting
said. **If the setting appears to do nothing, inspect the sentinel's computed
height before suspecting the setting.**


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the
[APEX design system](https://www.drupal.org/project/apex).
