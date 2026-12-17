# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed

- Number errors on the menu block's style fields name the field instead of "Value".
- **Saved link Target**: an external link set to "Same window" opened a new tab, because every external link
  was forced to `target="_blank"`. The Target saved on a link now wins, for external and internal links; an external
  link with none saved still opens a new tab with `rel="noopener"`. The hidden "(opens in new tab)" text appears on
  every link that opens a new tab and on no other, and a parent link no longer prints two `target` attributes.

- **Maximum depth from level 3 and deeper**: a block starting at level 3+ showed more levels than its
  depth setting (the formula copied from core's menu block is right only at level 2), so a one-level bar opened
  the current item's children as a dropdown. The depth now counts from the starting level.

### Added

- **Fold on small screens** for the sidebar type (`menu__sidebar_fold_on`,
  off by default): below the block's breakpoint the menu is closed behind a
  disclosure button, so a long section menu no longer pushes the page
  content down on phones. Show and hide rules live in each sidebar
  breakpoint file; behavior in `js/menu/apex-menu-side-fold.js`.

### Changed (accessibility: W3C disclosure navigation)

- **Every menu type and mode is now a W3C APG disclosure navigation**, the pattern the ARIA Authoring Practices
  recommend for site navigation: plain lists of links and buttons with `aria-expanded` / `aria-controls`. The
  `menubar`, `menu`, `menuitem` and `none` roles, `aria-haspopup`, `aria-orientation` and the roving tabindex are
  removed; they promised an application menu that site navigation does not provide. Pinned by
  `ApexMenuOutputTest::testMarkupIsDisclosureNavigation`.
- **Keyboard support is part of every menu, with no setting.** Tab, Enter, Space and Escape work everywhere; the
  optional APG keys (Down/Right, Up/Left, Home, End, no wrapping, mirrored in RTL) ship in one small file,
  `js/keyboard/apex-menu-keyboard.js`, attached by every menu. It replaces seven menubar modules
  (`apex-keyboard-core/aria/focus/navigation/megamenu/template-parser/utils.js`) and the debug
  `apex-keyboard-aria-cleanup.js`; the block form's Accessibility tab, which held only the old opt-in, is gone.
- **Hover mode opens a submenu on pointer hover or on its button, never on keyboard focus alone**, so `aria-expanded`
  always matches the screen. The hover style sheets open on `.apex-menu__item--open` instead of `:focus-within`.
- **Basic gets a small disclosure script** (`js/menu/apex-menu-basic.js`): the toggler buttons work, `aria-expanded` is
  kept true while a submenu is open, Escape closes it or dismisses a hover-opened one (WCAG 1.4.13), and focus leaving
  a branch closes it. Basic still loads no menu-core JS.
- The focus ring (`apex-menu-keyboard.css`) now applies to every menu, on `:focus-visible`.

### Fixed (accessibility)

- **Escape:** a click-mode sidebar and every standard or mega menu below its breakpoint had no Escape; Escape now
  closes the innermost open submenu (then the mobile menu) and returns focus to its button. In hover mode, Escape from
  a link inside a dropdown closed nothing when that link's own item had a closed submenu; it now closes the innermost
  open dropdown.
- **Tab out of an open click-mode dropdown left it open** over the page; focus leaving the branch now closes it.
- **Mega menu columns were visible but unreachable**: the close paths marked every nested list inert, `aria-hidden`
  and `tabindex="-1"`, including the columns a mega panel always shows, and in hover mode focus or the pointer leaving
  a column did the same to it. Above the breakpoint a mega panel's nested lists are now layout columns, not
  disclosures: opening the panel lifts that state at every depth (`revealLayoutColumns()`), a column header's button
  toggles nothing and reports `aria-expanded="true"`, and the hover state machine skips them, so Tab, Shift+Tab and
  screen readers reach every column link (WCAG 2.1.1, 2.4.3, 4.1.2).
- **Small-screen Escape right after Enter was dropped** by the click debounce; it now calls the close operations
  directly.
- **A re-attached hover menu bound its listeners twice**, so the toggler's click canceled itself; binding is now
  guarded per element.
- **Broken ids:** each submenu `<ul>` carried two `id` attributes, and the mobile toggle's `aria-controls` named an id
  that did not exist (`|` binds before `~` in Twig, so `clean_unique_id` ran twice). One id per list now, shared with
  the toggle.
- A no-link parent button no longer reads its title twice ("Services Services sub-navigation").

### Fixed

- Mega menu: a column heading and its child links share one left edge. The icon and badge modules set
  `align-items: center` on menu items, which in a mega column (a vertical box) centerd the heading and its child list
  separately; mega column items now align to the start (`apex-menu-mega.css`).

_Pre-release alpha. Twenty-eight runtime commits landed between the alpha tag
and 2026-08-23 without being logged. **Most of them repaired keyboard
navigation**, which was broken in many independent ways at once._

### Fixed (cache)

- **The menu keeps the provider's max-age and the badges' max-age.** `preprocessApexMenu()` merged only the badge and icon providers' tags and contexts, before any badge was built. It now builds one `CacheableMetadata` collector, passes it to `MenuItemProcessor::processItems()` / `scanForFeatures()` (new required argument) and applies it afterwards, so the badge owner's time-dependent max-age reaches the menu and the block wrapper. `mergeProviderCacheability()` is removed.

### Fixed (page listeners)

- **A fragment attach no longer adds a page-level listener.** Core runs attach() again for every Ajax, BigPipe and dialog fragment. `apex-menu.js` added one more document `click` (outside-click close) each time, and `apex-menu-mobile.js` one more window `pageshow` per attach batch and, when no hamburger was found, one more window `load`. All three are now bound once per page with `once()` on `document.documentElement`; the `pageshow` reset reads the live set of wired hamburgers. The `load` fallback is armed only while the page is still loading, and it skips a hamburger attach() already wired, which before `load` used to get a second click handler that detach() could not remove. Tests: `FragmentAttachAddsNoGlobalListenerTest` (apex), `MenuMobileLateInitTest`.
- **Menus keep resetting on a breakpoint change after the visitor goes Back.** `apex-menu-state-manager.js` called `cleanup()` on `beforeunload` and on every `pagehide`, including the one that puts the page into the back/forward cache. That disconnected the ResizeObserver and cleared every registered resize handler, and only attach() adds them back, which does not run on a bfcache restore: an open submenu stayed open across 992 px and the hamburger's tabindex stopped following the width. Both listeners and `cleanup()` are removed; a discarded document frees them itself. Tests: `MenuStateSurvivesBfcacheTest`, `PageTeardownHasRestorePathDriftTest` (apex).

### Changed

- **Menu line heights follow the typography setting.** `--apex-menu-line-height` reads `--apex-leading-normal` and the mega menu's compact line height reads `--apex-leading-snug`, both derived from the owner's body line height, instead of the fixed `--apex-leading-base` (1.5) and `--apex-leading-lg` (1.4).

### Fixed — keyboard navigation

- **The keyboard did not open submenus at all on a stock install.**
- **Enter and Space now land inside the submenu they open**, instead of opening
  it and leaving focus outside.
- **One Escape no longer closes two levels** of menu at once.
- **ArrowLeft exits a submenu again**: the sidebar flag it depends on was
  false.
- **Hover mode had no dismissal at all**, and it now listens to focus so a
  keyboard user can leave it.
- Hover mode is no longer offered a speed setting it ignores.
- **The off-canvas sidebar can be used with a keyboard.** Opening it now moves
  focus into the panel (the first item could not take focus while the panel's
  `visibility` transition was starting), and Tab walks every visible link and
  button in it, including expanded submenus and non-menu blocks, instead of
  returning to the close button on every press. The focus trap, Escape and
  `inert` on close are unchanged.
- **Escape closes a click-mode dropdown.** Above the breakpoint, Escape on a
  standard or mega menu in click mode closes the innermost open submenu (on
  its toggler or inside it), one level per press with keyboard navigation on
  or off, and returns focus to that submenu's toggler. Before, only hover
  mode and links inside a keyboard-enabled submenu answered Escape.
- In the off-canvas sidebar, a submenu that is sliding shut no longer counts
  as a Tab stop.

### Fixed — other

- **The sidebar panel was found once, at load.** An unrelated attach could
  re-initialize a released panel (once() ignores its context for an
  element), and a panel replaced by a fragment was never wired. The panel is
  now looked up in each attached context and initialized only when that
  context holds it. A detach of an OPEN panel closes it first, so no trigger
  outside the fragment keeps announcing `aria-expanded="true"`.
- **The hamburger's state followed the tap, not the menu.** It set
  `aria-expanded` and `is-toggled` before an open or close the state manager
  could skip. It now sets them only after one ran, and closing a menu returns
  focus to that menu's own hamburger, not the first one on the page.
- **Escape right after opening the sidebar left it open with Escape dead.**
  The state manager's 50ms hold blocked a component's own next operation, and
  the sidebar toggle carried on with its side effects after a skipped close
  (listeners removed, panel still open) or a skipped open (focus trap on a
  closed panel). A component now never blocks itself, so its latest input
  wins. `coordinateMenuOperation()` returns whether it ran, and the sidebar
  and hamburger skip their side effects when it did not. The hold's timer
  clears only the entry it set. Priority between components is unchanged.
  Pinned by `MenuStateLockTest`.
- **The hamburger, submenu repositioning and the sidebar panel tore down
  page-level state on any fragment detach.** Ajax, BigPipe and dialog close
  detach fragments with the default `'unload'` trigger. The hamburger dropped
  its resize handler, repositioning dropped the window resize listener that
  wires a menu loaded below the breakpoint, and the sidebar removed Escape,
  focus trap and outside click from an open panel. Each now releases only
  what the detached context holds (the last hamburger, the last menu, the
  panel itself), removes the released `once()` marks and listeners so a
  re-attach wires them exactly once, and registers its component again on
  attach. The sidebar's trigger buttons are now read live and bound in every
  attached context through one shared handler, so an open button swapped in
  by a fragment opens the panel. Pinned by
  `MenuMobileSurvivesFragmentDetachTest`,
  `MenuRepositionsSurvivesFragmentDetachTest` and
  `MenuSideSurvivesFragmentDetachTest`.
- **Block configuration reached a CSS declaration with no allowlist.**
- **The debug field advertised two console commands and neither worked.**
- Two dead flags in one object, and the search that proved the first found the
  second.

### Changed

- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
