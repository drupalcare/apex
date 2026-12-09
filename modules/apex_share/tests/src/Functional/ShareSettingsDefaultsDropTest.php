<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_share\Functional;

use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex\Traits\UntouchedSaveTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The share settings keep their defaults out of apex_theme.settings.
 *
 * Core's theme settings form saves every rendered value, and each share field
 * renders `stored ?? ApexShareDefaults::X`, so one untouched save used to copy
 * all 23 defaults into config. ThemeSettingsSubscriber::dropDefaultsSubmit()
 * now drops them; the two checkboxes lists are normalized to a sequence first
 * so `[]`, their schema default, can be recognized.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_share')]
#[RunTestsInSeparateProcesses]
final class ShareSettingsDefaultsDropTest extends ApexThemeBrowserTestBase {

  use UntouchedSaveTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_share'];

  /**
   * The theme settings form path for the installed APEX theme.
   */
  private const SETTINGS_PATH = 'admin/appearance/settings/apex_theme';

  /**
   * One field from each of the share accordion's five tabs.
   *
   * @var list<string>
   */
  private const ONE_PER_TAB = [
    'share__style',
    'share__new_window_on',
    'share__entrance',
    'share__float_breakpoint_value',
    'share__custom_color',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->drupalCreateContentType(['type' => 'article', 'name' => 'Article']);
  }

  /**
   * An untouched save stores none of this module's settings.
   *
   * With the keys cleared first the check also pins form default == schema
   * default for every field on the form; the schema == constant half is
   * ApexShareDefaultsDriftTest.
   */
  public function testAnUntouchedSaveStoresNoneOfTheModulesKeys(): void {
    $this->clearKeysWithPrefix('share__');
    $this->drupalLogin($this->drupalCreateUser(['administer themes']));
    $this->drupalGet(self::SETTINGS_PATH);

    $this->assertUntouchedSaveStoresNothing('share__', [
      ...self::ONE_PER_TAB,
      'share__platforms_list[facebook]',
      'share__content_types_list[article]',
    ]);
  }

  /**
   * The platforms list posted at its default, nothing ticked, is cleared.
   *
   * Core's checkboxes post `['facebook' => 0, ...]`, which used to be stored
   * as that map. Normalized, it is `[]`, the schema default.
   */
  public function testAPlatformsSubmissionAtTheDefaultClearsTheStoredList(): void {
    $this->assertListAtDefaultIsCleared(
      'share__platforms_list',
      'facebook',
    );
  }

  /**
   * The content types list posted at its default, nothing ticked, is cleared.
   */
  public function testAContentTypesSubmissionAtTheDefaultClearsTheStoredList(): void {
    $this->assertListAtDefaultIsCleared(
      'share__content_types_list',
      'article',
    );
  }

  /**
   * A ticked list item is a real choice, stored as a sequence.
   *
   * The control for the two drops above: normalizing must keep a choice, and
   * store it in the shape the schema declares.
   */
  public function testATickedListItemIsStoredAsASequence(): void {
    $this->drupalLogin($this->drupalCreateUser(['administer themes']));
    $this->drupalGet(self::SETTINGS_PATH);
    $this->submitForm([
      'share__platforms_list[facebook]' => TRUE,
      'share__content_types_list[article]' => TRUE,
    ], 'Save configuration');
    $this->assertSession()
      ->pageTextContains('The configuration options have been saved.');

    $settings = $this->config('apex_theme.settings');
    $this->assertSame(['facebook'], $settings->get('share__platforms_list'));
    $this->assertSame(['article'], $settings->get('share__content_types_list'));
  }

  /**
   * Stores a list, posts it with nothing ticked, and asserts it is cleared.
   *
   * @param string $key
   *   The checkboxes setting.
   * @param string $item
   *   An option the field renders.
   */
  private function assertListAtDefaultIsCleared(string $key, string $item): void {
    $config = $this->config('apex_theme.settings');
    $config->set($key, [$item])->save();
    // Control: the list is stored, so its absence below is the drop.
    $this->assertSame([$key], $this->storedKeysWithPrefix($key));

    $this->drupalLogin($this->drupalCreateUser(['administer themes']));
    $this->drupalGet(self::SETTINGS_PATH);
    $this->assertSession()->checkboxChecked("{$key}[{$item}]");
    $this->submitForm(["{$key}[{$item}]" => FALSE], 'Save configuration');
    $this->assertSession()
      ->pageTextContains('The configuration options have been saved.');

    $this->assertSame([], $this->storedKeysWithPrefix($key));
  }

}
