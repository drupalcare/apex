# The Scenario Map: what a theme has to survive, and how to rebuild the proof

> **Status: BUILT AND MEASURED, 2026-09-13**. On Drupal 11.4.6 (sts.local) and
> Drupal 12.0.0-alpha1 (d12a.local). This file was written as a SPEC before the
> code existed; every section below now states which half it is.
>
> **Built and proven:** the runbook (§2), Styleguide (§3), fields and content
> (§4.1, 4.2, 4.3), views (§4.4), **and §4.5: forms, messages, comments,
> menus and the special pages.** **Never code, by design:** §5, which is a
> procedure run against the fixture, not content it can contain.
>
> Gates: PHPCS `Drupal,DrupalPractice` clean · PHPStan level 6 no errors ·
> PHPUnit **Unit 6/201 · Kernel 13/209 · Functional 9/72**.

`apex_theme_test_kit` builds a site that deliberately contains every rendering
situation a theme has to handle, so you can sweep it before a release and see
what broke. It runs on **Drupal 11 and 12** from one codebase.

---

## 1 · What this is, and what it honestly cannot be

"All scenarios" is not one kind of thing. There are three, and only the first
fits inside a module. Pretending otherwise is how a test kit rots into a demo.

| | Lives in | Why |
|---|---|---|
| **A · Config + content** | **the module** | A content type, its fields, its displays, its views. Installable, re-runnable, versioned. |
| **B · Procedures** | **this document** | 403, 404, maintenance mode, an empty search, a form submitted blank to show its errors. These are *things you do*, not things a module contains. |
| **C · Cross-cutting checks** | **run against A and B** | Dark mode, reduced motion, forced colors, print, keyboard focus, 200% zoom, and the console. Each one is the *same pages* looked at differently. |

**The kit ships A. This document owns B and C.** That split is the reason the
document had to exist before the code.

### Two limits worth knowing before you rely on it

- **There is no `config/install/`.** Everything is built programmatically, so
  the kit can adapt to the site it lands on. See the note in `FixtureBuilder`.
  Editing the content type by hand afterwards will not be reset by re-enabling
  the module; that is what `tk:reset` plus `tk:build` are for.
- **Uninstalling deletes field storage, and that destroys the content.**
  Deliberate, and never a surprise.

---

## 2 · The runbook: rebuilding the whole thing from zero

> ✅ **Status: executable and measured on both majors.** Run on sts.local
> (D11 11.4.6) and d12a.local (D12 12.0.0-alpha1) on 2026-09-13: install,
> build, re-build (idempotent), verify. On D12 the BEF view is skipped with a
> reason because that module is not enabled there, which is the adaptive
> behavior working rather than a gap.

### 2.1 Where it lives

```
<the module source tree>/        the repo
  → <D11 docroot>/modules/custom/apex_theme_test_kit     symlink   (D11, sts.local)
  → <D12 docroot>/modules/custom/apex_theme_test_kit     symlink   (D12, d12a.local)
```

One repo, two docroots, so the **same fixture renders on both majors** and a
D12 regression shows up as a difference rather than a rumor.

### 2.2 Build

```bash
DR=/path/to/d11-project/vendor/bin/drush
U="--root=/path/to/d11-project/web --uri=http://sts.local"

$DR $U pm:install apex_theme_test_kit -y     # config: type, fields, displays, views
$DR $U tk:build                              # content: idempotent, safe to re-run
$DR $U tk:verify                             # what it can check without a browser
```

For D12, point at the other docroot and URI:

```bash
DR12=/path/to/d12-project/vendor/bin/drush
U12="--root=/path/to/d12-project/web --uri=http://d12a.local"
$DR12 $U12 pm:install apex_theme_test_kit -y && $DR12 $U12 tk:build
```

### 2.3 Reset and remove

```bash
$DR $U tk:reset          # delete generated content, re-import config, rebuild
$DR $U tk:build          # back to a known state
$DR $U pm:uninstall apex_theme_test_kit -y    # ⚠ destroys the fixture content
```

### 2.4 Dependencies

