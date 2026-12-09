<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_patterns\FunctionalJavascript;

use Drupal\apex_patterns\Controller\PatternLibraryController;
use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The width bar: each button frames the preview at a real viewport width.
 *
 * Goes red when a width is hard-coded in the script instead of read from
 * PatternLibraryController::PREVIEW_WIDTHS, when the frame's viewport is not
 * the chosen width (scaling by width instead of by transform, a border or
 * padding eating into it), or when "Full page" does not bring the page back.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_patterns')]
#[RunTestsInSeparateProcesses]
final class PatternLibraryPreviewWidthTest extends ApexThemeWebDriverTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_patterns'];

  /**
   * The group page under test.
   */
  private const PATH = 'apex/patterns/library/actions';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->drupalLogin($this->drupalCreateUser(['view apex pattern library', 'view media']));
  }

  /**
   * One button per constant width, plus Full page, which starts pressed.
   */
  public function testButtonsComeFromTheConstant(): void {
    $this->drupalGet(self::PATH);
    $assert = $this->assertSession();
    $assert->waitForElement('css', '.apex-patterns-preview__button');
    $values = $this->getSession()->evaluateScript(
      "Array.from(document.querySelectorAll('.apex-patterns-preview__button')).map((b) => b.dataset.apexPatternsWidth)"
    );
    $expected = array_merge(['full'], array_map('strval', PatternLibraryController::PREVIEW_WIDTHS));
    $this->assertSame($expected, $values);
    $assert->elementAttributeContains('css', '[data-apex-patterns-width="full"]', 'aria-pressed', 'true');
    $assert->elementNotExists('css', '.apex-patterns-preview__frame');
  }

  /**
   * Each width frames the preview with exactly that inner width.
   */
  public function testEachWidthIsTheFramesViewport(): void {
    $this->drupalGet(self::PATH, ['query' => ['region' => 'content']]);
    $assert = $this->assertSession();
    $assert->waitForElement('css', '.apex-patterns-preview__button');
    foreach (PatternLibraryController::PREVIEW_WIDTHS as $width) {
      $button = $assert->elementExists('css', '[data-apex-patterns-width="' . $width . '"]');
      $button->click();
      $assert->elementAttributeContains('css', '[data-apex-patterns-width="' . $width . '"]', 'aria-pressed', 'true');
      $assert->elementAttributeContains('css', '[data-apex-patterns-width="full"]', 'aria-pressed', 'false');
      $script = "(() => { const f = document.querySelector('.apex-patterns-preview__frame');"
        . " try { return !!f && f.contentWindow.document.readyState === 'complete'"
        . " && f.contentWindow.innerWidth === " . $width . "; } catch (e) { return false; } })()";
      $this->assertTrue(
        $this->getSession()->wait(10000, $script),
        sprintf('The frame viewport is %d px wide.', $width),
      );
      $src = (string) $this->getSession()->evaluateScript("document.querySelector('.apex-patterns-preview__frame').getAttribute('src')");
      $this->assertStringContainsString('/apex/patterns/library/actions/preview', $src);
      $this->assertStringContainsString('region=content', $src);
      $this->assertTrue((bool) $this->getSession()->evaluateScript(
        "document.querySelector('.apex-patterns-library__stage').hidden"
      ), 'The full page items are hidden while a width is shown.');
      // Focus stays on the pressed button.
      $this->assertSame((string) $width, $this->getSession()->evaluateScript('document.activeElement.dataset.apexPatternsWidth'));
    }
  }

  /**
   * Full page removes the frame; the choice survives a reload.
   */
  public function testFullPageRestoresAndChoiceIsRemembered(): void {
    $width = PatternLibraryController::PREVIEW_WIDTHS[1];
    $this->drupalGet(self::PATH);
    $assert = $this->assertSession();
    $assert->waitForElement('css', '.apex-patterns-preview__button');
    $assert->elementExists('css', '[data-apex-patterns-width="' . $width . '"]')->click();
    $assert->waitForElement('css', '.apex-patterns-preview__frame');

    $this->drupalGet(self::PATH);
    $assert->waitForElement('css', '.apex-patterns-preview__frame');
    $assert->elementAttributeContains('css', '[data-apex-patterns-width="' . $width . '"]', 'aria-pressed', 'true');

    $assert->elementExists('css', '[data-apex-patterns-width="full"]')->click();
    $assert->elementNotExists('css', '.apex-patterns-preview__frame');
    $this->assertFalse((bool) $this->getSession()->evaluateScript(
      "document.querySelector('.apex-patterns-library__stage').hidden"
    ));
  }

}
