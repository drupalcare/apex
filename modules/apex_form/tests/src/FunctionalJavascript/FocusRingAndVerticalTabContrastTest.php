<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use Drupal\Tests\apex_form\Traits\RegionContrastProbeTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Filled controls ring at 3:1 on their region; the selected tab reads.
 *
 * Bug 6d (drupal-qa, 2026-10-06, gallery-white dark): the Save and Preview
 * focus rings measured 1.17:1 and 1.39:1 against the region, and the
 * selected vertical-tab title was dark on dark.
 *
 * - The ring. `--apex-focus-ring-color` is `currentcolor` at its source
 *   (apex-variables.css), right for a link, whose text sits on the region.
 *   A filled control's text sits on its fill, but the ring is drawn outside
 *   it, on the region, so the filled controls set the token to the region
 *   text (apex-base.css's button set, apex-svg-toggle.css,
 *   apex-form-elements.css's file upload). Measured here: a 2px or wider
 *   ring at WCAG 1.4.11's 3:1 against what is painted under it.
 * - The selected tab. Core's un-layered `misc/vertical-tabs.css` painted the
 *   selected title `#000`, beating apex_form's layered rule; apex_theme now
 *   drops that file (libraries-override). Measured here: every tab title at
 *   4.5:1 on its own painted background, the selected tab told apart by
 *   a bar as well as weight (WCAG 1.4.1), and every tab link ringing for the
 *   keyboard at 3:1 (core shipped no ring, so the browser default showed).
 *
 * Contrast comes from the browser's resolved colors through the shared
 * probe (RegionContrastProbeTrait), as in CkeditorRegionContrastTest.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_form')]
#[RunTestsInSeparateProcesses]
final class FocusRingAndVerticalTabContrastTest extends ApexThemeWebDriverTestBase {

  use RegionContrastProbeTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['node', 'block'];

  /**
   * WCAG 2.x AA minimum for normal text.
   */
  private const AA_TEXT = 4.5;

  /**
   * WCAG 2.1 AA minimum for non-text contrast (1.4.11).
   */
  private const AA_NON_TEXT = 3.0;

  /**
   * The owner's signature scheme from the 2026-10-06 report.
   */
  private const SIGNATURE_SCHEME = 'dusk-shadow--light-dark';

  /**
   * The scheme the bug was found on.
   */
  private const BUG_SCHEME = 'gallery-white';

  /**
   * Browser-side probe: the focus ring a control draws, and what it is on.
   *
   * Defines `ring(focusSelector, ringSelector)`, built on self::PROBE_LIB.
   * It focuses one element and reads the outline of another (the same one,
   * except the file upload, whose hidden native input rings its visible
   * button). The ground is what is painted just outside the ring's middle,
   * found by hit-testing, so a ring on the region is measured on the region.
   * `visible` is the instrument's control: a ring that only shows for
   * :focus-visible is measured only when the focus is :focus-visible.
   */
  private const PROBE_RING = <<<'JS'
const ring = (focusSelector, ringSelector) => {
  const target = document.querySelector(focusSelector);
  const el = document.querySelector(ringSelector);
  el.scrollIntoView({ block: 'center', inline: 'center' });
  target.focus();
  const s = getComputedStyle(el);
  const width = s.outlineStyle === 'none' ? 0 : parseFloat(s.outlineWidth);
  const b = el.getBoundingClientRect();
  const d = (parseFloat(s.outlineOffset) || 0) + width / 2;
  const x = b.left - d >= 1 ? b.left - d : b.right + d;
  const under = document.elementsFromPoint(x, b.top + b.height / 2)
    .find((n) => n !== el && !el.contains(n)) || el.parentElement;
  const ground = background(under);
  return {
    visible: target.matches(':focus-visible'),
    shown: el.getClientRects().length > 0,
    width,
    color: s.outlineColor,
    ratio: width > 0 ? ratio(over(rgba(s.outlineColor), ground), ground) : 0,
    ground: ground.slice(0, 3).map(Math.round).join(','),
    under: under.tagName + '.' + String(under.className).replace(/\s+/g, '.'),
  };
};
JS;

  /**
   * Browser-side probe: the vertical tabs' titles and selected cue.
   *
   * Defines `tabs()`, built on self::PROBE_LIB. For the selected item and
   * the first unselected one: the title's contrast on its own painted
   * background, the link's font weight, and its inline-start border (the
   * selected bar, when the theme draws one) with that border's contrast
   * against the link's background and against the menu behind it.
   */
  private const PROBE_TABS = <<<'JS'
const tabs = () => {
  const read = (li) => {
    const a = li.querySelector('a');
    const title = li.querySelector('.vertical-tabs__menu-item-title');
    const ts = getComputedStyle(title);
    const as = getComputedStyle(a);
    const own = background(title);
    const menu = background(li.parentElement);
    const bar = as.borderInlineStartStyle === 'none' ? 0 : parseFloat(as.borderInlineStartWidth);
    const barColor = rgba(as.borderInlineStartColor);
    return {
      text: title.textContent.trim(),
      ratio: ratio(over(rgba(ts.color), own), own),
      color: ts.color,
      ground: own.slice(0, 3).map(Math.round).join(','),
      weight: as.fontWeight,
      bar,
      barOnLink: bar > 0 ? ratio(over(barColor, own), own) : 0,
      barOnMenu: bar > 0 ? ratio(over(barColor, menu), menu) : 0,
    };
  };
  const selected = document.querySelector('.vertical-tabs__menu-item.is-selected');
  const other = document.querySelector('.vertical-tabs__menu-item:not(.is-selected)');
  return {
    selected: selected ? read(selected) : null,
    other: other ? read(other) : null,
  };
};
JS;

  /**
   * Browser-side probe: a vertical tab link's focus ring.
   *
   * Defines `tabRing(selector)`, built on self::PROBE_LIB: focuses the link
   * and reads its outline against the link's own painted background and the
   * menu's, the two grounds a ring on or just inside the link can sit on.
   */
  private const PROBE_TAB_RING = <<<'JS'
const tabRing = (selector) => {
  const a = document.querySelector(selector);
  a.scrollIntoView({ block: 'center' });
  a.focus();
  const s = getComputedStyle(a);
  const color = rgba(s.outlineColor);
  const link = background(a);
  const menu = background(a.closest('.vertical-tabs__menu'));
  return {
    visible: a.matches(':focus-visible'),
    style: s.outlineStyle,
    width: parseFloat(s.outlineWidth),
    color: s.outlineColor,
    onLink: ratio(over(color, link), link),
    onMenu: ratio(over(color, menu), menu),
  };
};
JS;

  /**
   * Where a link and a file upload are planted: the node form.
   */
  private const FORM = 'form.node-form';

  /**
   * The filled controls, as [element focused, element ringed].
   *
   * Save and Preview are the node form's own. The `.form-actions` link and
   * the file upload are planted (self::plantControls()): the node form has
   * neither for this user. The upload copies the markup apex_theme's
   * input--file.html.twig renders. The menu toggle is the header's
   * off-canvas trigger, rendered because setUp() fills that region.
   *
   * @var array<string, array{0: string, 1: string}>
   */
  private const CONTROLS = [
    'Save button' => ['#edit-submit', '#edit-submit'],
    'Preview button' => ['#edit-preview', '#edit-preview'],
    'form-actions link' => ['.form-actions a.ring-probe-link', '.form-actions a.ring-probe-link'],
    'file upload' => ['#ring-probe-file', '.ring-probe-upload .apex-file-upload__button'],
    'menu toggle' => [
      '.apex-menu__off-canvas-trigger--open button',
      '.apex-menu__off-canvas-trigger--open button',
    ],
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->drupalCreateContentType(['type' => 'page', 'name' => 'Page']);
    $this->config('node.settings')->set('use_admin_theme', FALSE)->save();
    $this->container->get('router.builder')->rebuild();

    // Something in the off-canvas navigation, so the header renders its
    // menu toggle.
    $this->drupalPlaceBlock('system_powered_by_block', ['region' => 'nav_offcanvas', 'theme' => 'apex_theme']);

    // `administer nodes` gives the form's vertical tabs more than one item
    // (authoring information, promotion options), so a selected and an
    // unselected tab can be compared.
    $this->drupalLogin($this->drupalCreateUser([
      'create page content',
      'administer nodes',
    ]));
  }

  /**
   * Every filled control rings at 3:1 against the region, in every case.
   *
   * WCAG 2.4.7 and 1.4.11. Gallery White dark is the case the bug was found
   * on (Save 1.17:1, Preview 1.39:1); Dusk Shadow is the owner's signature
   * scheme, in mixed and dark; the first predefined scheme runs in all three
   * page modes (the registry's first is Gallery White today, so it is named
   * on its own as well, in case that order changes).
   */
  public function testFilledControlsRingAgainstTheRegion(): void {
    $predefined = $this->firstPredefinedScheme();
    $cases = [
      [$predefined, 'dark'],
      [$predefined, 'light'],
      [$predefined, 'mixed'],
      [self::SIGNATURE_SCHEME, 'mixed'],
      [self::SIGNATURE_SCHEME, 'dark'],
      [self::BUG_SCHEME, 'dark'],
    ];
    foreach ($cases as [$scheme, $mode]) {
      $case = $scheme . '/' . $mode;
      $this->openSchemeForm($scheme, $mode);
      $this->plantControls();
      foreach (self::CONTROLS as $what => [$focus, $ringed]) {
        $this->assertRing($case, $what, $focus, $ringed);
      }
    }
  }

  /**
   * Tab titles read at AA, selection is not color-only, links ring.
   *
   * WCAG 1.4.3 for the titles (selected and not, each on its own painted
   * background) and 1.4.1 for the selected state: the selected link must
   * differ from an unselected one by something other than color: a bar,
   * since a weight change can render as none without a medium face. The bar
   * is a state indicator and meets 1.4.11's 3:1 against the link and the
   * menu either side of it. Each tab link, selected and not, rings for the
   * keyboard at 3:1 on both grounds (core shipped no ring).
   */
  public function testTheSelectedTabReadsAndIsNotColorOnly(): void {
    $predefined = $this->firstPredefinedScheme();
    $cases = [
      [$predefined, 'light'],
      [$predefined, 'dark'],
      [self::SIGNATURE_SCHEME, 'mixed'],
      [self::SIGNATURE_SCHEME, 'dark'],
      [self::BUG_SCHEME, 'dark'],
    ];
    foreach ($cases as [$scheme, $mode]) {
      $case = $scheme . '/' . $mode;
      $this->openSchemeForm($scheme, $mode);
      $this->assertNotNull($this->assertSession()->waitForElementVisible('css', '.vertical-tabs__menu-item.is-selected'), $case . ': the node form shows no selected vertical tab.');

      /** @var array{selected: array<string, mixed>|null, other: array<string, mixed>|null} $tabs */
      $tabs = $this->getSession()->evaluateScript('(function () {' . self::PROBE_LIB . self::PROBE_TABS . 'return tabs();})()');
      $this->assertNotNull($tabs['selected'], $case . ': no selected tab to measure.');
      $this->assertNotNull($tabs['other'], $case . ': no unselected tab to compare with; the user sees one tab only.');

      foreach (['selected' => $tabs['selected'], 'unselected' => $tabs['other']] as $which => $tab) {
        $this->assertGreaterThanOrEqual(self::AA_TEXT, $tab['ratio'], sprintf(
          '%s: the %s tab title "%s" reads at %.2f:1 (%s on %s), below %.1f:1.',
          $case,
          $which,
          $tab['text'],
          $tab['ratio'],
          $tab['color'],
          $tab['ground'],
          self::AA_TEXT,
        ));
      }

      $selected = $tabs['selected'];
      $other = $tabs['other'];
      // A weight change alone can render as no change at all when the font
      // has no medium face, which leaves color as the only cue (WCAG 1.4.1),
      // so the selected tab carries a bar the unselected ones do not.
      $this->assertGreaterThan($other['bar'], $selected['bar'], sprintf('%s: the selected tab has no inline-start bar (selected %spx, unselected %spx); with weight alone the state can be color only.', $case, $selected['bar'], $other['bar']));
      foreach (['barOnLink' => 'its own background', 'barOnMenu' => 'the menu'] as $key => $against) {
        $this->assertGreaterThanOrEqual(self::AA_NON_TEXT, $selected[$key], sprintf(
          '%s: the selected bar is %.2f:1 against %s, below %.1f:1.',
          $case,
          $selected[$key],
          $against,
          self::AA_NON_TEXT,
        ));
      }

      // Each tab link rings for the keyboard at 3:1 against the link's own
      // background and the menu behind it.
      $links = [
        'selected' => '.vertical-tabs__menu-item.is-selected a',
        'unselected' => '.vertical-tabs__menu-item:not(.is-selected) a',
      ];
      foreach ($links as $which => $link) {
        $this->pressTab();
        /** @var array{visible: bool, style: string, width: float|int, color: string, onLink: float|int, onMenu: float|int} $r */
        $r = $this->getSession()->evaluateScript('(function () {' . self::PROBE_LIB . self::PROBE_TAB_RING
          . 'return tabRing(' . json_encode($link) . ');})()');
        $this->assertTrue($r['visible'], sprintf('%s: focusing the %s tab link did not match :focus-visible.', $case, $which));
        $this->assertSame('solid', $r['style'], sprintf('%s: the %s tab link draws the browser default ring (%s), not the theme ring.', $case, $which, $r['style']));
        $this->assertGreaterThanOrEqual(2, $r['width'], sprintf('%s: the %s tab link ring is under 2px.', $case, $which));
        foreach (['onLink' => 'its own background', 'onMenu' => 'the menu'] as $key => $against) {
          $this->assertGreaterThanOrEqual(self::AA_NON_TEXT, $r[$key], sprintf(
            '%s: the %s tab link ring (%s) is %.2f:1 against %s, below %.1f:1.',
            $case,
            $which,
            $r['color'],
            $r[$key],
            $against,
            self::AA_NON_TEXT,
          ));
        }
      }
    }
  }

  /**
   * Asserts one control's focus ring is visible and at 3:1 on its ground.
   *
   * @param string $case
   *   The case, for the message.
   * @param string $what
   *   The control, for the message.
   * @param string $focus
   *   The element to focus.
   * @param string $ringed
   *   The element that draws the ring.
   */
  private function assertRing(string $case, string $what, string $focus, string $ringed): void {
    $this->assertSession()->elementExists('css', '.apex-page ' . $ringed);
    // Keyboard modality first, so the scripted focus is :focus-visible.
    $this->pressTab();
    /** @var array{visible: bool, shown: bool, width: float|int, color: string, ratio: float|int, ground: string, under: string} $r */
    $r = $this->getSession()->evaluateScript('(function () {' . self::PROBE_LIB . self::PROBE_RING
      . 'return ring(' . json_encode($focus) . ', ' . json_encode($ringed) . ');})()');
    $this->assertTrue($r['shown'], sprintf('%s: the %s is not rendered, so its ring measures nothing.', $case, $what));
    $this->assertTrue($r['visible'], sprintf('%s: focusing the %s did not match :focus-visible; the probe measured a mouse-style focus.', $case, $what));
    $this->assertGreaterThanOrEqual(2, $r['width'], sprintf('%s: the focused %s draws no ring of 2px or more.', $case, $what));
    $this->assertGreaterThanOrEqual(self::AA_NON_TEXT, $r['ratio'], sprintf(
      '%s: the %s focus ring (%s) is %.2f:1 against %s under it (%s), below %.1f:1.',
      $case,
      $what,
      $r['color'],
      $r['ratio'],
      $r['under'],
      $r['ground'],
      self::AA_NON_TEXT,
    ));
  }

  /**
   * Sends one real Tab key press, which makes the page's modality keyboard.
   */
  private function pressTab(): void {
    foreach (['rawKeyDown', 'keyUp'] as $type) {
      $this->devTools('Input.dispatchKeyEvent', [
        'type' => $type,
        'key' => 'Tab',
        'code' => 'Tab',
        'windowsVirtualKeyCode' => 9,
      ]);
    }
  }

  /**
   * Sets the scheme and mode and opens the node form in apex_theme.
   *
   * @param string $scheme
   *   A scheme id.
   * @param string $mode
   *   A page mode.
   */
  private function openSchemeForm(string $scheme, string $mode): void {
    $this->config('apex_theme.settings')
      ->set('schemes__active', $scheme)
      ->set('schemes__mode', $mode)
      ->save();
    $this->drupalGet('node/add/page');
    $this->assertSession()->elementExists('css', '.apex-page ' . self::FORM);
    $this->assertSession()->elementAttributeContains('css', 'html', 'data-apex-scheme-mode', $mode);
  }

  /**
   * Plants a `.form-actions` link and a file upload into the node form.
   */
  private function plantControls(): void {
    $this->getSession()->executeScript('document.querySelector(' . json_encode(self::FORM . ' .form-actions') . ').insertAdjacentHTML("beforeend", '
      . json_encode('<a href="#" class="ring-probe-link">Cancel</a>') . ');'
      . 'document.querySelector(' . json_encode(self::FORM) . ').insertAdjacentHTML("afterbegin", '
      . json_encode('<div class="apex-file-upload ring-probe-upload"><input type="file" id="ring-probe-file" class="apex-file-upload__native">'
      . '<label for="ring-probe-file" class="apex-file-upload__label"><span class="button apex-button apex-file-upload__button">Choose File</span>'
      . '<span class="apex-file-upload__filename">No file chosen</span></label></div>')
      . ');');
  }

}
