# APEX Breadcrumb

Provides a breadcrumb builder that adds current page titles. Settings are
controlled via theme settings.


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

APEX Breadcrumb is part of the [APEX design
system](https://www.drupal.org/project/apex), a Drupal 11.3+ design system providing
region-aware tokens, runtime color schemes, accessibility, and editorial
controls.


## Requirements

<!-- APEX-DERIVED: requirements -->
- Drupal core `^11.3 || ^12`
- PHP 8.3+
- `drupal:system`
- `apex:apex`
- `apex:apex_theme_settings`
<!-- /APEX-DERIVED -->


## Installation

```bash
composer require drupal/apex
drush en apex_breadcrumb
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module declares **3 settings** under `apex_apex_breadcrumb.theme_settings`. The full list with types, labels and defaults is `config/schema/apex_breadcrumb.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage

See the [APEX documentation hub](https://apex.flashwebcenter.com) for end-to-end
usage, screenshots, and integration examples.


## Troubleshooting

**A renamed node keeps showing its old title in the breadcrumb.** This is the
failure mode to know, because nothing errors and nothing is logged.
`ENTITY_ROUTES` maps each route to the route-parameter name the builder passes
to `getParameter()`. **A wrong-but-non-empty name satisfies every obvious
test**. Measured 2026-08-21, setting `'entity.node.canonical' =>
'nodeAUDITPROBE3'` left Unit green (14 tests) and Kernel green (1 test), while
`getParameter()` returned NULL, no cache tag was added, and the breadcrumb
shipped **without the node's cache tag**. The stale title then serves until
something unrelated invalidates the page.

`EntityRouteParameterNamesMatchCoreTest` pins the names against **core's own
canonical link templates**, read live from the entity type definition, so a
core rename fails the test instead of silently un-tagging the breadcrumb.
**Contrib entity types are skipped rather than assumed**. The test refuses to
pass by checking nothing.

**The scroll setting does nothing.** It used to. The feature had never
rendered a pixel. If it still appears inert, that is a bug worth reporting
rather than a configuration mistake.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