| Module | Required? | If absent |
|---|---|---|
| `views`, `field`, `node`, `text`, `options`, `link`, `datetime`, `image`, `file`, `taxonomy`, `comment` | **yes** | will not install |
| `better_exposed_filters` | **no** | `ViewsBuilder` skips the `tk_bef` view, **with a stated reason** in the `tk:build` output |
| `styleguide` | **no** | layer 1 below is skipped |

📐 **BEF is optional on purpose.** A hard dependency would make the kit refuse
to install on a site that does not use BEF, which is most sites.

---

## 3 · Layer 1: Styleguide, which you get for free

**Status: ENABLED and verified present on sts.local 2026-09-13 (styleguide
2.2.0, `^10.3 || ^11`). Its output has not yet been reviewed against Solo.**

```
/admin/appearance/styleguide                     the page, in the front theme
/admin/appearance/styleguide/maintenance-page    the maintenance page
```

It is plugin-based (`Default`, `Comment`, `Filter`, `Image`, `Layout`,
`Search`, `Views`), and it renders **fabricated** sample markup.

| Styleguide answers | Styleguide cannot answer |
|---|---|
| headings, lists, tables, blockquote, code | anything about *your* field configuration |
| form elements, links, images, image styles | label display, formatters, view modes |
| text-format output, comment markup | exposed filters, BEF, pagers, no-results |
| a maintenance page | empty, missing and broken states |

**So Styleguide is the primitives and the kit is the content model.** Neither
replaces the other, and checking only Styleguide is the most common way to miss
a theme bug.

---

## 4 · Layer 2: the scenario matrix

Every row is a thing that has broken a theme somewhere. **"Catches" is why the
row exists**. Delete a row only when you can say that bug class is impossible.

### 4.1 Fields: `tk_kitchen_sink`

One content type carrying every field type the site has. **35 field types are
available on sts.local**; the kit covers the core-renderable ones.

| Scenario | Catches | Pass condition |
|---|---|---|
| Every field type, single value | missing or unstyled formatter output | every field renders; none falls back to raw markup |
| Cardinality 1 · 3 · unlimited | delta wrappers, list separators, `<br>` vs `<div>` | multi-value items are visually separable and ordered |
| **Label: above · inline · hidden · visually hidden** | inline labels collapsing; hidden labels still occupying space | all four differ visibly; `visually hidden` is reachable by screen reader, invisible on screen |
| Every formatter per type, not just the default | a formatter nobody styled | each selected formatter renders distinctly |
| View modes: full · teaser · card · search result | teaser inheriting full's styles | each mode is visually distinct and self-contained |
| **Empty field, no value** | `<div class="field">` with nothing in it, leaving a gap | no empty wrapper, no orphan label, no stray margin |
| **Broken entity reference** (target deleted) | fatal, or a bare entity id printed | degrades to nothing or a clear placeholder, never an id |
| **Missing image file** | broken-image icon, layout collapse | alt text shows; layout holds |
| Image with and without alt/title | a11y regressions | alt present and correct |

### 4.2 Content torture: the values, not the structure

| Scenario | Catches |
|---|---|
| **A 60-character unbroken word** | horizontal overflow, the single most common theme bug |
| **A 250-character title** | heading wrap, truncation, breadcrumb overflow |
| **RTL text** (Arabic) | direction handling even on a monolingual site |
| **Emoji and HTML entities** | encoding, font fallback, line-height jumps |
| A 5,000-word body | measure, rhythm, sticky-header interaction |
| A table inside the body | `overflow-x` on prose tables |
| **A 4000px-wide image and a 16px image** | `max-width` and intrinsic-size assumptions |
| `<script>` in a text field | escaping: a **security** check, not cosmetic |

### 4.3 Text-format output

Headings h1–h6 · nested `ul`/`ol`/`dl` · `code`/`pre` · **table with caption,
`colspan` and Drupal's `priority-low` / `priority-medium` responsive columns** ·
`hr` · `abbr` · `mark` · **`details`/`summary`** · `figure`/`figcaption` ·
**CKEditor image alignment (left/center/right)** · embedded media.

**Catches:** prose styles that only exist for `p`, and tables that were never
tested narrow.

