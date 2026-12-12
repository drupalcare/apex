# APEX Animation

Provides animation services for APEX theme including text animations for site
name and page title, and region border/hover animations.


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

APEX Animation is part of the [APEX design
system](https://www.drupal.org/project/apex), a Drupal 11.3+ design system providing
region-aware tokens, runtime color schemes, accessibility, and editorial
controls.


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
drush en apex_animation
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module declares **30 settings** under `apex_apex_animation.theme_settings`. The full list with types, labels and defaults is `config/schema/apex_animation.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage

See the [APEX documentation hub](https://apex.flashwebcenter.com) for end-to-end
usage, screenshots, and integration examples.


### Libraries are built at runtime, not declared in `libraries.yml`

`apex_animation.libraries.yml` is deliberately almost empty: one comment line,
no library definitions. **All 30 of this module's libraries are constructed at
runtime** by `AnimationLibraryBuilder::buildLibraries()`, which
`ApexAnimationHooks::libraryInfoBuild()` returns from
`hook_library_info_build()`.

If you go looking for `text-animation-base` in the YAML and do not find it,
that is why. Attach them by the usual name: `apex_animation/<name>`.

| built | how many | names |
|---|---|---|
| text animation base | 1 | `text-animation-base` |
| gradient animations | 24 | one per entry in `AnimationOptionsProviderInterface::ANIMATION_TYPES` (`aurora-wave`, `cosmic-drift`, `dreamy-bloom`, …) |
| region and page effects | 5 | `region-border`, `region-hover`, `page-load`, `scroll-opacity`, `view-transitions` |

**Why runtime rather than static.** Each of the 24 gradients ships its own
generated CSS, so a static `libraries.yml` would be 24 near-identical stanzas
kept in step with the animation roster by hand. Building them from
`ANIMATION_TYPES` means adding a gradient is one entry in one array, and the
library follows. The roster is the single source of truth rather than one of
two copies that can disagree.

**A consequence worth knowing.** Because the definitions exist only after
`hook_library_info_build()` runs, `drush` commands and tests that inspect
library definitions must have the module installed and the library discovery
cache warm; an empty result from a cold cache is not evidence the library is
missing.


## Troubleshooting

**A text animation runs slower than the speed I set.** Check what the site
actually renders before checking the setting. The schema, the form builder and
the render hook once each declared `5s` while `apex_theme`'s install config
shipped `10s`. **So every install painted at 10s and none of the three
declarations was ever reached.** It is settled at 10s now, with
`ApexAnimationDefaults` as the single owner, which is why the fix changed
nothing on screen. If a speed ever looks wrong again, find which layer the
value is actually coming from rather than trusting the one nearest to hand.

**Content is invisible instead of fading in.** `scroll-opacity.js` hides
elements before revealing them, and it contains three deliberately empty
`catch` blocks, so a failure inside them reports nothing and leaves a clean
console beside blank content. An `IntersectionObserver` can legitimately be
late or silent: a background tab delivers no callbacks at all, and a
cross-document view transition suspends rendering while it captures. The file
guards this by considering every element until the first observer callback
proves the observer works. **If content stays hidden, suspect the observer's
delivery, not the CSS.**

**Two animations look like they are fighting each other.** They may be. Five
features across three APEX modules answer "what happens between the click and
the next page": speculation-rules prefetch, the preloader overlay, view
transitions, the page-load fade and this module's scroll fade, and each ships
enabled. The feature register in the APEX git repository
(`docs/architecture/APEX-FEATURE-REGISTER.md`, not in the release package)
lists them by job.
Turning one off is often the fix.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
