# APEX layout and region color reference

This document describes the page structure that `apex_theme` renders and the
region color variables that `apex_schemes` writes onto it. It is a reference
for scheme authors and sub-theme developers. No code reads this file.

Sources of truth, in order:

- Region list, CSS selectors and color attribute names:
  `modules/apex/config/install/apex.regions.yml`.
- Markup: `themes/apex_theme/templates/layout/page.html.twig` and the
  partials in `themes/apex_theme/partials/`.
- How the variables cascade:
  `themes/apex_theme/css/base/apex-variables-regions.css`.
- Which color combinations a scheme must satisfy:
  `src/Service/SchemeEngine/SchemeStyleRulesValidator.php`.

If this file and one of those disagree, the code wins.

## Color system

### The 15 region variables

Every region uses the same 15 custom properties
(`apex-variables-regions.css:22-37`):

| Variable | Purpose |
| --- | --- |
| `--r-background` | Background color |
| `--r-text` | Body text |
| `--r-heading` | Headings |
| `--r-link` | Links |
| `--r-link-hover` | Link hover |
| `--r-border` | Borders |
| `--r-form-background` | Form field background |
| `--r-menu-text` | Menu link text |
| `--r-menu-text-hover` | Menu link text on hover |
| `--r-menu-background` | Menu link background |
| `--r-menu-background-hover` | Menu link background on hover |
| `--r-button-text` | Button text |
| `--r-button-text-hover` | Button text on hover |
| `--r-button-background` | Button background |
| `--r-button-background-hover` | Button background on hover |

Related variables that are not part of the 15:

- `--r-background-outer`, `--r-background-image`, `--r-background-outer-image`:
  background layers (see "Mono and Duo" below). The `color_attributes` map in
  `apex.regions.yml` lists them with the 15.
- `--apex-form-border-color`: derived from `--r-text` and `--r-border`
  (`apex-variables-regions.css:124`).

### Where the variables come from

Two variables are roots: `--r-background` and `--r-text`. The other 13 default
to values derived from those two. The defaults are declared with `:where()`
(zero specificity) on `.apex-page`, `.apex-skip-link`, `.apex-container` and
`.apex-region-slot` inside `.apex-page`
(`apex-variables-regions.css:81-104`):

```css
--r-form-background: var(--r-background);
--r-menu-background: var(--r-background);
--r-menu-background-hover: var(--r-menu-background);
--r-button-background: var(--r-background);
--r-button-background-hover: var(--r-button-background);
--r-heading: var(--r-text);
--r-link: var(--r-text);
--r-link-hover: var(--r-link);
--r-border: var(--r-text);
--r-menu-text: var(--r-text);
--r-menu-text-hover: var(--r-menu-text);
--r-button-text: var(--r-text);
--r-button-text-hover: var(--r-button-text);
```

The declarations are repeated on every container and slot so each one
recomputes them from its own `--r-background` and `--r-text`. A child
therefore does not inherit the page's resolved menu or button color when it
sets a different background. The scheme CSS that `apex_schemes` generates sets
explicit values on the region selectors, and those win over the defaults.

### Mono and Duo

The `style__duo_mode` theme setting adds `.apex-page--duo` to the page wrapper
(`apex-variables-regions.css:127-148`).

- Mono (default): `--r-background` paints the full-width shell
  (`.apex-container`). One flat color per region.
- Duo: `--r-background` paints the inner area (`.apex-container__inner`).
  The shell gets `--r-background-outer`, which is `--r-background` darkened by
  4% lightness in OKLCH (`apex-variables-regions.css:169-171`), unless a
  region sets its own.
- Slots (`.apex-region-slot`) paint a single flat `--r-background` in both
  modes.

### Rules a scheme must satisfy

