# APEX Theme Test Kit

DEVELOPMENT ONLY. Do not enable in production. Builds a site that deliberately
contains every rendering situation a theme has to handle, so a release can be
swept before it ships.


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

Builds a site that deliberately contains every rendering situation a theme has
to handle, so a release can be swept before it ships. One codebase, Drupal 11
and Drupal 12.

**The map is [`docs/SCENARIO-MAP.md`](docs/SCENARIO-MAP.md)**: every scenario,
*why* each one is on the list, and its pass condition. This file is how to use
the thing; that one is what it is for.

---

⚠ **This module is development-only and must never be enabled on a production
site.** Installing it CREATES CONTENT: a content type, a vocabulary, fixture
nodes, views, a menu and a comment thread, and `tk:build` grants the
`access comments` permission. Nothing in APEX installs it for you: it is in its
own `APEX Development` package, it is not a dependency of any module, and it
appears in no recipe or install profile. `TestKitIsNeverAutoInstalledDriftTest`
fails if any of that changes.


## Requirements

<!-- APEX-DERIVED: requirements -->
- Drupal core `^11.3 || ^12`
- PHP 8.3+
- `drupal:node`
- `drupal:field`
- `drupal:text`
- `drupal:options`
- `drupal:link`
- `drupal:datetime`
- `drupal:image`
- `drupal:file`
- `drupal:taxonomy`
- `drupal:views`
<!-- /APEX-DERIVED -->


## Installation


### Quick start

```bash
drush pm:install apex_theme_test_kit -y
drush tk:build        # idempotent: safe to run repeatedly
drush tk:verify       # everything checkable without a browser
```

That creates a `tk_kitchen_sink` content type carrying every field type the site
provides, a three-level `tk_topics` vocabulary, **9 fixture nodes**, **5
views**, a **three-level menu**, and a **threaded comment set**.

⚠ **`tk:build` changes one site permission and says so on every run.** It grants
`access comments`, without which the comment thread renders nothing at all to a
visitor. This is a development fixture; never install it on a site serving real
traffic.


#### Tearing down

```bash
drush tk:reset --yes-really          # delete generated content, keep structure
drush tk:build                       # back to a known state
drush pm:uninstall apex_theme_test_kit -y   # ⚠ destroys the fixture content
```

---


## Configuration

This module has no theme settings of its own. It is driven by its Drush
commands rather than by configuration.

<!-- APEX-DERIVED: settings -->
This module has **no settings**. Its own `info.yml` declares `apex_settings: none`, and it is driven entirely by its Drush commands rather than by configuration.
<!-- /APEX-DERIVED -->


## Usage


### Running a sweep

The actual workflow. Takes about fifteen minutes by hand.

1. **`drush tk:build`** on the site under test.
1. **Open DevTools and leave the console open.** A page that renders is not a
   page that works. Read the console on every page below and report it, even
   when it is clean.
1. **Walk the pages in §3**, at each of the theme's own breakpoints.
1. **Run the cross-cutting checks in §4** over the same pages.
1. **Write down what you saw**, including what you did not check. A sweep with
   no written result is indistinguishable from one that never happened.


#### Switching theme to sweep another one

```bash
ORIG=$(drush config:get system.theme default --format=string)
drush config:set system.theme default apex_theme -y && drush cr
#   ... sweep ...

drush config:set system.theme default "$ORIG" -y && drush cr
```

Record the original first and restore it on every exit path. Leaving a site on
a theme nobody chose is its own bug.

---


### What to open, and what to look at


#### Views

| Path | Look for |
|---|---|
| `/tk/table` | sticky header stays put and keeps its background on scroll; the sortable column header; the empty column does not collapse the layout |
| `/tk/grid` | the uneven final row: orphan cells aligned, not stretched |
| `/tk/list` | row wrappers; no list-style leaking in from elsewhere |
| `/tk/filters` | text, select and boolean widgets on one form; labels associated; the reset button reachable by keyboard |
| `/tk/bef` | the same filters as **checkboxes, radios and a datepicker**. If it looks identical to `/tk/filters`, BEF is converting nothing |
| any of them + `?title=zzzz` | **the no-results area**, the least-themed part of Views output |


