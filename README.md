# APEX

APEX is the platform **kernel** that every APEX sub-module and the APEX theme
build on. It ships shared contracts and platform primitives, not end-user
features: sub-module discovery, theme detection, region metadata and
validation, CSS assembly and security utilities, layout math, and cache
management.

- Documentation: [docs.flashwebcenter.com/apex](https://docs.flashwebcenter.com/apex)
- Live demo: [apex.flashwebcenter.com/demos](https://apex.flashwebcenter.com/demos)

The APEX sub-modules ship inside this same package, and APEX Theme and APEX
Builder require it, so Composer installs it with them. It is not useful
standalone, and it deliberately contains no feature logic of its own. That
lives in the sub-modules.


## Requirements

- Drupal 11.3+ (forward-compatible with Drupal 12)
- PHP 8.3+


## Installation

```
composer require drupal/apex
```

For APEX Theme, or either recipe below, download the theme as well. It brings
APEX with it:

```
composer require drupal/apex_theme
```

**Then apply a recipe rather than picking modules by hand.** APEX ships 43
sub-modules, and almost nobody wants to choose from a list that long. Two
recipes ship in this
package, at `recipes/`:

| | what it does | modules |
|---|---|---|
| **`apex-theme-starter`**: start here | installs `apex_theme` and makes it the default theme | **22**: the ones the theme cannot render without, enabled for you as its dependencies |
| `apex-full` | the whole design system | **39** sub-modules and `apex_theme` |

The `drush` commands in this file need Drush 13. Drush 15, which Composer
installs on Drupal 11.5, has no `drush` command and does not load the `apex:*`
commands.

```bash
# Drush, any directory inside the project. Drush changes to the docroot
# (web/) before it runs, so the path is relative to the docroot.
drush recipe modules/contrib/apex/recipes/apex-theme-starter   # start here
drush recipe modules/contrib/apex/recipes/apex-full            # or everything

# Core's own runner (Drupal 11.4 or later), from the project root. It also
# changes to the docroot, so the path is relative to web/.
vendor/bin/dr recipe:apply modules/contrib/apex/recipes/apex-theme-starter
```

Use `modules/custom/apex` in place of `modules/contrib/apex` when the module is
not installed from drupal.org. An absolute path works with either runner.

Both recipes need the companion theme,
[`drupal/apex_theme`](https://www.drupal.org/project/apex_theme).

**Recipe application was last run on Drupal 11.4.8 (2026-10-17).** Drupal
12.0.0-alpha1 was exercised only partly in that run, so treat 12 as not yet
fully verified.

**How the numbers add up.** All counts below are sub-modules, which means the
43 folders under `modules/`; the `apex` kernel itself is not counted.

- `apex-theme-starter` enables 21 sub-modules (22 with the `apex` kernel).
- `apex-full` installs 39 sub-modules, plus the kernel and `apex_theme`. That
  is the 21 from the starter and 18 more.
- Four sub-modules are outside both recipes. Enable them directly:

| module | why it is outside the recipes |
|---|---|
| `apex_ai_bridge` | Needs contrib `drupal/ai`, which does not install across the whole core range the recipes cover. |
| `apex_widgets` | Needs `drupal/paragraphs` (`composer require drupal/paragraphs`). |
| `apex_patterns` | Needs `drupal/paragraphs_bundles` (`composer require drupal/paragraphs_bundles`). |
| `apex_theme_test_kit` | Development only: test pages for sweeping a theme. Not for production sites. |

`apex_search` ships and `apex-full` installs it. It styles Search API result
pages, so on a site without the Search API module it shows a Warning on the
status report ("installed but has nothing to style yet"). Install Search API,
or uninstall `apex_search` if you do not use site search.

**Add the rest as you need them.** The 18 modules in `apex-full` that the
starter leaves out are opt-in: animation, tables, tabs, toast, blueprint,
comments, injector, performance, region backgrounds, responsive images, share,
search, layout builder, preloader, the sub-theme helper, the menu badge and
icon fields, and the AI gateway:

```bash
drush en apex_animation apex_table apex_tabs -y
```


## Create a sub-theme

Brand a site in a sub-theme of APEX Theme, never in APEX Theme itself, so an
update never overwrites your work. One command copies the starter that ships
inside the theme:

```bash
drush apex:subtheme my_site --label="My Site"
drush theme:install my_site
drush config:set system.theme default my_site -y
drush cr
```

The new theme is written to `themes/custom/my_site`, with every file name and
reference renamed. `--label` is optional and defaults to the machine name in
Title Case.

The machine name follows Drupal's rules: a lowercase letter first, then only
lowercase letters, numbers and underscores; at most 50 characters; not a
reserved name such as `css`, `js` or `templates`; and not already used by a
theme, module or profile. The command never overwrites an existing folder. The
label may hold letters, numbers, spaces, hyphens and underscores.

Add your CSS to `css/`, behaviors to `js/`, and template overrides to
`templates/`. A template copied there from `apex_theme` with the same file
name replaces the parent's. Run `drush cr` after adding one.


## Uninstall

One command removes the APEX themes and then the modules:

```bash
drush apex:uninstall
```

It switches the default and admin theme to Olivero when either is an APEX theme,
installing Olivero first if needed. `--fallback-theme` names another theme. An
APEX theme, or a theme that needs an APEX module, is refused as the fallback. The command also asks core whether every
module can be uninstalled. When fields or content still use one, it names the
reasons, changes nothing and ends with an error. It never deletes content.

To do it by hand: APEX modules cannot be removed while the theme needs them, and
the order matters:

1. Switch the default theme to another theme (Appearance, or
   `drush config:set system.theme default olivero`).
1. Uninstall `apex_theme`. Until you do, core blocks every module the theme
   depends on with "Required by the theme: APEX Theme".
1. If `apex_widgets` is enabled, delete its widget content first. See the
   Troubleshooting section of its README.
1. Uninstall the sub-modules (dependents first, or list them in one
   `drush pm:uninstall` call), then `apex` last.

Uninstalling `apex_share` also removes its "Share Buttons" component from
every saved content display.

**Recipes are applied, not installed.** They are one-time accelerators with no
upgrade path. Nothing depends on them afterwards, and removing one changes
nothing.


## Upgrading

If your own code calls `drush apex:uninstall`, note that it now ends with an
error when it removes nothing because of the fallback theme or a module that
cannot be uninstalled.


## What it provides

Every service exposes an interface alias for autowiring. Inject the specific
interface you need.


### Feature discovery

- **`apex.feature_registry`** (`ApexFeatureRegistryInterface`): collects every
  service tagged `apex.feature_provider`, so the parent never hardcodes a list
  of sub-modules. Disabled modules drop out of the container automatically.
- **`apex.feature_form_order_resolver`**
  (`FeatureFormOrderResolverInterface`): orders theme-settings sections by
  dependency and weight, keeping presentation out of the registry.


### Theme and regions

- **`apex.theme_detection`** (`ThemeDetectionServiceInterface`): whether the
  active theme is APEX, directly or through sub-theme inheritance. Cached per
  active theme.
- **`apex.regions_provider`** (`RegionsProviderInterface`): canonical region
  IDs, labels, CSS selectors, and UI groups. The single source of truth for
  region metadata.
- **`apex.region_validator`** (`RegionValidatorServiceInterface`): whether a
  region holds genuinely renderable content, so empty render arrays do not
  produce empty wrapper markup.
- **`apex.region_block_status`** (`RegionBlockStatusServiceInterface`): which
  regions hold placed blocks for the active theme.


### CSS utilities

- **`apex.css.inline_injector`** (`ApexInlineCssInjectorInterface`): emits
  inline `<style>` with the APEX cascade-layer ladder prepended, honoring the
  parse-order contract. Always route inline `@layer apex.*` CSS through this.
- **`apex.css.file_manager`** (`ApexCssFileManagerInterface`): writes and
  serves generated CSS files.
- **`apex.css.region_variable_renderer`**
  (`RegionVariableCssRendererInterface`): shared region-scoped custom-property
  renderer, used by `apex_schemes` and `apex_color` to emit identical
  selectors, format, and layer wrapping.


### Security

- **`apex.security.svg_sanitizer`** (`SvgSanitizerInterface`): allowlist SVG
  sanitizer for user-supplied icons.
- **`apex.security.css_class_validator`** (`CssClassValidatorInterface`) —
  validates and sanitizes CSS class strings before they reach markup.
- **`apex.security.css_dimension_sanitizer`**
  (`CssDimensionSanitizerInterface`): allowlists CSS units and clamps numeric
  ranges for any value that becomes dynamic CSS. Config can be imported or
  hand-edited outside the settings form, so this is the shared guard against
  CSS injection through stored dimensions.


### Layout math

- **`apex.fluid_scale_calculator`** (`FluidScaleCalculatorInterface`) —
  Utopia-style `clamp()` generation for fluid type and space.
- **`apex.site_breakpoint`** (`SiteBreakpointServiceInterface`): the
  user-selected breakpoint for responsive CSS.


### Cache

- **`apex.cache_manager`** (`CacheManagerInterface`): targeted cache
  invalidation helpers. Prefer cache tags; the broad flush methods are intended
  for explicit admin operations only.


### Twig

- **`apex.twig_extension`**: exposes region-content checks to templates.


### The APEX features page

`/apex/features` lists every APEX module, installed or not, with its category,
feature count and whether it is enabled. Grant `view apex features` to the
roles that may see it; granting it to anonymous visitors reveals which modules
the site runs. Each module's features live in its `<module>.features.yml`.


## Extending

Sub-modules describe themselves to the platform rather than the parent knowing
them:

- Implement `ApexFeatureProviderInterface` (or extend `ApexFeatureProviderBase`)
  and tag the service `apex.feature_provider`.
- Read settings through `ApexSettingsReaderBase`.
- Build theme-settings UI through `ApexThemeSettingsSubscriberBase`.

These three base classes are marked `@api`. Treat them as stable extension
points.


## Hooks

Hooks are object-oriented (Drupal 11.1+), auto-discovered from `src/Hook/`.
There is no procedural hook registration.


## Testing

```bash
# Unit tests. Set APEX to the module's path in your project, for example
# web/modules/contrib/apex (a drupal.org install) or web/modules/custom/apex.
APEX=web/modules/contrib/apex
vendor/bin/phpunit -c web/core/phpunit.xml.dist $APEX/tests/src/Unit

# Static analysis and coding standards
vendor/bin/phpstan analyse -c $APEX/phpstan.neon
vendor/bin/phpcs --standard=Drupal,DrupalPractice $APEX/src
```


## Linting

JS and CSS are linted with **Drupal core's own configuration**, not a local
one: the maintainer's ruling of 2026-08-27 is that a module targeting Drupal
11.3+ follows core's requirements, eslint included. `.eslintrc.json`
(in the APEX git repository only; it is not in the release package)
therefore does *not* set `root`, so core's config cascades in, and it adds only
the APEX globals, the jQuery ban (PATCH 005) and the five deviations below.

**JSON cannot carry comments, so the reasons live here.** Each is narrowed
rather than switched off wherever the rule offers an option to narrow it.

| deviation | why |
|---|---|
| `no-use-before-define: { functions: false }` | Function declarations hoist, and helpers-after-use is the house style. Classes and variables are still checked, so a real temporal-dead-zone bug is still caught. **Seven `const` arrows genuinely need a forward reference and are annotated individually**. One of them, `apex_toast`'s `guard`, is a MUTUAL reference (`const guard = setTimeout(finish, …)` while `finish` clears `guard`), so no ordering satisfies it. |
| `no-void: { allowAsStatement: true }` | `void element.offsetHeight;` is the forced-reflow idiom, and `void` is precisely what marks the read as deliberately discarded. Without it `no-unused-expressions` fires instead. The rule still applies to `void` in an expression. |
| `class-methods-use-this: off` | The only blanket one. Several keyboard/diagnostic classes group pure helpers as methods for cohesion; the rule would force either a spurious `this` or a scattering of module-level functions. |
| `no-bitwise: off` **for `apex-share-qrcode.js` only** | QR encoding *is* bit manipulation. Scoped to the one file rather than the suite. |
| `yml/no-empty-document: off` | Five `*.yml` files contain only comments, and that is the point: they document an *absence*: "Permissions moved to apex_color_editor", "provided by the SDC plugin manager". A missing file says nothing; these say something. |

Two things worth knowing before changing any of this:

- **A prettier config must be present or you are measuring a different tool.**
  Without one, eslint-plugin-prettier uses its own defaults and reports ~5,900
  errors instead of ~430. The repo root carries a copy of core's
  `.prettierrc.json` for local runs; the drupal.org job symlinks core's at
  runtime, which is why this module must **not** ship one of its own.
- **Reproduce the drupal.org jobs locally** with
  `scripts/stylelint-eslint-local.sh`. Like `.eslintrc.json`, the `scripts/`
  directory is in the APEX git repository only and is left out of the release
  package. Its header documents four traps that will otherwise waste your
  time.


## License

GPL-2.0-or-later