### 4.4 Views: `tk_*`

| View | Style | Covers | Catches |
|---|---|---|---|
| `tk_table` | table | sortable headers, **sticky header**, empty column | sticky header z-index and background |
| `tk_grid` | grid | 2/3/4 columns, uneven last row | orphan cell alignment |
| `tk_list` | unformatted + HTML list | row wrappers | list-style leakage |
| `tk_filters` | any | **every core exposed filter**: text, select single, select multiple, autocomplete, date, numeric with operator, boolean, taxonomy | exposed form layout, label association, operator widgets |
| `tk_bef` *(optional)* | any | BEF: checkboxes, radios, **hierarchical taxonomy**, links, sliders, datepicker, collapsed secondary | BEF's own markup, which no theme styles by default |
| all of the above | — | pagers full · mini · none; **no-results text**; header/footer areas; **AJAX on and off** | **no-results is almost never themed** |

📐 **Row plugins matter as much as style plugins.** Each view runs once with
*fields* and once with *rendered entity* per view mode. They produce completely
different markup from the same data.

### 4.5 Everything else that is theme surface: BUILT

| Page | What it delivers |
|---|---|
| `/tk/messages` | **all three message types**, plus several of one so the group renders as a `<ul>` rather than a paragraph |
| `/tk/form` | every form element type · required markers · descriptions · prefix/suffix · disabled · `details` · vertical tabs |
| `/tk/form` submitted empty | **the error summary AND the per-element error state**: the two things themes most often leave unstyled |
| `/tk/form/errors` | a second route on the same form, so **local tasks** have a tab strip to render |
| node `TK 01` | **threaded comments, three deep, plus one unpublished** |
| menu `tk-sweep` | **three levels**, including a deliberately long label that wraps |

⚠ **Two of these needed more than the obvious step, and both failed silently.**
The comment field existed, was correctly configured, and rendered NOTHING:
because it had never been added to the view display. With that fixed it still
rendered nothing, because anonymous users lack `access comments`. The builder
now does both and **logs the permission change every single run**, because a
fixture that loosens security without saying so would be worse than one that omits a
scenario.

📐 **Still procedures, by nature, and listed on `/tk/messages` itself:** 403 ·
maintenance mode · empty search. 404 is covered by the Functional tier.

### 4.5 Everything else that is theme surface (original list)

| Area | Scenarios |
|---|---|
| **Forms** | node form · comment form · search · contact · user login/register · **a form submitted blank so validation errors show, inline and summarized** · required markers · descriptions · `details`/vertical tabs |
| **Messages** | status · warning · error: **one of each, and several at once** |
| **Special pages** | **403 · 404 · maintenance mode · empty search results** |
| **Navigation** | **3-level menu** · **a long breadcrumb** · pager · **local tasks (tabs), primary and secondary** · local actions |
| **Comments** | threaded and flat · unpublished · anonymous · **deep threading** · paginated |
| **Other entities** | taxonomy term page with description and image · user profile · media: image, remote video, document |
| **Blocks** | core blocks: branding, search, user login, powered-by, language switcher, menu, views block, custom block type with fields |

---

## 5 · Layer 3: the cross-cutting sweep

These are not pages. They are **the same pages, looked at differently**, and
they are where a release actually gets saved.

| Check | How | Catches |
|---|---|---|
| **The console** | open DevTools, reload, read it on **every** page | a silent `TypeError`: this exact rule already caught one running under a dozen "working" checks in this lane |
| Breakpoints | each of the theme's own, not arbitrary widths | layout collapse between declared breakpoints |
| **Dark mode** | `prefers-color-scheme: dark` | a color defined only in the light block |
| **Reduced motion** | `prefers-reduced-motion: reduce` | animation that ignores the preference |
| **Forced colors** | Windows high-contrast emulation | `background-image` used to convey meaning |
| **Print** | print preview | a print stylesheet nobody has opened in years |
| Keyboard | tab through every page | invisible focus ring, unreachable control, no skip link |
| 200% zoom | browser zoom | fixed heights, clipped text |