#### Pages that only exist while something happens

| Path | Look for |
|---|---|
| `/tk/messages` | all three message types; several of one renders as a `<ul>`, not a paragraph |
| `/tk/form` | every element type, required markers, descriptions, prefix/suffix, disabled, `details`, vertical tabs |
| **`/tk/form` submitted empty** | **the error summary AND the per-element error state**: the two things themes most often leave unstyled |
| `/tk/form/errors` | the local-task tab strip |


#### Fixture nodes

Find them at `/admin/content?type=tk_kitchen_sink`. **Reference them by title,
never by node id**. `tk:reset` followed by `tk:build` recreates them with new
ids, so a bookmarked `/node/218` will 404 after a reset.

| Node | The scenario |
|---|---|
| **TK 01** Every field populated | every field type, all four label displays, **threaded comments** |
| **TK 02** Every field empty | no empty wrappers, no orphan labels, no stray margin |
| **TK 03** 60-character word | **horizontal overflow**: the most common theme bug there is |
| **TK 04** 250-character title | heading wrap, truncation, breadcrumb overflow |
| **TK 05** RTL, emoji, entities | direction handling, encoding, font fallback |
| **TK 06** Stored markup | must render **escaped**: a security check, not a cosmetic one |
| **TK 07** A 4000px image | `max-width` and intrinsic-size assumptions |
| **TK 08** Broken reference | degrades to nothing or a clear placeholder. **Never a bare entity id** |
| **TK 09** Long body | measure, rhythm, sticky-header interaction |


#### Procedures: things you do, not pages

403 (visit `/admin/config` logged out) · 404 (any missing path) · maintenance
mode · empty search. `/tk/messages` lists them on the page itself.


#### Layer 1, free

`/admin/appearance/styleguide`: the Styleguide module renders theme primitives
in your front theme. It uses **fabricated** markup, so it cannot see your field
configuration, label displays, views or exposed filters. It is the primitives;
this kit is the content model. Checking only Styleguide is the commonest way to
miss a theme bug.

---


### Cross-cutting checks

Not pages. The same pages looked at differently, and where a release actually
gets saved.

| Check | How |
|---|---|
| **The console** | open DevTools, reload, read it on **every** page |
| Breakpoints | the theme's own, not arbitrary widths |
| Dark mode | `prefers-color-scheme: dark` |
| Reduced motion | `prefers-reduced-motion: reduce` |
| Forced colors | high-contrast emulation |
| Print | print preview |
| Keyboard | tab through every page; focus ring, skip link |
| 200% zoom | browser zoom |

⚠ **Automation lies about paint.** A headless or MCP-driven tab reports
`document.hidden: true`, which suspends `requestAnimationFrame` and returns
**stale computed styles**. Measured here, injecting `color: red` changed
nothing, and a parent's color differed between two reads with no CSS change.
Geometry (`getBoundingClientRect`) stays reliable; paint state does not. Check
anything JS-driven in a real, focused browser.

---


### What it adapts to

- A field type the site does not provide is **skipped and reported**, never
  silently dropped. On a stock site that is usually `telephone` and `daterange`.
- `better_exposed_filters` and `styleguide` are **suggestions, not
  dependencies**. A hard dependency would stop the kit installing on the many
  sites that use neither. The BEF view is skipped **with a reason**.
- `text_with_summary` is never named: it **does not exist on Drupal 12**.

---


### Running the tests

```bash
export SIMPLETEST_DB='sqlite://localhost/tmp/tk-test.sqlite'
export SIMPLETEST_BASE_URL='http://sts.local'

vendor/bin/phpunit -c web/core/phpunit.xml.dist \
  web/modules/custom/apex_theme_test_kit/tests/src/Unit
# ... and /Kernel and /Functional

vendor/bin/phpcs --standard=Drupal,DrupalPractice --extensions=php,yml src tests
vendor/bin/phpstan analyse -c phpstan.neon        # level 6
```

---


### Structure

