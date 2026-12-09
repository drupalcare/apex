<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Inside a paragraphs_bundles paragraph, APEX buttons and textareas keep their look.
 *
 * The CSS of paragraphs_bundles and of core is un-layered, so it beats every
 * `@layer apex.*` rule. apex_form hands `color` and `background-color` (on
 * `.button`) and `min-height` (on a resizable textarea) back to the theme with
 * `revert-layer`. A link button and a webform-style submit inside a PB
 * wrapper must compute the theme's `--r-button-background`, on hover the
 * theme's `--r-button-background-hover`, and the textarea the theme's 8rem
 * floor. An editor's ID-scoped color on one button still wins.
 *
 * Negative control (rule 12b): under stark neither stylesheet loads and core's
 * `min-height: 2em` stands.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_form')]
#[RunTestsInSeparateProcesses]
final class PbLayerRevertTest extends ApexThemeWebDriverTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_form_pb_test'];

  /**
   * Browser-side reader of the properties compared.
   */
  private const READ = <<<'JS'
const root = document.querySelector('.paragraphs-bundles');
const probe = document.createElement('div');
probe.style.backgroundColor = 'var(--r-button-background)';
root.appendChild(probe);
const expected = getComputedStyle(probe).backgroundColor;
probe.remove();
const bg = (selector) => getComputedStyle(document.querySelector(selector)).backgroundColor;
const area = document.querySelector('#probe-area');
return {
  expected: expected,
  link: bg('#probe-link-button'),
  submit: bg('#probe-submit'),
  minHeight: getComputedStyle(area).minHeight,
  height: area.getBoundingClientRect().height,
};
JS;

  /**
   * The theme's colors and textarea floor reach the PB-wrapped elements.
   */
  public function testPbWrappedElementsKeepTheThemeLook(): void {
    $this->drupalGet('apex-form-pb-test');
    $this->assertSession()->elementExists('css', '.apex-page .paragraphs-bundles');
    $this->assertSession()->elementExists('css', 'link[href*="paragraphs-bundles-base.css"]');
    $values = $this->getSession()->evaluateScript('(function () {' . self::READ . '})()');

    // Controls: the token resolves to a real color, so equality is not two
    // transparents agreeing.
    $this->assertNotSame('rgba(0, 0, 0, 0)', $values['expected'], 'The --r-button-background probe resolved to transparent.');
    $this->assertSame($values['expected'], $values['link'], 'The link button inside PB does not compute --r-button-background.');
    $this->assertSame($values['expected'], $values['submit'], 'The submit inside PB does not compute --r-button-background.');
    // 8rem at the default 16px root.
    $this->assertSame('128px', $values['minHeight'], 'The textarea inside PB lost the theme\'s 8rem floor to core\'s 2em.');
    $this->assertGreaterThanOrEqual(128, $values['height']);
    $this->assertSession()->elementExists('css', 'link[href*="apex-form-pb-button-revert.css"]');
    $this->assertSession()->elementExists('css', 'link[href*="apex-form-resize-revert.css"]');
  }

  /**
   * On hover the button takes the theme's hover background, not PB's.
   */
  public function testHoverTakesTheThemeValue(): void {
    $this->drupalGet('apex-form-pb-test');
    $resolve = <<<'JS'
const probe = document.createElement('div');
probe.style.backgroundColor = 'var(--r-button-background-hover)';
document.querySelector('.paragraphs-bundles').appendChild(probe);
const hover = getComputedStyle(probe).backgroundColor;
probe.remove();
return hover;
JS;
    $expected = $this->getSession()->evaluateScript('(function () {' . $resolve . '})()');
    $rest = $this->getSession()->evaluateScript("getComputedStyle(document.querySelector('#probe-link-button')).backgroundColor");
    // Controls: the hover token is a real color and differs from the rest
    // state, so the assertion below cannot pass by two values agreeing.
    $this->assertNotSame('rgba(0, 0, 0, 0)', $expected);
    $this->assertNotSame($rest, $expected, 'Control: hover and rest backgrounds are the same, so hover proves nothing.');

    $this->getSession()->getDriver()->mouseOver('//a[@id="probe-link-button"]');
    // Transitions are frozen in a hidden tab; finish them before measuring.
    $this->getSession()->evaluateScript('document.getAnimations().forEach((a) => a.finish())');
    $hovered = $this->getSession()->evaluateScript("getComputedStyle(document.querySelector('#probe-link-button')).backgroundColor");
    $this->assertSame($expected, $hovered, 'The hovered link button inside PB does not take --r-button-background-hover.');
  }

  /**
   * An ID-scoped color chosen by an editor still beats the revert.
   */
  public function testIdScopedEditorColourStillWins(): void {
    $this->drupalGet('apex-form-pb-test');
    $color = $this->getSession()->evaluateScript("getComputedStyle(document.querySelector('#probe-id-button')).color");
    $this->assertSame('rgb(12, 34, 56)', $color, 'The revert beat an ID-scoped editor color.');
  }

  /**
   * Under a non-APEX theme neither stylesheet loads.
   */
  public function testNothingLoadsUnderAnotherTheme(): void {
    $this->config('system.theme')->set('default', 'stark')->save();
    $this->rebuildAll();
    $this->drupalGet('apex-form-pb-test');
    $this->assertSession()->elementExists('css', '.paragraphs-bundles');
    $this->assertSession()->elementNotExists('css', 'link[href*="apex-form-pb-button-revert.css"]');
    $this->assertSession()->elementNotExists('css', 'link[href*="apex-form-resize-revert.css"]');
    $minHeight = $this->getSession()->evaluateScript("getComputedStyle(document.querySelector('#probe-area')).minHeight");
    $this->assertNotSame('128px', $minHeight, 'The APEX textarea floor reached a non-APEX theme.');
  }

}