⚠ **The instrument lies in automation.** A headless or MCP-driven tab reports
`document.hidden: true`, which suspends `requestAnimationFrame` and can return
**stale computed styles**. Measured in this lane on 2026-09-12: injecting
`.selector { color: red }` did not change the computed value at all, and a
parent's color changed between two reads with no CSS change. **Geometry
(`getBoundingClientRect`) stays reliable; paint state does not.** Anything that
depends on a JS reveal or a recent style change needs one look in a real,
focused browser.

---

## 6 · The sweep: what you actually do before a release

1. `tk:build` on both sts.local (D11) and d12a.local (D12).
2. Walk layer 1: `/admin/appearance/styleguide`.
3. Walk layer 2: every page in §4, **console open**.
4. Run layer 3 over the same pages.
5. **Diff D11 against D12.** A difference is either a D12 regression or a
   deliberate change; there is no third option, and it must be named.

📐 **Record what you ran, what you saw, and what you did not check.** A sweep
with no written result is indistinguishable from a sweep that never happened.

---

## 7 · What this does NOT cover: stated so nobody assumes it does

- **Multilingual and real RTL layout.** §4.2 includes RTL *text*; it does not
  install a second language or flip the page.
- **Layout Builder**, though it is enabled on sts.local.
- **Paragraphs Bundles.** PB has its own fixtures and its own contracts
  (`PB-CONTENT-WIDTH-CONTRACT.md`, `PB-V2-THEME-BRIDGE.md`). They are not duplicated here.
- **Performance.** No page-weight or render-time budget.
- **Cross-browser.** Chrome only unless someone says otherwise.
- **Automated visual regression.** No screenshot baseline. Deliberate for now.
  A baseline nobody re-approves becomes noise fast.

---

## 7a · What the kit found on its first run

Recorded here rather than buried in a commit message, because "did it find
anything" is the only question that decides whether this module was worth
building.

| Finding | Where | Status |
|---|---|---|
| **BOTH themes overflow horizontally on a 60-character unbroken word.** `solo` **686px**, `apex_theme` **336px**, measured on the long-word node and 0px on every other fixture node. Both genuinely scroll (`window.scrollTo(9999,0)` moves the page), so this is behavior, not a stale computed value. The content fields already set `overflow-wrap: break-word`, which does **not** reduce min-content contribution; `anywhere` does, and switching it takes both to 0 and back on restore. | `solo` **and** `apex_theme` | **open: a real defect in both, not yet fixed** |
| **A Views config key Drupal 12 removes.** A table style with no `options.class` makes Views' own updater fire *"deprecated in drupal:11.2.0 and is removed from drupal:12.0.0"*. Core decides it at `ViewsConfigUpdater.php:328`. | this kit | fixed |
| **`link_to_entity` without an explicit formatter type** throws `SchemaIncompleteException` under strict config schema checking, which is **test-only**. Nothing on a live site would have surfaced it. | this kit | fixed |
| **`langcode` is the wrong filter to expose for a select scenario**. It renders nothing on a monolingual site, so the exposed form came back with two text inputs and no select at all, while still returning HTTP 200. | this kit | fixed, and pinned by a Kernel test |
| **`allowed_values` must use the OLD associative shape**, on both majors, even though `field.storage_settings.list_string` advertises a sequence of `{value, label}` mappings. Saving the advertised shape throws. | Drupal core | worked around, documented |
| **`text_with_summary` does not exist on Drupal 12.** | Drupal core | never named by the kit |

📐 **The pattern across the last four rows: every one of them still returned
HTTP 200.** None would have been caught by "does the page load".

---

## 8 · Adding a scenario

1. Add the row to §4 **with its "catches" and its pass condition.** A scenario
   whose bug class you cannot name does not earn its place.
2. If it is category A, add the config or the generator step; if B or C, it
   lives in this document only.
3. Rebuild from zero (`tk:reset && tk:build`) and confirm it appears.
4. If it can be checked without a human, add it to `tk:verify`.

📐 **A rule without a harness decays into a suggestion.** Every scenario that
*can* become an assertion in `tk:verify` should, and the rest should say plainly
that they need eyes.
