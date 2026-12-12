# APEX Table

Configurable table styles for APEX theme. Separate settings for Views tables,
content tables, and system tables with striped, bordered, hover, and compact
options.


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

APEX Table is part of the [APEX design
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
drush en apex_table
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module declares **21 settings** under `apex_apex_table.theme_settings`. The full list with types, labels and defaults is `config/schema/apex_table.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage

See the [APEX documentation hub](https://apex.flashwebcenter.com) for end-to-end
usage, screenshots, and integration examples.


## Troubleshooting

**A table setting is ticked and nothing changes.** Two settings here were
exactly that. `TableCssVariableContractDriftTest` pins which variable each
setting feeds, so an inert control is now a red test rather than a discovery.

**A color comes out as the theme's default however I set it.** The
header-background once carried inline `var(--x, fallback)` defaults: **a
second copy of a value `apex_theme` already declares**. Each fallback is an
unpinned duplicate free to drift. The theme's declaration is the fallback;
this module emits only what the owner actually changed.

**A test covering this module passed while the defect was live.** That happened
here, and it is worth stating: **the test that named the defect was passing
because its FIXTURE could not fail.** A control case that cannot produce a
different answer proves nothing, however green it looks. If you add a test
here, check that its fixture can express the failing state.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
