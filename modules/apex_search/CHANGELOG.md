# Changelog

All notable changes to APEX Search are documented here.

## [Unreleased]

### Fixed: the "no engine" notice is no longer saved as a setting

The notice was an `item` element, which core treats as input, so saving the
theme settings on a site without a Search API index stored an `unavailable`
key no schema declares. It is now plain markup.

### Changed: search text follows the typography setting

Search-result text no longer carries a fixed line height; it uses the leading tokens, which derive from the setting's body line height.

### Changed: the style sheet loads where its markup is, not on every page (2026-09-12)

`ApexSearchHooks::pageAttachments()` attached `apex_search/search-presentation`
on every page of a site with an APEX theme and a usable index: **18,624 bytes
including `apex_theme/search-result`**, while the library's own header said
*"NEVER GLOBALLY"*. The guards were right and the level was wrong: an APEX
theme and a usable index are facts about the SITE, and this is a style sheet for
two PAGE states.

- **Changed** `pageAttachments()` to declare only preprocessHtml()'s
  cacheability. That still belongs on every page and a preprocess hook cannot
  declare it.
- **Added** `ApexSearchHooks::viewsPreRender()`, which attaches the style sheet
  to the `apex_search` view: the search page this module ships. Attaching to
  `$view->element` is core's own channel (`DisplayPluginBase.php:2216-2218`
  aliases it by reference), so the styling follows the view if a builder moves
  its path or embeds the display elsewhere.
- **Added** `ApexSearchHooks::blockViewAlter()`, which attaches it to any
  `facet_block:*` block on any route. **This is why the fix is two hooks and
  not a route check:** `preprocessBlock()` marks up a facets block wherever it
  is placed, so a route gate would have unstyled facets in a sidebar. It cannot
  be done in `preprocessBlock()`: `ThemeManager::render()` takes variables by
  value, so a preprocess hook's `#attached` is written to a copy.
- **Added** `ApexSearchDefaults::SEARCH_VIEW_ID`, now the one owner of the view
  machine name; `SearchEngineDetector::searchPath()` reads it too.
- **Changed** two existing assertions that were **pinning the defect**:
  `SearchHooksBehaviorTest` required the library from `pageAttachments()`, and
  `SearchPageOutputTest` required `search-presentation.css` on the front page.
  Both are inverted, not deleted.
- **Added** five unit pins and a page-level Functional control
  (`testTheStylesheetLoadsOnTheSearchPageAndNowhereElse`), each proved by the
  run in which it went red.

### Added: the six settings, wired end to end (2026-09-08)

The Stage 2 census found all six settings declared, defaulted, registered and
pinned by a drift test, and read by nothing. They now have a form, a reader
and a style sheet that answers them.

- **Added** a `Search results` accordion on the theme settings form, built by
  `ThemeSettingsSubscriber` as a module-specific section (rule 14).
- **Added** `ApexSearchHooks::preprocessHtml()`, which emits a class for each
  non-default state, and the CSS rules that answer them. Only non-default
  states emit a class, so a page does not carry six classes to say nothing was
  changed.
- **Added** `ApexSearchHooks::preprocessNode()`, which renders the search
  excerpt. Without it `search__highlight_on` styled markup that never appeared:
  the row renders a teaser, and a teaser carries no excerpt. Search API already
  exposes it as `#search_api_excerpt` for exactly this purpose, so the excerpt
  is appended to `content` and needs no template override in any theme.
- **Added** `SettingsReachTheRenderPathDriftTest`, which fails when a setting
  is declared without a form field, a reader, or a CSS rule.
- **Added** `ApexSearchDefaults::gatedSettings()` and a submit handler that
  restores the defaults behind `search__facets_on` when it is switched off
  (rule 27a). `#states` is client-side: measured in the browser, the gated
  fields go to `display: none` and stay in the DOM, and the browser posted
  `search__facet_style: list` anyway. Without the handler that value would be
  stored and would reappear when the toggle was re-checked.
