<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_font\FunctionalJavascript;

use Drupal\apex_font\EventSubscriber\ThemeSettingsSubscriber;
use Drupal\apex_font\Service\Font\FontAttacherInterface;
use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Each "Preload this font" box shows only while its "Load locally" box is on.
 *
 * Owner: "the new preloader must only show when the user check load * font
 * locally ... if the user did not check this, they should not see it". The
 * seven boxes use #states (ThemeSettingsSubscriber::preloadToggle()); this
 * checks the browser really hides and shows them, both ways, for every slot,
 * so a box that is simply always visible or always hidden fails.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_font')]
#[RunTestsInSeparateProcesses]
final class FontPreloadToggleVisibilityTest extends ApexThemeWebDriverTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_font'];

  /**
   * Every preload box follows its local box, for all seven font slots.
   */
  public function testPreloadBoxFollowsLocalBox(): void {
    $this->drupalLogin($this->drupalCreateUser(['administer themes']));
    $this->drupalGet('admin/appearance/settings/apex_theme');

    foreach (ThemeSettingsSubscriber::LOCAL_TOGGLE_GATES as $select => [$off, $local]) {
      $preload = FontAttacherInterface::PRELOAD_TOGGLES[$local];

      // Default: local box off, so the preload box is hidden and unticked.
      $this->assertShown($preload, FALSE);
      $this->assertFalse($this->isChecked($preload), "$preload is ticked by default.");

      // Choose a font, then tick "Load locally": the preload box appears.
      $this->chooseFirstFont($select, $off);
      $this->setChecked($local, TRUE);
      $this->assertShown($preload, TRUE);

      // Untick "Load locally" again: the preload box hides.
      $this->setChecked($local, FALSE);
      $this->assertShown($preload, FALSE);
    }
  }

  /**
   * With a global font for headings, the boxes and the preview follow it.
   */
  public function testHeadingFromGlobalFont(): void {
    $this->drupalLogin($this->drupalCreateUser(['administer themes']));
    $this->drupalGet('admin/appearance/settings/apex_theme');
    $local = 'font__heading_local_on';
    $preload = FontAttacherInterface::PRELOAD_TOGGLES[$local];

    // The heading select stays off: only the global one is used.
    $this->setChecked(ThemeSettingsSubscriber::HEADING_USE_GLOBAL, TRUE);
    $this->chooseFirstFont(ThemeSettingsSubscriber::HEADING_GLOBAL_FONT, '');
    $this->assertShown($local, TRUE);
    $this->assertShown($preload, FALSE);
    $this->setChecked($local, TRUE);
    $this->assertShown($preload, TRUE);
    self::assertNotSame('', $this->headingPreview());

    // Back to the heading select, which has no font: nothing to show.
    $this->setChecked(ThemeSettingsSubscriber::HEADING_USE_GLOBAL, FALSE);
    $this->assertShown($preload, FALSE);
    self::assertSame('', $this->headingPreview());
  }

  /**
   * Reads the font card under the heading selects.
   */
  private function headingPreview(): string {
    $text = $this->getSession()->evaluateScript("document.querySelector('[data-apex-font-info=\"heading\"]').textContent.trim()");
    self::assertIsString($text);
    return $text;
  }

  /**
   * Picks the first option of a font select that is not its off value.
   *
   * @param string $name
   *   The select's name.
   * @param string $off
   *   The select's off value.
   */
  private function chooseFirstFont(string $name, string $off): void {
    $value = $this->getSession()->evaluateScript(sprintf(
      "(() => { const s = document.querySelector('select[name=\"%s\"]'); if (!s) { return null; } const o = Array.from(s.options).find((o) => o.value !== %s); if (!o) { return null; } s.value = o.value; s.dispatchEvent(new Event('change', {bubbles: true})); return o.value; })()",
      $name,
      json_encode($off),
    ));
    self::assertIsString($value, "$name has no font to choose.");
  }

  /**
   * Ticks or unticks a checkbox the way a click does.
   *
   * @param string $name
   *   The checkbox name.
   * @param bool $checked
   *   The wanted state.
   */
  private function setChecked(string $name, bool $checked): void {
    $found = $this->getSession()->evaluateScript(sprintf(
      "(() => { const c = document.querySelector('input[type=\"checkbox\"][name=\"%s\"]'); if (!c) { return false; } if (c.checked !== %s) { c.click(); } return true; })()",
      $name,
      $checked ? 'true' : 'false',
    ));
    self::assertTrue($found, "$name is not on the page.");
  }

  /**
   * Whether a checkbox is ticked.
   *
   * @param string $name
   *   The checkbox name.
   *
   * @return bool
   *   TRUE when ticked.
   */
  private function isChecked(string $name): bool {
    return (bool) $this->getSession()->evaluateScript(sprintf(
      "document.querySelector('input[type=\"checkbox\"][name=\"%s\"]').checked",
      $name,
    ));
  }

  /**
   * Asserts whether #states shows a checkbox's form item.
   *
   * Read from the form item's own display, since the settings rail and the
   * vertical tabs hide whole panes that #states does not control.
   *
   * @param string $name
   *   The checkbox name.
   * @param bool $shown
   *   Whether its form item must be shown.
   */
  private function assertShown(string $name, bool $shown): void {
    $display = $this->getSession()->evaluateScript(sprintf(
      "(() => { const c = document.querySelector('input[type=\"checkbox\"][name=\"%s\"]'); if (!c) { return null; } return getComputedStyle(c.closest('.js-form-item')).display; })()",
      $name,
    ));
    self::assertIsString($display, "$name is not on the page.");
    self::assertSame($shown, $display !== 'none', $name . ($shown ? ' is hidden.' : ' is shown.'));
  }

}
