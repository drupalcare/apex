# APEX Preloader

Full-page preloader with configurable spinner, timing, and visibility (hide
below viewport width).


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

APEX Preloader is part of the [APEX design
system](https://www.drupal.org/project/apex), a Drupal 11.3+ design system
providing region-aware tokens, runtime color schemes, accessibility, and
editorial controls.


## Requirements

<!-- APEX-DERIVED: requirements -->
- Drupal core `^11.3 || ^12`
- PHP 8.3+
- `apex:apex`
- `apex:apex_theme_settings`
- `drupal:filter`
<!-- /APEX-DERIVED -->


## Installation

```bash
composer require drupal/apex
drush en apex_preloader
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module declares **30 settings** under `apex_apex_preloader.theme_settings`. The full list with types, labels and defaults is `config/schema/apex_preloader.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage

See the [APEX documentation hub](https://apex.flashwebcenter.com) for end-to-end
usage, screenshots, and integration examples.


## Troubleshooting

**I changed the preloader style and old settings came back.** They used to:
**nine gated values outlived every style switch**, so switching styles left the
previous style's settings stored and switching back restored them. Rule 27a (
a toggle must delete what it gates) had never actually run in this module.

**The welcome message does not appear.** It renders through its stored text
format, or `basic_html` when none is stored; if that format is missing or
disabled, core shows nothing and logs a "Missing/Disabled text format" alert.

**A settings tab opens on the wrong pane.** `#default_tab` once named an id no
element carried, so it opened nothing. **The obvious fix named another module's
pane**: the id existed, just not here, which would have silently opened
someone else's tab. **An id that exists is not the same as an id that is
yours**; check which module owns the element before trusting the name.

**The overlay hides the page, so it carries a failsafe.** That is deliberate:
without one, a failure leaves the page locked behind an opaque overlay
permanently. If you change the show/hide path, keep the failsafe
(`apex_animation` guards the same hazard the same way and for the same reason).

**And it interacts with four other features.** The preloader is one of five
things answering "what happens between the click and the next page". Its
capture-phase click handler paints the overlay **before** navigation, which is
why view transitions photograph it at both ends and appear to do nothing. See
the feature register in the APEX git repository
(`docs/architecture/APEX-FEATURE-REGISTER.md`, not in the release package).


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
