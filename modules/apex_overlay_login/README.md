# APEX Overlay Login

Provides a configurable overlay login block with accessibility support, focus
trap, and screen reader announcements.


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

APEX Overlay Login is part of the [APEX design
system](https://www.drupal.org/project/apex), a Drupal 11.3+ design system
providing region-aware tokens, runtime color schemes, accessibility, and
editorial controls.


## Requirements

<!-- APEX-DERIVED: requirements -->
- Drupal core `^11.3 || ^12`
- PHP 8.3+
- `apex:apex`
- `apex:apex_theme_settings`
- `drupal:user`
- `drupal:block`
<!-- /APEX-DERIVED -->


## Installation

```bash
composer require drupal/apex
drush en apex_overlay_login
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module declares **12 settings** under `block.settings.apex_overlay_login`. The full list with types, labels and defaults is `config/schema/apex_overlay_login.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage

See the [APEX documentation hub](https://apex.flashwebcenter.com) for end-to-end
usage, screenshots, and integration examples.


## Troubleshooting

**A validation message quotes a limit that is not the limit.** It cannot now —
the message derives its numbers from the same constants the validation reads
(`ApexOverlayLoginDefaults::RANGES`). **This is worth stating because a
hand-typed number inside an error message is a second copy of a bound, and it
is the copy nobody tests.** A user who is told "must be between 0 and 1000"
while the code enforces 2000 has been given a false answer by the one message
whose entire job is to be accurate.

**Trigger Text does not change the link.** It is applied **on the client**,
because that is where the link is. If it appears not to apply, check that the
JavaScript ran before checking the setting.

**This module is unusual and it is worth knowing why.** Its Stage 1 walk found
**thirteen settings, none of them inert**, and four defects underneath them
anyway. Most modules in this suite fail by having controls that do nothing;
this one failed by having controls that did the wrong thing. **"The setting
works" and "the setting is right" are different questions.**


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