```
src/Service/Fixture/
  FixtureBuilder          content type, fields, displays
  ContentBuilder          the 9 fixture nodes and their images
  ViewsBuilder            the 5 views, BEF widgets derived from exposed filters
  SiteFurnitureBuilder    menu, comments, the comment permission
                          ... each behind its own interface
src/Controller/           /tk/messages
src/Form/                 /tk/form, and its error state
src/Drush/Commands/       tk:build · tk:verify · tk:reset
tests/src/{Unit,Kernel,Functional}/
docs/SCENARIO-MAP.md      the map: every scenario and why it exists
```

---


### Measured state

| | Drupal 11.4.6 (sts.local) |
|---|---|
| Install · build · re-build | ✅ idempotent |
| Fields | 30 built, 2 skipped and reported |
| Nodes · views · menu · comments | 9 · 5 · 8 links · 5 threaded |
| All four label displays | ✅ |
| Fixture pages | HTTP 200, zero fatal markers |

Gates, 2026-09-13: **PHPCS** `Drupal,DrupalPractice` clean · **PHPStan level 6**
no errors · **PHPUnit** Unit 6/201 · Kernel 13/209 · Functional 9/72.

⚠ **Not re-run on Drupal 12, and not re-run under `apex_theme`, since §4.5
(forms, messages, comments, menus) was added.** An earlier build did pass on
D12 12.0.0-alpha1 and under `apex_theme`; those results predate this code.

---


### What it found on its first runs

The point of the kit, so it is recorded rather than buried. **Every one of these
still returned HTTP 200.**

- **Both themes overflow horizontally on a 60-character unbroken word**. The
  bug the kit was built to find:

  | Theme | Horizontal scroll | With `overflow-wrap: anywhere` |
  |---|---|---|
  | `solo` | **686px** | 0 |
  | `apex_theme` | **336px** | 0 |

  Both genuinely scroll (`window.scrollTo(9999,0)` moves the page) and both
  restore when the rule is removed. The fields already set `overflow-wrap:
  break-word`, which does **not** reduce min-content contribution; `anywhere`
  does. **Open in both themes.**
- **A Views config key Drupal 12 removes**: a table style without
  `options.class` fires *"removed from drupal:12.0.0"*.
- **`link_to_entity` without an explicit formatter type** throws
  `SchemaIncompleteException` under strict config schema checking, which is
  test-only.
- **`langcode` is the wrong filter to expose for a select scenario**. It
  renders nothing on a monolingual site.
- **BEF was converting nothing**. Its config named a filter that was no longer
  exposed, so `/tk/bef` rendered identically to `/tk/filters`.
- **`better_exposed_filters` 8.0.0-alpha1 declares `^11.4 || ^12`** but calls
  `parent::__construct()` with three arguments where core's `InputRequired`
  says the fourth *"will be required in drupal:12.0.0"*. A deprecation on 11; a
  missing required argument on 12.

---


## Troubleshooting


### Troubleshooting

**`There are no commands defined in the "tk" namespace.`**

This almost never means what it says. Measured on sts.local: `drush cr` does
**not** reliably recompile the service container after a module's PHP changes,
and the failure is silent. Drush drops the commands, `moduleExists()` reports
the module **NOT ENABLED** while `pm:list` and `core.extension` both say
Enabled, and the module's services raise `ServiceNotFoundException`.

Truncating `cache_container` alone is **not** enough. Truncate every cache
table:

```bash
drush sql:query "SHOW TABLES LIKE 'cache%'" | while read -r t; do
  drush sql:query "TRUNCATE TABLE \`$t\`"
done
drush cr && drush cc drush
```

📐 **When several unrelated things break at once, suspect one cause, and go to
the most primitive source available.** `core.extension` read straight from the
database is what settled this; `moduleExists()` was lying.

**A route 404s that should exist.** The router rebuild reflects over every
controller method, so **one unloadable controller class silently kills every
route in the module**. Check `php -l` on each file, then load each class.

---


## Changelog

See the APEX suite `CHANGELOG.md` at the repository root. This module has no
separate release cycle; it ships with the APEX project.


## Maintainers

- Alaa Haddad (Flash Web Center) - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. See `LICENSE` at the repository root.