- **Added** `ApexSearchHooks::preprocessBlock()`, which puts
  `apex-search-facets` on Facets' blocks. The style sheet declares its facet
  tokens and every facet rule under that class and nothing emitted it, so the
  facet half of the settings was styling a selector that did not exist. Facets
  renders `facet-item` / `facet-item__count` and knows nothing about APEX, so
  the join has to be made here; the class goes on the block wrapper only, and
  Facets' own markup is left alone.
- **Added** `ApexSearchFormBlock` (`apex_search_form`) and
  `ApexSearchBlockForm`: the search box. Core's `search_form_block` left with
  the Search module and nothing replaced it, so the suite had no way to reach
  its own search page. The block stands down when no usable index is present.
- **Added** `SearchEngineDetector::searchPath()`, which reads the results path
  off the shipped view rather than hard-coding it, so the box and the page
  cannot disagree about where search lives.
- **Changed** the settings section to vertical tabs inside its accordion —
  **Results**, **Empty state**, and **Facets**, matching the eight sibling
  sections. `#default_tab` names an explicit `#id` so the pointer cannot drift
  onto a derived one (the defect apex_preloader shipped, where the tab pointer
  named an id core never produced and silently fell back to pane 0).
- **Added** an explanation in place of the tabs when no usable Search API
  engine is present. The six settings style markup only a results page
  produces, so without one they were controls wired to nothing. The message
  distinguishes "Search API not installed" from "no index enabled", because
  those need different actions.
- **Added** `SearchHooksBehaviorTest`, which pins what the four hooks do to a
  page. Its center is rule 12b's negative control: under a non-APEX theme every
  hook must leave its argument byte-identical, because a module hook runs for
  every theme and this style sheet would otherwise load on Gin and Claro. Paired
  with a positive control, since a guard that returned early for everyone would
  pass the negative half while shipping a module that does nothing. It also
  pins two trust boundaries: an unknown stored facet style falls back rather
  than reaching a CSS class name, and the excerpt stays a plain string so
  core's `Xss::filterAdmin()` runs on it rather than this module relying on
  Search API's escaping.
- **Fixed** `array_unshift()` on a possibly-absent `$form['#submit']`, which
  would fatal on any form that lacks one. Core's theme-settings form always has
  it, which is why it went unnoticed: found by the test that constructs the
  subscriber directly.
- **Fixed** cache metadata that never bubbled. `preprocessHtml()` cannot
  declare it. A preprocess hook's `$variables` is the template bag, not a
  render array, so `config:<theme>.settings` and the `theme` context are
  declared in `pageAttachments()` instead.

### Changed: rebuilt on Search API

**This is a rebuild, not an upgrade, and it shares no configuration with the
previous version.** Core is moving the Search module to a contributed project
([policy #3476883](https://www.drupal.org/project/drupal/issues/3476883)), so
the thing the old module styled is the thing leaving core.

The machine name is unchanged by the maintainer's decision, so a site that had
this module keeps it, but everything it does is new.

- **Removed** the three v1 settings. `Disabled search filters`,
  `Use teaser mode for search results` and `Content types for search results`
  all configured core Search's advanced form. Search API has no advanced form:
  the equivalent of all three is which exposed filters a View shows, which is
  Views configuration and not this module's to own.
- **Added** soft detection of Search API. The module no longer depends on any
  search engine and reports what is missing through
  `hook_runtime_requirements()` instead of failing silently.
- **Added** a shipped server, index and `/search` page in `config/optional/`,
  so installing alongside Search API gives a working search page.
- **Added** presentation for the four things Views and Search API leave
  undesigned: facet controls, the highlight mark, the zero-results state and
  the result summary line.
- **Fixed** a defect inherited from v1: `apex_theme`'s `search-result.css`
  declared its component tokens on `.apex-search-result`, a class no template
  emitted: 0 elements against 10 `__title` elements, measured live, so three
  rule blocks had never applied. The shipped view sets that class as its row
  class, and the tokens now resolve.
