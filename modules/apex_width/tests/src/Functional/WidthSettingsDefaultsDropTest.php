<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_width\Functional;

use Drupal\apex_width\ApexWidthDefaults;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex\Traits\UntouchedSaveTrait;
use Drupal\Tests\apex_width\Traits\ApexWidthFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The width settings keep their defaults out of apex_theme.settings.
 *
 * Core's theme settings form saves every rendered value, and each width field
 * renders `stored ?? ApexWidthDefaults::X`, so an untouched save stored every
 * default it rendered. ThemeSettingsSubscriber::dropDefaultsSubmit() now drops
 * them, and clears the 13 keys apex_theme's install config seeds; every reader
 * of those keys falls back to the same default, so the page does not change.
 *
 * Also pins the rule-27a reset behind the three spacing "Auto" toggles and the
 * spacing help text, which is derived from the constants.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_width')]
#[RunTestsInSeparateProcesses]
final class WidthSettingsDefaultsDropTest extends ApexThemeBrowserTestBase {

  use ApexWidthFixtureTrait;
  use UntouchedSaveTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'apex_width',
    'block',
    'node',
  ];

  /**
   * The keys apex_theme's install config seeds (apex_theme.settings.yml).
   *
   * @var list<string>
   */
  private const SEEDED_KEYS = [
    'width__container_gap_auto_on',
    'width__container_gap_unit',
    'width__container_gap_value',
    'width__global_unit',
    'width__global_value',
    'width__per_node_on',
    'width__per_type_on',
    'width__region_padding_block_auto_on',
    'width__region_padding_block_unit',
    'width__region_padding_block_value',
    'width__region_padding_inline_auto_on',
    'width__region_padding_inline_unit',
    'width__region_padding_inline_value',
  ];

  /**
   * An untouched save stores no width key, the 13 seeded ones included.
   */
  public function testAnUntouchedSaveStoresNoWidthKey(): void {
    // Control: the seeded keys are stored, so their absence below is the
    // save's doing.
    $this->assertSame(self::SEEDED_KEYS, $this->storedKeysWithPrefix('width__'));

    // A block in nav_primary renders its region checkboxes, including the one
    // whose default is TRUE.
    $this->drupalPlaceBlock('system_powered_by_block', [
      'region' => 'nav_primary',
      'theme' => 'apex_theme',
    ]);
    $this->loginAsWidthAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $this->assertUntouchedSaveStoresNothing('width__', [
      'width__global_value',
      'width__container_gap_auto_on',
      'width__per_type_on',
      'width__per_node_on',
      'width__nav_primary_padding_inline_off_on',
      'width__nav_primary_padding_block_off_on',
    ]);
  }

  /**
   * The front page renders identically after an untouched save.
   *
   * The seeded keys are cleared by the save, and the 1400px cap must survive
   * through the readers' fallbacks.
   */
  public function testTheFrontPageRendersIdenticallyAfterASave(): void {
    $this->loginAsWidthAdmin();
    $this->drupalGet('<front>');
    $before = $this->injectedWidthCss();
    $this->assertStringContainsString(
      '.apex-container__inner:not(.apex-full-width){--apex-site-width:1400px;',
      $before,
    );

    $this->drupalGet(self::SETTINGS_FORM);
    $this->submitForm([], 'Save configuration');
    $this->assertSession()
      ->pageTextContains('The configuration options have been saved.');

    $this->drupalGet('<front>');
    $this->assertSame($before, $this->injectedWidthCss());
  }

  /**
   * Checking a spacing Auto toggle resets the hidden value. Rule 27a.
   *
   * `#states` hides the value while Auto is on, but it still posts, so before
   * the reset an old custom value came back when Auto was unticked again.
   */
  public function testCheckingAutoResetsTheSpacingValueItHides(): void {
    $this->loginAsWidthAdmin();
    $this->drupalGet(self::SETTINGS_FORM);
    $this->submitForm([
      'width__container_gap_auto_on' => FALSE,
      'width__container_gap_value' => 2,
      'width__container_gap_unit' => 'rem',
    ], 'Save configuration');
    // Control: the custom value is stored while Auto is off.
    $this->assertSame(2.0, (float) $this->storedSetting('width__container_gap_value'));
    $this->assertSame('rem', $this->storedSetting('width__container_gap_unit'));

    // Auto back on; the hidden value still posts as 2rem.
    $this->drupalGet(self::SETTINGS_FORM);
    $this->assertSession()->fieldValueEquals('width__container_gap_value', '2');
    $this->submitForm(['width__container_gap_auto_on' => TRUE], 'Save configuration');

    $this->assertSame([], $this->storedKeysWithPrefix('width__container_gap_'));
    $this->drupalGet(self::SETTINGS_FORM);
    $this->assertSession()->fieldValueEquals(
      'width__container_gap_value',
      (string) ApexWidthDefaults::CONTAINER_GAP_VALUE,
    );
    $this->assertSession()->fieldValueEquals(
      'width__container_gap_unit',
      ApexWidthDefaults::SPACING_UNIT,
    );
  }

  /**
   * Unchecking a spacing Auto toggle stores FALSE, the non-default choice.
   */
  public function testUncheckingAutoStoresFalse(): void {
    $this->loginAsWidthAdmin();
    $this->drupalGet(self::SETTINGS_FORM);
    $this->submitForm(['width__region_padding_block_auto_on' => FALSE], 'Save configuration');

    $this->assertContains('width__region_padding_block_auto_on', $this->storedKeysWithPrefix('width__'));
    $this->assertFalse((bool) $this->storedSetting('width__region_padding_block_auto_on'));
  }

  /**
   * Unchecking the primary navigation's side padding-off stores FALSE alone.
   *
   * Both axes default to TRUE (ApexWidthDefaults::PADDING_OFF_BY_DEFAULT), so
   * FALSE is a real choice the drop must keep, and the untouched block axis
   * stays unstored: the two switches are independent.
   */
  public function testUncheckingNavPrimaryPaddingOffStoresFalse(): void {
    $this->drupalPlaceBlock('system_powered_by_block', [
      'region' => 'nav_primary',
      'theme' => 'apex_theme',
    ]);
    $this->loginAsWidthAdmin();
    $this->drupalGet(self::SETTINGS_FORM);
    $this->assertSession()->checkboxChecked('width__nav_primary_padding_inline_off_on');
    $this->assertSession()->checkboxChecked('width__nav_primary_padding_block_off_on');
    $this->submitForm(['width__nav_primary_padding_inline_off_on' => FALSE], 'Save configuration');

    $stored = $this->storedKeysWithPrefix('width__');
    $this->assertContains('width__nav_primary_padding_inline_off_on', $stored);
    $this->assertFalse((bool) $this->storedSetting('width__nav_primary_padding_inline_off_on'));
    $this->assertNotContains('width__nav_primary_padding_block_off_on', $stored);
  }

  /**
   * A per-type toggle switched on survives a save.
   */
  public function testThePerTypeToggleSurvivesASave(): void {
    $this->loginAsWidthAdmin();
    $this->drupalGet(self::SETTINGS_FORM);
    $this->submitForm(['width__per_type_on' => TRUE], 'Save configuration');

    $this->assertTrue((bool) $this->storedSetting('width__per_type_on'));
  }

  /**
   * The width and spacing help texts name the defaults the constants declare.
   *
   * A rendered check cannot see a hand-typed number that happens to equal the
   * constant; HelpTextDefaultsDriftTest reads the source for that half.
   */
  public function testTheHelpTextNamesTheConstantDefaults(): void {
    $this->loginAsWidthAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $unit = ApexWidthDefaults::SPACING_UNIT;
    $page = $this->assertSession();
    $page->pageTextContains(sprintf(
      'Default: %s%s. Use 0 to remove max-width (uncapped).',
      ApexWidthDefaults::GLOBAL_VALUE,
      ApexWidthDefaults::GLOBAL_UNIT,
    ));
    $page->pageTextContains(sprintf(
      'Vertical padding (top/bottom). Default: %s%s',
      ApexWidthDefaults::REGION_PADDING_BLOCK_VALUE,
      $unit,
    ));
    $page->pageTextContains(sprintf(
      'Horizontal padding (left/right). Default: %s%s',
      ApexWidthDefaults::REGION_PADDING_INLINE_VALUE,
      $unit,
    ));
    $page->pageTextContains(sprintf(
      'Gap between child regions. Default: %s%s',
      ApexWidthDefaults::CONTAINER_GAP_VALUE,
      $unit,
    ));
  }

}
