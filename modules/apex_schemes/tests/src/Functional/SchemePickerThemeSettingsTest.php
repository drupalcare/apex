<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Functional;

use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The scheme picker on theme settings: what it offers and what it saves.
 *
 * Two pins:
 * - Theme settings keeps the "Clear Scheme selection" choice, which the rule
 *   form turns off with `#allow_clear` (ColorSchemeRuleFormTest).
 * - Saving stores the chosen scheme and nothing else from the picker. Its
 *   inner component is a form element to Form API (ElementInfoManager.php:122
 *   gives it '#input'), and theme settings stores every submitted value, so
 *   without '#input' => FALSE a `picker: null` key was written into
 *   apex_theme.settings on every save.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
#[RunTestsInSeparateProcesses]
final class SchemePickerThemeSettingsTest extends ApexThemeBrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_schemes', 'block'];

  /**
   * The theme settings page.
   */
  private const SETTINGS = 'admin/appearance/settings/apex_theme';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->drupalLogin($this->drupalCreateUser(['administer themes']));
  }

  /**
   * Theme settings still offers a way back to "no scheme".
   */
  public function testThemeSettingsOffersTheClearChoice(): void {
    $this->drupalGet(self::SETTINGS);
    $this->assertSession()->pageTextContains('Clear Scheme selection');
    $this->assertSession()->elementExists(
      'xpath',
      '//input[@type="radio"][@name="schemes__active"][@value=""]',
    );
  }

  /**
   * Saving stores the chosen scheme and no stray picker value.
   */
  public function testSavingStoresTheSchemeAndNoPickerKey(): void {
    $schemeId = NULL;
    foreach ($this->container->get('apex_schemes.registry')->getAllSchemesByCategory() as $schemes) {
      foreach ($schemes as $id => $scheme) {
        if ($schemeId === NULL && ($scheme['type'] ?? NULL) === 'predefined') {
          $schemeId = (string) $id;
        }
      }
    }
    self::assertIsString($schemeId);

    $this->drupalGet(self::SETTINGS);
    $this->submitForm(['schemes__active' => $schemeId], 'Save configuration');
    $this->assertSession()->pageTextContains('The configuration options have been saved.');

    // Read from storage: no cached copy can answer for the save.
    $raw = $this->container->get('config.storage')->read('apex_theme.settings');
    self::assertIsArray($raw);
    self::assertSame($schemeId, $raw['schemes__active'] ?? NULL);
    self::assertArrayNotHasKey('picker', $raw);
  }

}
