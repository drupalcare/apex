# APEX Search

Design-system presentation for a Search API search page: facets, result
highlighting, a designed empty state, and a result summary line.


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

APEX Search is part of the [APEX design
system](https://www.drupal.org/project/apex), a Drupal 11.3+ design system
providing region-aware tokens, runtime color schemes, accessibility, and
editorial controls.

It styles a [Search API](https://www.drupal.org/project/search_api) search page
and deliberately owns very little: Search API renders through Views,
`apex_theme` already styles Views, and `apex_overlay_search` already owns the
search trigger and its overlay. What is left is the four things Views and Search
API leave undesigned: facet controls, the highlight mark, the zero-results state
and the result summary line. **Plus, since 2026-09-08, the search box itself**,
because core's `search_form_block` is not available once the suite decouples
from core Search and nothing else in the suite supplies one. See § Usage.


## Requirements

<!-- APEX-DERIVED: requirements -->
- Drupal core `^11.3 || ^12`
- PHP 8.3+
- `apex:apex`
- `apex:apex_theme_settings`
<!-- /APEX-DERIVED -->

Search API is **optional and detected at runtime**, never required. See
Troubleshooting for why.


## Installation

```bash
composer require drupal/apex
drush en apex_search
```

For a working search page, also install Search API and its database backend:

```bash
composer require drupal/search_api
drush en search_api_db apex_search
drush search-api:index
```


## Configuration

The settings live under **Appearance › APEX Theme › Search Presentation**, an
accordion holding three vertical tabs:

- **Results**: the summary line and the highlighted match.
- **Empty state**: the suggestions under a no-results message.
- **Facets**: styling for the optional Facets companion.

When Search API is not installed, or no index is enabled, the tabs are replaced
by a short explanation of what to do. The settings only style a Search API
results page, so without one there is nothing for them to act on.


Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module declares **6 settings** under `apex_apex_search.theme_settings`. The full list with types, labels and defaults is `config/schema/apex_search.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage


### The search box

The module provides a block, **APEX search box** (`apex_search_form`), which
every APEX theme places in its `overlay_search` region. It is one field and a
submit that sends the visitor to the results page, and it reads that page's
path off the shipped view, so moving the view moves the box with it.

The block hides itself when no usable index is present, rather than offering a
box that leads to an empty page.


See the [APEX documentation hub](https://apex.flashwebcenter.com) for end-to-end
usage, screenshots, and integration examples.

Installed alongside Search API, this module ships a database server, a node
index and a search page at `/search` in `config/optional/`. The page's exposed
filter uses the identifier `keys`, which is what APEX's vertical sub-theme
finder components already post. Existing search forms keep working with no
change.


## Troubleshooting

**The status report says "Search API is not installed" and nothing renders.**
That is the designed behavior, not a fault. There is deliberately no
`search_api` dependency in this module's `info.yml`: Search API declares
`^10.3 || ^11` and ships no `^12`, so a hard dependency would drag this
module's own core range down to match, and a module narrower than the suite is
excluded from the `apex-full` recipe. The previous version of this module
pinned `^11.3` for the analogous reason, and on Drupal 12.0.0-alpha1
`drush recipe apex-full` aborted outright, installing nothing, because Drupal
validates the entire install list before it installs anything.

**The status report says "No enabled Search API index".** Search API is present
but has nothing to search. If you installed this module *after* Search API, the
index and search page it ships were applied for you and simply need indexing —
run `drush search-api:index`. If you installed it *before*, the optional config
was skipped and you can re-apply it by reinstalling this module.

**Results appear but the row styling does not.** The result rows are styled by
`apex_theme/search-result`, which this module's library depends on. That
style sheet targets `.apex-search-result`, and the shipped view sets that as its
row class. A hand-built search view will not have it. Add it under the view's
style settings.

**Search returns nothing even though the index reports 100 % complete.** The
tracker and the backend tables are separate: a tracker can be complete while
the tables it points at are empty, which happens if an index is deleted and
recreated without clearing `key_value` collection `search_api_db.indexes`. The
count that settles it is `SELECT COUNT(*)` on the backend table, not the status
report.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