`SchemeStyleRulesValidator` returns warnings for these (rule numbers are the
validator's own):

| Rule | Requirement | Source line |
| --- | --- | --- |
| 1, 11 | No two regions share a background, except `sidebar_first` and `sidebar_second` | `SchemeStyleRulesValidator.php:89-144` |
| 3 | `sidebar_first` and `sidebar_second` share a background, and `content` differs from them | `SchemeStyleRulesValidator.php:146-202` |
| 4 | `menu_link_bg` equals the region background or is `transparent` | `SchemeStyleRulesValidator.php:252-266` |
| 10 | `form_background` equals the region background or is `transparent` | `SchemeStyleRulesValidator.php:268-284` |
| 7 | `text` differs from the background; `link` and `link_hover` differ from the background | `SchemeStyleRulesValidator.php:233-239`, `306-322` |
| 12 | `heading` differs from the background | `SchemeStyleRulesValidator.php:241-250` |
| 5, 6 | Every region declares `menu_link_bg_hover`, `menu_link_text_hover`, `link_hover`, `button_bg_hover` and `button_text_hover` | `SchemeStyleRulesValidator.php:324-344` |
| 15 | `menu_link_bg_hover` and `button_bg_hover` are one solid hex color (no gradient) | `SchemeStyleRulesValidator.php:286-304` |
| 16 | The form control border reaches 3:1 contrast | `SchemeStyleRulesValidator.php:416` |

Contrast thresholds (`SchemeStyleRulesValidator.php:348-413`):

| Pair | Minimum ratio |
| --- | --- |
| `text`, `link`, `link_hover` on `background` | 4.5:1 |
| `button_text` on `button_bg` (region background if transparent) | 4.5:1 |
| `menu_link_text` on `menu_link_bg` (region background if transparent) | 4.5:1 |
| `heading` on `background` | 3:1 |

Menu text and button text are not required to equal body text, and button
backgrounds are not required to equal the region background. A dark button
with white text on a light region is valid, as long as the pair meets 4.5:1.

### Website styles (design guidance, not enforced)

No code checks these. The region hints that go into AI prompts are the
`ai_hint` entries in `apex.regions.yml`.

- Light: light backgrounds with dark text in every region.
- Dark: dark backgrounds with light text in every region. Keep the content
  region readable.
- Mixed: header, navigation and hero can be light or dark. The `content`
  region hint asks for a light background with dark text and high contrast.
  Bottom and footer regions are often darker.

## Page structure

`page.html.twig` renders a single wrapper, `<div id="apex-page" class="apex-page">`,
and includes one partial per region group. Sub-themes also add
`apex-page--<variant>` classes (`page.html.twig:71-86`). Regions render in
this order (`page.html.twig:88-229`):

1. `overlay_search`, `overlay_login`
2. `highlight`, `nav_offcanvas`
3. `header` and `nav_primary` (swapped when `style__flip_header_menu_on` is on)
4. `hero`
5. `top_first`, `top_second`, `top_third` in `top-container`
6. `messages`, `title`, `breadcrumb`
7. `content_above`
8. `sidebar_first`, `content`, `sidebar_second` in `main-container`
9. `content_below`
10. `bottom_first` to `bottom_fourth` in `bottom-container`
11. `footer_first`, `footer_second`, `footer_third` in `footer-container`
12. `nav_footer`
13. `copyright`

Core's conventional `hidden` region is also declared in
`apex_theme.info.yml`; APEX does not render or color it.

### Single regions

A region that stands alone has an outer shell and one inner element. Example
from `_hero.html.twig:21-25`:

```html
<section id="hero" class="apex-container apex-region--single apex-hero">
  <div id="hero-inner" class="apex-container__inner apex-grid apex-grid-1 apex-hero__inner">
    <!-- region content -->
  </div>
</section>
```

The same shape is used by `highlight`, `nav_primary`, `nav_offcanvas`, the two overlays, `messages`,
`title`, `breadcrumb`, `content_above`, `content_below`, `nav_footer`,
`header` (a `<header>` element, inner class `apex-flex` instead of
`apex-grid`) and `copyright` (a `<footer>` element). Theme settings add more
classes, such as `apex-fade`, width modifiers and alignment.

### Grouped regions

`top`, `main`, `bottom` and `footer` use a shell that holds slots
(`_top-container.html.twig:82-116`):

```html
<div id="top-container" class="apex-container apex-container--multi apex-top apex-active-3">
  <div id="top-container-inner" class="apex-container__inner apex-grid apex-top__inner">
    <div id="top-first" class="apex-region-slot apex-top__slot apex-top__slot--1">
      <div class="apex-region-slot__inner apex-top__slot-inner apex-top__slot-inner--1">
        <!-- region content -->
      </div>
    </div>
    <!-- top-second, top-third -->
  </div>
</div>
```

`apex-active-N` is the number of slots that have content. A group renders
only when at least one of its regions has content.

The slot count differs by group: top has 3 slots, main has 3
(`sidebar_first`, `content`, `sidebar_second`), bottom has 4, footer has 3.
In the main group, `sidebar_first` and `sidebar_second` are `<aside>`
elements and `content` is `<main id="main-middle">`
(`_main-container.html.twig:117-144`).

### Region to CSS selector map

The outer selector is `css_selector` from `apex.regions.yml`. Wrapper entries
are CSS-only shells, not Drupal regions.

| Region | Outer selector | Element id | Type |
| --- | --- | --- | --- |
| `apex_page` | `.apex-page` | `apex-page` | wrapper |
| `overlay_search` | `.apex-overlay-search` | `overlay-search` | region |
| `overlay_login` | `.apex-overlay-login` | `overlay-login` | region |
| `highlight` | `.apex-highlight` | `highlight` | region |
| `header` | `.apex-header` | `header` | region |
| `nav_primary` | `.apex-nav-primary` | `nav-primary` | region |
| `nav_offcanvas` | `.apex-offcanvas` | `nav-offcanvas` | region |
| `hero` | `.apex-hero` | `hero` | region |
| `top_container` | `.apex-top` | `top-container` | wrapper |
| `top_first` | `.apex-top__slot--1` | `top-first` | region |
| `top_second` | `.apex-top__slot--2` | `top-second` | region |
| `top_third` | `.apex-top__slot--3` | `top-third` | region |
| `messages` | `.apex-messages` | `messages` | region |
| `title` | `.apex-title` | `title` | region |
| `breadcrumb` | `.apex-breadcrumb` | `breadcrumb` | region |
| `content_above` | `.apex-content-above` | `content-above` | region |
| `main_container` | `.apex-main` | `main-container` | wrapper |
| `sidebar_first` | `.apex-main__slot--sidebar-1` | `sidebar-first` | region |
| `content` | `.apex-main__slot--content` | `main-middle` | region |
| `sidebar_second` | `.apex-main__slot--sidebar-2` | `sidebar-second` | region |
| `content_below` | `.apex-content-below` | `content-below` | region |
| `bottom_container` | `.apex-bottom` | `bottom-container` | wrapper |
| `bottom_first` | `.apex-bottom__slot--1` | `bottom-first` | region |
| `bottom_second` | `.apex-bottom__slot--2` | `bottom-second` | region |
| `bottom_third` | `.apex-bottom__slot--3` | `bottom-third` | region |
| `bottom_fourth` | `.apex-bottom__slot--4` | `bottom-fourth` | region |
| `footer_container` | `.apex-footer` | `footer-container` | wrapper |
| `footer_first` | `.apex-footer__slot--1` | `footer-first` | region |
| `footer_second` | `.apex-footer__slot--2` | `footer-second` | region |
| `footer_third` | `.apex-footer__slot--3` | `footer-third` | region |
| `nav_footer` | `.apex-nav-footer` | `nav-footer` | region |
| `copyright` | `.apex-copyright` | `copyright` | region |

The map has 27 regions and 5 wrappers (`apex_page` and the four containers).
Single regions use `.apex-<name>__inner` for the inner element; slots use
`.apex-region-slot__inner`.

## Applying the variables

Set the two roots and any overrides on the region selector. Scheme CSS
generated by `apex_schemes` does this for you; a hand-written override looks
like this:

```css
.apex-header {
  --r-background: #2c3e50;
  --r-text: #ffffff;
}
```

The theme then paints the region with `var(--r-background)` and
`var(--r-text)`. Anything you do not set follows the derived defaults above.
