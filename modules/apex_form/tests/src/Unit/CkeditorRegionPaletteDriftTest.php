<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Pins how CKEditor 5 takes its colors on an APEX page.
 *
 * Three facts, each a way the owner's 2026-10-06 bug (light text on a white
 * editor under a dark scheme) could come back without any other test
 * noticing:
 *
 * - (a) No apex_theme rule paints `color: var(--r-text)` onto text elements
 *   (the rule that once did is gone; regions paint their boundary and text
 *   inherits), so inside the editor CKEditor's own color is what text takes.
 * - (b) Every `--ck-color-*` (and `--ck-content-font-color`) apex_form
 *   sets is fed from a `--r-*` or `--apex-*` token and nothing else (no
 *   literal color), and is a variable CKEditor really defines.
 * - (c) Every variable in self::REQUIRED is still defined by CKEditor's theme
 *   (read from core's vendored build, so an upgrade that renames one goes
 *   red) and is set by the integration.
 * - (d) The script mirrors exactly the region tokens the stylesheet reads.
 * - (e) The editor reads all fifteen registered `--r-*` variables.
 * - (f) Every CKEditor variable whose default is a literal color is set
 *   from a token or listed in self::LEFT_AS_CKEDITOR with a reason.
 *
 * CKEditor declares its variables on `:root`, where each derived one (for
 * example `--ck-color-panel-background: var(--ck-color-base-background)`) is
 * resolved once and inherited as a value. Setting the base variable on an
 * editor therefore does not move the derived ones, which is why each derived
 * variable is listed and set itself.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_form')]
final class CkeditorRegionPaletteDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * The integration stylesheet, relative to the module.
   */
  private const INTEGRATION = '/css/components/apex-form-ckeditor5.css';

  /**
   * The script that mirrors region tokens, relative to the module.
   */
  private const SCRIPT = '/js/apex-form-ckeditor5.js';

  /**
   * The theme stylesheet holding the region text rule, from the repo root.
   */
  private const REGION_RULES = '/themes/apex_theme/css/base/apex-variables-regions.css';

  /**
   * The registrations of the region variables, from the repo root.
   */
  private const REGION_REGISTRY = '/modules/apex/css/base/apex-region-properties.css';

  /**
   * CKEditor 5's vendored build, relative to core.
   */
  private const CKEDITOR_BUILD = '/assets/vendor/ckeditor5/ckeditor5-dll/ckeditor5-dll.js';

  /**
   * The element list the removed region text rule colored.
   */
  private const TEXT_RULE_ELEMENTS = ':where(p, span, div, li, td, th, small)';

  /**
   * A text element or wrapper the removed rule colored, as a regex.
   */
  private const TEXT_ELEMENT_TOKEN = '/(?<![\w.#-])(?:p|span|div|li|td|th|small)(?![\w-])|\.(?:field|views-field|block)(?![\w-])/';

  /**
   * The exclusion the removed region text rule carried.
   */
  private const EXCLUSION = ':where(:not(.ck-content, .ck-content *))';

  /**
   * The CKEditor variables this test governs, as a regex fragment.
   *
   * `--ck-color-*`, plus `--ck-content-font-color`: CKEditor paints the
   * editable's text from that one (`.ck-content{color:var(...)}`), not from
   * `--ck-color-text`. Plus the Style grid's and the accessibility help
   * dialog's own color variables, which are not named `--ck-color-*`.
   */
  private const VARIABLE = '--ck-(?:color-[a-z0-9-]+|content-font-color|style-panel-button-[a-z-]*(?:background|color)|accessibility-help-dialog-[a-z-]*color)';

  /**
   * CKEditor colors left at CKEditor's own value, each with its reason.
   *
   * Every other `:root` variable whose CKEditor default is a literal color
   * must be set by the integration (see
   * ::testEveryLiteralColorIsSetOrListed()).
   */
  private const LEFT_AS_CKEDITOR = [
    '--ck-color-base-action' => 'A status hue, not a surface text sits on.',
    '--ck-color-base-error' => 'A status hue, not a surface text sits on.',
    '--ck-color-button-cancel' => 'A status hue, not a surface text sits on.',
    '--ck-color-button-save' => 'A status hue, not a surface text sits on.',
    '--ck-color-light-red' => 'A status hue, not a surface text sits on.',
    '--ck-color-color-grid-check-icon' => 'A status hue, not a surface text sits on.',
    '--ck-color-upload-bar-background' => 'A status hue, not a surface text sits on.',
    '--ck-color-focus-error-shadow' => 'A translucent shade over what is beneath.',
    '--ck-color-focus-disabled-shadow' => 'A translucent shade over what is beneath.',
    '--ck-color-link-fake-selection' => 'A translucent shade over what is beneath.',
    '--ck-color-link-selected-background' => 'A translucent shade over what is beneath.',
    '--ck-color-shadow-drop' => 'A translucent shade over what is beneath.',
    '--ck-color-shadow-drop-active' => 'A translucent shade over what is beneath.',
    '--ck-color-shadow-inner' => 'A translucent shade over what is beneath.',
    '--ck-color-switch-button-inner-shadow' => 'A translucent shade over what is beneath.',
    '--ck-dialog-overlay-background-color' => 'A translucent shade over what is beneath.',
    '--ck-color-resizer-tooltip-background' => 'One half of a pair CKEditor paints itself (with -text).',
    '--ck-color-resizer-tooltip-text' => 'One half of a pair CKEditor paints itself (with -background).',
    '--ck-powered-by-background' => 'One half of a pair CKEditor paints itself (with -text-color).',
    '--ck-powered-by-text-color' => 'One half of a pair CKEditor paints itself (with -background).',
    '--ck-evaluation-badge-background' => 'One half of a pair CKEditor paints itself (with -text-color).',
    '--ck-evaluation-badge-text-color' => 'One half of a pair CKEditor paints itself (with -background).',
    '--ck-color-widget-blurred-border' => 'CKEditor\'s own widget outline, drawn on no text.',
    '--ck-color-widget-hover-border' => 'CKEditor\'s own widget outline, drawn on no text.',
    '--ck-color-highlight-background' => 'The Highlight plugin\'s marker; core ships no Highlight plugin.',
    // Plugin builds core vendors (core/assets/vendor/ckeditor5/*/).
    '--ck-content-color-image-caption-background' => 'Reverted on the caption in apex-form-ckeditor5-content.css, so the page\'s styling shows.',
    '--ck-content-color-image-caption-text' => 'Reverted on the caption in apex-form-ckeditor5-content.css, so the page\'s styling shows.',
    '--ck-content-color-table-caption-background' => 'Reverted on the caption in apex-form-ckeditor5-content.css, so the page\'s styling shows.',
    '--ck-content-color-table-caption-text' => 'Reverted on the caption in apex-form-ckeditor5-content.css, so the page\'s styling shows.',
    '--ck-table-content-default-border-color' => 'Reverted on the table in apex-form-ckeditor5-content.css, so the page\'s styling shows.',
    '--ck-table-layout-default-border-color' => 'A layout table\'s editing outline, drawn on no text.',
    '--ck-table-border-none-helper-line-color' => 'An editing guide line, drawn on no text.',
    '--ck-show-blocks-border-color' => 'Show blocks\' editing outline, drawn on no text.',
    '--ck-color-table-focused-cell-background' => 'A translucent shade over what is beneath.',
    '--ck-table-selected-cell-background' => 'A translucent shade over what is beneath.',
    '--ck-color-table-caption-highlighted-background' => 'A brief highlight while a caption is placed, not a resting surface.',
    '--ck-color-image-caption-highlighted-background' => 'A brief highlight while a caption is placed, not a resting surface.',
    '--ck-color-image-upload-icon' => 'One half of a pair CKEditor paints itself (with -background).',
    '--ck-color-image-upload-icon-background' => 'One half of a pair CKEditor paints itself (with the icon).',
    '--ck-color-upload-placeholder-loader' => 'A progress spinner, drawn on no text.',
    '--ck-color-code-block-label-background' => 'One half of a pair CKEditor paints itself (white label text).',
    '--ck-color-media-embed-placeholder-url-text' => 'Core embeds media with its own drupal-media plugin, not this placeholder.',
    '--ck-html-embed-source-disabled-color' => 'Core loads no HTML embed plugin.',
    '--ck-content-highlight-marker-yellow' => 'Core loads no Highlight plugin.',
    '--ck-content-highlight-marker-green' => 'Core loads no Highlight plugin.',
    '--ck-content-highlight-marker-pink' => 'Core loads no Highlight plugin.',
    '--ck-content-highlight-marker-blue' => 'Core loads no Highlight plugin.',
    '--ck-content-highlight-pen-red' => 'Core loads no Highlight plugin.',
    '--ck-content-highlight-pen-green' => 'Core loads no Highlight plugin.',
    '--ck-content-color-mention-background' => 'Core loads no Mention plugin.',
    '--ck-content-color-mention-text' => 'Core loads no Mention plugin.',
    '--ck-color-minimap-iframe-outline' => 'Core loads no Minimap plugin.',
    '--ck-color-minimap-iframe-shadow' => 'Core loads no Minimap plugin.',
    '--ck-color-minimap-progress-background' => 'Core loads no Minimap plugin.',
    '--ck-color-restricted-editing-exception-background' => 'Core loads no restricted editing plugin.',
    '--ck-color-restricted-editing-exception-hover-background' => 'Core loads no restricted editing plugin.',
    '--ck-color-restricted-editing-exception-brackets' => 'Core loads no restricted editing plugin.',
    '--ck-color-restricted-editing-selected-exception-background' => 'Core loads no restricted editing plugin.',
    '--ck-color-restricted-editing-selected-exception-brackets' => 'Core loads no restricted editing plugin.',
    '--ck-image-processing-highlight-color' => 'Core loads no CKBox plugin.',
    '--ck-image-processing-background-color' => 'Core loads no CKBox plugin.',
  ];

  /**
   * The CKEditor variables the brief names, which the integration must set.
   *
   * The editable's text, base background/foreground/border/text, text,
   * toolbar, buttons on, hover and active, dropdown and panel backgrounds,
   * focus border, link and balloon panels (with the balloon's action
   * button), list and input colors.
   */
  private const REQUIRED = [
    '--ck-content-font-color',
    '--ck-color-base-background',
    '--ck-color-base-foreground',
    '--ck-color-base-border',
    '--ck-color-base-text',
    '--ck-color-text',
    '--ck-color-toolbar-background',
    '--ck-color-toolbar-border',
    '--ck-color-button-default-hover-background',
    '--ck-color-button-default-active-background',
    '--ck-color-button-on-background',
    '--ck-color-button-on-hover-background',
    '--ck-color-button-on-active-background',
    '--ck-color-button-on-color',
    '--ck-color-button-action-background',
    '--ck-color-button-action-text',
    '--ck-color-dropdown-panel-background',
    '--ck-color-dropdown-panel-border',
    '--ck-color-panel-background',
    '--ck-color-panel-border',
    '--ck-color-focus-border',
    '--ck-color-link-default',
    '--ck-color-tooltip-background',
    '--ck-color-tooltip-text',
    '--ck-color-list-background',
    '--ck-color-list-button-hover-background',
    '--ck-color-list-button-on-background',
    '--ck-color-list-button-on-text',
    '--ck-color-input-background',
    '--ck-color-input-border',
    '--ck-color-input-text',
    '--ck-color-labeled-field-label-background',
  ];

  /**
   * Fact (a): no element-level region text rule can reach the editor.
   *
   * Until 2026-10-07 apex_theme painted `color: var(--r-text)` straight onto
   * p/span/div/li/td/th/small and `.field/.views-field/.block`, and this test
   * pinned the `.ck-content` exclusion on that rule. The rule is gone: each
   * region now paints `color` on its own boundary (RegionTextColorContractTrait)
   * and text inherits, so inside the editor `.ck-content`'s own color (fed by
   * apex_form) is what the editor's text inherits. A returning element rule
   * would paint the region's text over the editor again, whatever its
   * background, so it fails here.
   */
  public function testNoElementTextRuleReachesTheEditor(): void {
    $css = $this->stripComments($this->readTheme());

    $textRules = 0;
    $offenders = [];
    preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER);
    foreach ($rules as [, $selectorList, $body]) {
      if (!preg_match('/(^|;|\s)color\s*:\s*var\(--r-text\)/', $body)) {
        continue;
      }
      $textRules++;
      array_push($offenders, ...$this->elementTextSelectors($selectorList));
    }

    // Control: the scan must see the region stylesheet's other
    // `color: var(--r-text)` rules (::target-text and friends), or a pass
    // here would be a pass on nothing.
    $this->assertGreaterThanOrEqual(1, $textRules, 'No `color: var(--r-text)` rule was read from ' . self::REGION_RULES . '.');
    // Control: the matcher must flag the removed rule itself.
    $this->assertNotSame([], $this->elementTextSelectors(
      '.apex-page ' . self::TEXT_RULE_ELEMENTS . ':not(:has(svg))' . self::EXCLUSION
      . ",\n.apex-page :where(.field, .views-field, .block)",
    ), 'The matcher no longer recognizes the removed element text rule.');

    $this->assertSame([], $offenders, 'apex_theme paints the region text color on elements again, which reaches `.ck-content` and beats every color a component sets on its wrapper. Set it on the region boundary instead: ' . implode(' | ', $offenders));
  }

  /**
   * Returns the selectors in a list that name a text element the removed rule colored.
   *
   * @param string $selectorList
   *   A selector list.
   *
   * @return list<string>
   *   Each selector naming p/span/div/li/td/th/small or
   *   `.field/.views-field/.block`, anywhere in it (`:where()` included).
   */
  private function elementTextSelectors(string $selectorList): array {
    $found = [];
    foreach (preg_split('/,(?![^()]*\))/', $selectorList) ?: [] as $selector) {
      if (preg_match(self::TEXT_ELEMENT_TOKEN, $selector)) {
        $found[] = trim((string) preg_replace('/\s+/', ' ', $selector));
      }
    }
    return $found;
  }

  /**
   * Fact (b): every variable set is a token, and is CKEditor's.
   */
  public function testEveryVariableIsFedFromAToken(): void {
    $set = $this->integrationDeclarations();
    $known = $this->ckeditorVariables();

    foreach ($set as $index => [$name, $value]) {
      $this->assertContains($name, $known, sprintf(
        'apex-form-ckeditor5.css sets %s, which CKEditor 5 does not define. '
        . 'A misspelt or renamed variable paints nothing.',
        $name,
      ));
      $this->assertMatchesRegularExpression('/var\(--(r|apex)-/', $value, sprintf(
        '%s (declaration %d) is not fed from a --r-* or --apex-* token: %s',
        $name,
        $index,
        $value,
      ));
      // Nothing may remain once tokens and color-mix() syntax are removed:
      // no hex, rgb(), hsl() or named color.
      $rest = preg_replace(
        [
          '/var\(--(r|apex)-[a-z0-9-]+\)/',
          '/color-mix\(\s*in srgb\s*,/',
          // A token painted as a layer over another (CKEditor reads these
          // through the `background` shorthand).
          '/\blinear-gradient\(/',
          '/\b\d+(\.\d+)?%/',
          '/\btransparent\b/',
          '/[(),\s]/',
        ],
        '',
        $value,
      );
      $this->assertSame('', $rest, sprintf(
        '%s carries a literal besides tokens: `%s` (left over: `%s`).',
        $name,
        $value,
        $rest,
      ));
    }
  }

  /**
   * Fact (c): every variable the brief names exists in CKEditor and is set.
   */
  public function testEveryRequiredVariableIsDefinedAndSet(): void {
    $known = $this->ckeditorVariables();
    // Only the unconditional palette counts: a variable set solely inside
    // `@media (prefers-contrast: more)` is missing for everyone else.
    $setNames = array_unique(array_column($this->integrationDeclarations(FALSE), 0));

    foreach (self::REQUIRED as $name) {
      $this->assertContains($name, $known, sprintf(
        'CKEditor 5 no longer defines %s (core%s). An upgrade renamed or '
        . 'removed it: find its successor in the build and feed that instead.',
        $name,
        self::CKEDITOR_BUILD,
      ));
      $this->assertContains($name, $setNames, sprintf(
        'apex-form-ckeditor5.css does not set %s, so it keeps CKEditor\'s '
        . 'light default under a dark region.',
        $name,
      ));
    }
  }

  /**
   * Fact (f): every CKEditor literal color is set here, or listed with why.
   *
   * Measured 2026-10-08: the Style grid's labels (#f0f0f0) and the
   * accessibility help dialog's key names (#ededed) kept CKEditor's light
   * backgrounds under the region's light text on a dark scheme, 1.18:1 and
   * 1.14:1, because neither variable is named `--ck-color-*` and nothing
   * asked about them. A new literal color in a CKEditor upgrade now fails
   * here until it is either fed from a token or listed in
   * self::LEFT_AS_CKEDITOR with a reason.
   */
  public function testEveryLiteralColorIsSetOrListed(): void {
    $literals = $this->ckeditorLiteralColors();
    $set = array_column($this->integrationDeclarations(), 0);

    // Control: the scan must find the two that were measured failing.
    $this->assertArrayHasKey('--ck-style-panel-button-label-background', $literals);
    $this->assertArrayHasKey('--ck-accessibility-help-dialog-code-background-color', $literals);
    // Control: removing one set variable must make it show up as missing.
    $this->assertContains(
      '--ck-style-panel-button-label-background',
      $this->unhandled($literals, array_diff($set, ['--ck-style-panel-button-label-background'])),
      'The check cannot see an unset literal color.',
    );

    $this->assertSame([], $this->unhandled($literals, $set), 'CKEditor paints these with a literal color that the integration neither sets from a region token nor lists in LEFT_AS_CKEDITOR with a reason.');

    foreach (array_keys(self::LEFT_AS_CKEDITOR) as $name) {
      $this->assertArrayHasKey($name, $literals, "$name is listed as left to CKEditor, but CKEditor no longer gives it a literal color: drop it from the list.");
      $this->assertNotContains($name, $set, "$name is both set and listed as left to CKEditor.");
    }
  }

  /**
   * The literal colors that are neither set nor listed.
   *
   * @param array<string, string> $literals
   *   CKEditor's literal colors, by name.
   * @param list<string> $set
   *   The names the integration sets.
   *
   * @return list<string>
   *   The unhandled names, sorted.
   */
  private function unhandled(array $literals, array $set): array {
    $missing = array_values(array_diff(array_keys($literals), $set, array_keys(self::LEFT_AS_CKEDITOR)));
    sort($missing);
    return $missing;
  }

  /**
   * Fact (d): the JS mirrors exactly the region tokens the stylesheet reads.
   *
   * Js/apex-form-ckeditor5.js copies `TOKENS` onto CKEditor's body wrapper,
   * which sits outside every region. A token the stylesheet reads but the JS
   * does not copy is unset there, and the floating UI loses that color; one
   * the JS copies but nothing reads is dead weight. A region token is every
   * `--r-*` and every `--apex-*` declared at apex_theme's color boundary
   * (`--apex-form-border-color`): those are recomputed per region on
   * `.apex-page` and its containers, so they do NOT reach the wrapper unaided
   * and must be copied like `--r-*`. Other `--apex-*` tokens are global.
   */
  public function testTheScriptMirrorsEveryRegionTokenTheStylesheetReads(): void {
    $boundary = $this->boundaryTokens();
    $css = $this->stripComments($this->read(dirname(__DIR__, 3) . self::INTEGRATION));
    preg_match_all('/var\((--(?:r|apex)-[a-z0-9-]+)\)/', $css, $read);
    $read = array_values(array_filter(
      array_unique($read[1]),
      static fn (string $token): bool => str_starts_with($token, '--r-') || in_array($token, $boundary, TRUE),
    ));
    sort($read);

    $js = $this->read(dirname(__DIR__, 3) . self::SCRIPT);
    $this->assertSame(1, preg_match('/const TOKENS = \[([^\]]*)\]/', $js, $list), 'TOKENS was not found in ' . self::SCRIPT . '.');
    preg_match_all("/'([^']+)'/", $list[1], $copied);
    $copied = $copied[1];
    sort($copied);

    // Control: neither side may be empty.
    $this->assertNotEmpty($read);
    $this->assertSame($read, $copied, sprintf(
      'apex-form-ckeditor5.css reads %s but apex-form-ckeditor5.js copies %s '
      . 'onto the body wrapper. They must be the same set.',
      implode(', ', $read),
      implode(', ', $copied),
    ));
  }

  /**
   * Fact (e): the editor follows all fifteen registered region variables.
   *
   * Owner, 2026-10-06: "you have 15 variables. you can match them with
   * CKeditor variables so we will have same style follow the theme". The
   * fifteen are read from their registrations (apex-region-properties.css),
   * so a sixteenth fails here until the editor maps it. `--r-heading` is the
   * one the integration does not read itself: CKEditor has no heading
   * variable, and apex_theme's heading rule already colors every heading on
   * an APEX page, editable included, so it is pinned that the rule still
   * does and is not excluded from `.ck-content`.
   */
  public function testTheEditorReadsEveryRegionVariable(): void {
    $registry = $this->stripComments($this->read($this->repoRoot() . self::REGION_REGISTRY));
    preg_match_all('/@property\s+(--r-[a-z0-9-]+)\s*\{/', $registry, $registered);
    $registered = $registered[1];
    // Control: the registry must have been read.
    $this->assertCount(15, $registered, 'Expected the 15 registered region variables in ' . self::REGION_REGISTRY . '.');

    $css = $this->stripComments($this->read(dirname(__DIR__, 3) . self::INTEGRATION));
    $missing = array_values(array_filter(
      $registered,
      static fn (string $token): bool => $token !== '--r-heading' && !str_contains($css, 'var(' . $token . ')'),
    ));
    $this->assertSame([], $missing, 'apex-form-ckeditor5.css does not read these region variables, so the editor does not follow them: ' . implode(', ', $missing));

    $theme = $this->stripComments($this->readTheme());
    $this->assertSame(1, preg_match('/(\.apex-page :is\(h1, h2, h3, h4, h5, h6\),[^{]*)\{\s*color:\s*var\(--r-heading\);/', $theme, $rule), 'apex_theme\'s heading rule (color: var(--r-heading)) was not found; the editor\'s headings no longer follow the theme.');
    $this->assertStringNotContainsString('ck-content', $rule[1], 'apex_theme\'s heading rule excludes `.ck-content`; the editor\'s headings no longer take --r-heading.');
  }

  /**
   * Reads the `--apex-*` tokens apex_theme declares at its color boundary.
   *
   * The boundary is the rule whose selectors include
   * `:where(.apex-page) :where(.apex-region-slot)`, where the region palette
   * is recomputed for every container.
   *
   * @return list<string>
   *   Token names.
   */
  private function boundaryTokens(): array {
    $css = $this->stripComments($this->readTheme());
    preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER);
    $tokens = [];
    $boundaries = 0;
    foreach ($rules as [, $selectorList, $body]) {
      if (!str_contains($selectorList, ':where(.apex-page) :where(.apex-region-slot)')) {
        continue;
      }
      $boundaries++;
      preg_match_all('/(--apex-[a-z0-9-]+)\s*:/', $body, $found);
      array_push($tokens, ...$found[1]);
    }
    // Control: the boundary (and its high-contrast twin) must be found.
    $this->assertGreaterThanOrEqual(1, $boundaries, 'The color boundary rule was not found in ' . self::REGION_RULES . '.');
    return array_values(array_unique($tokens));
  }

  /**
   * Reads every governed declaration in the integration stylesheet.
   *
   * @param bool $withMedia
   *   FALSE to leave out declarations inside `@media` blocks.
   *
   * @return list<array{0: string, 1: string}>
   *   Name and value pairs, in source order.
   */
  private function integrationDeclarations(bool $withMedia = TRUE): array {
    $css = $this->stripComments($this->read(dirname(__DIR__, 3) . self::INTEGRATION));
    if (!$withMedia) {
      $css = $this->stripMediaBlocks($css);
    }
    preg_match_all('/(' . self::VARIABLE . ')\s*:\s*([^;}]+);/', $css, $matches, PREG_SET_ORDER);

    $declarations = [];
    foreach ($matches as $match) {
      $declarations[] = [$match[1], trim($match[2])];
    }
    // Control: an empty scan would pass (b) on nothing.
    $this->assertGreaterThanOrEqual(count(self::REQUIRED), count($declarations));

    return $declarations;
  }

  /**
   * Reads the names CKEditor 5 declares on `:root` in core's vendored build.
   *
   * @return list<string>
   *   Variable names.
   */
  private function ckeditorVariables(): array {
    // Plugin builds declare their own variables (the Style grid's live in
    // style/style.js), so every build core vendors is read.
    $files = glob($this->coreRoot() . '/assets/vendor/ckeditor5/*/*.js') ?: [];
    $build = implode("\n", array_map(fn (string $file): string => $this->read($file), $files));
    preg_match_all('/:root\{([^{}]*)\}/', $build, $blocks);

    $names = [];
    foreach ($blocks[1] as $block) {
      preg_match_all('/(' . self::VARIABLE . '):/', $block, $found);
      array_push($names, ...$found[1]);
    }
    $names = array_values(array_unique($names));
    // Control: the build is minified JS; a pattern that stopped matching
    // would make every name look "removed" or every check vacuous.
    $this->assertContains('--ck-color-base-background', $names);
    $this->assertGreaterThan(50, count($names));

    return $names;
  }

  /**
   * Reads CKEditor's `:root` variables whose value is a literal color.
   *
   * @return array<string, string>
   *   The value, by variable name.
   */
  private function ckeditorLiteralColors(): array {
    // The main build and every plugin build core vendors: the Style grid's
    // and the tables' variables live in their plugin's own file.
    $files = glob($this->coreRoot() . '/assets/vendor/ckeditor5/*/*.js') ?: [];
    $this->assertContains($this->coreRoot() . self::CKEDITOR_BUILD, $files);
    $build = implode("\n", array_map(fn (string $file): string => $this->read($file), $files));
    preg_match_all('/:root\{([^{}]*)\}/', $build, $blocks);

    $colors = [];
    foreach ($blocks[1] as $block) {
      preg_match_all('/(--ck-[a-z0-9-]+):\s*(#[0-9a-fA-F]{3,8}|(?:rgba?|hsla?)\([^)]*\))\s*(?:;|$)/', $block, $found, PREG_SET_ORDER);
      foreach ($found as $match) {
        $colors[$match[1]] ??= $match[2];
      }
    }
    // Control: a pattern that stopped matching would pass on nothing.
    $this->assertGreaterThan(80, count($colors));

    return $colors;
  }

  /**
   * Returns core's directory, wherever this checkout keeps it.
   */
  private function coreRoot(): string {
    $file = (new \ReflectionClass(\Drupal::class))->getFileName();
    $this->assertIsString($file);
    // core/lib/Drupal.php.
    return dirname($file, 2);
  }

  /**
   * Reads apex_theme's region rules, skipping when the theme is absent.
   *
   * The module ships without apex_theme; these facts are about the pair.
   *
   * @return string
   *   The stylesheet.
   */
  private function readTheme(): string {
    $path = $this->repoRoot() . self::REGION_RULES;
    if (!file_exists($path)) {
      $this->markTestSkipped('apex_theme is not present in this checkout.');
    }
    return $this->read($path);
  }

  /**
   * Returns the repository root (the directory holding themes/).
   */
  private function repoRoot(): string {
    return self::requireMonorepoRoot();
  }

  /**
   * Reads a file, failing loudly when it is missing.
   *
   * @param string $path
   *   An absolute path.
   *
   * @return string
   *   The contents.
   */
  private function read(string $path): string {
    $this->assertFileExists($path);
    $contents = file_get_contents($path);
    $this->assertIsString($contents);
    return $contents;
  }

  /**
   * Removes every `@media` block, nested braces included.
   *
   * @param string $css
   *   A stylesheet without comments.
   *
   * @return string
   *   The stylesheet without its `@media` blocks.
   */
  private function stripMediaBlocks(string $css): string {
    while (($start = strpos($css, '@media')) !== FALSE) {
      $open = strpos($css, '{', $start);
      $this->assertIsInt($open);
      $depth = 0;
      $length = strlen($css);
      for ($i = $open; $i < $length; $i++) {
        $depth += match ($css[$i]) {
          '{' => 1,
          '}' => -1,
          default => 0,
        };
        if ($depth === 0) {
          break;
        }
      }
      $css = substr($css, 0, $start) . substr($css, $i + 1);
    }
    return $css;
  }

  /**
   * Removes CSS comments.
   *
   * @param string $css
   *   A stylesheet.
   *
   * @return string
   *   The stylesheet without comments.
   */
  private function stripComments(string $css): string {
    return (string) preg_replace('#/\*.*?\*/#s', '', $css);
  }

}
