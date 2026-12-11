# APEX Menu Badge

Adds customizable badges (New, Updated, Sale, etc.) to menu items with automatic
expiration and styling options.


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

APEX Menu Badge is part of the [APEX design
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
drush en apex_menu_badge
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module declares **6 settings** under `apex_menu_badge.settings`. The full list with types, labels and defaults is `config/schema/apex_menu_badge.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage

See the [APEX documentation hub](https://apex.flashwebcenter.com) for end-to-end
usage, screenshots, and integration examples.


### Badges that change with time

A badge with an expiry date, and the automatic New and Updated badges, switch on
or off by the clock. The menu's render cache entry therefore carries a max-age
that ends at the next change (and the tags `config:system.date` and `node:N` for
what the badge read), so the badge appears or disappears on the first request
after its time, with no cache clear. This holds for logged-in views (render
cache and Dynamic Page Cache) and for any site without Internal Page Cache.
Anonymous pages behind Internal Page Cache ignore max-age in core (drupal.org
issue 2352009), so an anonymous visitor can still see a stale badge until a
cache tag is invalidated: a menu link, node or config save, or a cache clear.


## Troubleshooting

**A conditional field shows when it should be hidden.** This is the one worth
knowing. **Both forms' `#states` named the form ID instead of the field**, so
the selector matched nothing and **nothing was ever gated**. Every conditional
field showed unconditionally. It does not look like a bug: it looks like
conditional visibility was never configured. `StatesSelectorAssertionTrait`
pins the selectors now. **If a `#states` rule appears inert, check what the
selector actually matches before checking the condition.**

**A badge with an expiry date never expires.** It used to not: the expiration
check read a different key than the one the value was stored under. **Nothing
errored. The badge simply stayed.** A read/write key mismatch is silent by
construction, which is why it survived.

**A badge appears with the wrong text or color.** `$item['badge']` had several
writers, so the last one to run decided the result. There is one writer now;
a disagreement is a bug.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
