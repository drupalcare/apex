# APEX Menu Icon

Adds customizable SVG icons to menu items with position and size options.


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

APEX Menu Icon is part of the [APEX design
system](https://www.drupal.org/project/apex), a Drupal 11.3+ design system
providing region-aware tokens, runtime color schemes, accessibility, and
editorial controls.


## Requirements

<!-- APEX-DERIVED: requirements -->
- Drupal core `^11.3 || ^12`
- PHP 8.3+
- `apex:apex_menu`
- `drupal:menu_link_content`
<!-- /APEX-DERIVED -->


## Installation

```bash
composer require drupal/apex
drush en apex_menu_icon
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module declares **5 settings** under `apex_menu_icon.settings`. The full list with types, labels and defaults is `config/schema/apex_menu_icon.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage

See the [APEX documentation hub](https://apex.flashwebcenter.com) for end-to-end
usage, screenshots, and integration examples.


## Troubleshooting

**A setting on this page does nothing.** It probably did not, historically:
**the settings page had six controls and five of them were decorative.** Only
one did anything. That is the shape to expect here. The page looked complete
and configured almost nothing. If a control appears inert now, it is a bug
worth reporting rather than a misunderstanding.

**An item is marked as having an icon and no icon appears.** An unknown
position value rendered nothing while still marking the item `has-icon`, so the
markup claimed an icon that was not there. Check the stored position against
the allowed set.

**An icon renders differently depending on how it was saved.** Sanitization now
happens on **both** the write and the read path. A value sanitized only on
write is exactly as safe as the least careful path that ever wrote it, which
includes config imports and older releases.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
