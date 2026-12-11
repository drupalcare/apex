# APEX Overlay Search

Provides a slide-down search overlay container with configurable settings.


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

APEX Overlay Search is part of the [APEX design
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
drush en apex_overlay_search
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module declares **18 settings** under `apex_apex_overlay_search.theme_settings`. The full list with types, labels and defaults is `config/schema/apex_overlay_search.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage

See the [APEX documentation hub](https://apex.flashwebcenter.com) for end-to-end
usage, screenshots, and integration examples.


## Troubleshooting

**A dimension is rejected even though the form offered it.** This module holds
**the one measured case in the suite where the form and the schema actively
disagreed**. Not two copies drifting apart, but two rules
contradicting one another, so a value could be simultaneously legal and
illegal depending on which one you asked. `SchemaBoundDriftTest` pins them
together now.

**Do not hand-build a px/rem field here.** The module uses the **shared
dimension field builder**; the unit toggle, the conversion and the clamp all
live there. A locally re-implemented one drifts from the shared behavior the
first time either changes.

**A value looks clean in the form and wrong on the page.** Sanitization now
runs on **both** the write and the read path (SEC-05). A value sanitized only
on write is as safe as the least careful path that ever wrote it.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
