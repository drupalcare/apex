<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_performance\Functional;

use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex\Traits\UntouchedSaveTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The performance settings keep their defaults out of apex_theme.settings.
 *
 * Core's theme settings form saves every rendered value, and each performance
 * field renders `stored ?? default`, so one untouched save used to copy all 15
 * schema defaults into config. ThemeSettingsSubscriber::dropDefaultsSubmit()
 * now drops them, after resetGatedSettingsSubmit() has written the defaults
 * behind any toggle that is off.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_performance')]
#[RunTestsInSeparateProcesses]
final class PerformanceSettingsDefaultsDropTest extends ApexThemeBrowserTestBase {

  use UntouchedSaveTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_performance'];

  /**
   * The theme settings form path for the installed APEX theme.
   */
  private const SETTINGS_PATH = 'admin/appearance/settings/apex_theme';

  /**
   * One field from each of the performance accordion's five tabs.
   *
   * @var list<string>
   */
  private const ONE_PER_TAB = [
    'performance__content_visibility_on',
    'performance__speculation_rules_on',
    'performance__resource_hints_on',
    'performance__font_metric_overrides_on',
    'performance__embed_facades_on',
  ];

  /**
   * An untouched save stores none of this module's settings.
   *
   * With the keys cleared first the check also pins form default == schema
   * default for every field on the form; the schema == constant half is
   * PerformanceDefaultsDriftTest.
   */
  public function testAnUntouchedSaveStoresNoneOfTheModulesKeys(): void {
    $this->clearKeysWithPrefix('performance__');
    $this->drupalLogin($this->drupalCreateUser(['administer themes']));
    $this->drupalGet(self::SETTINGS_PATH);

    $this->assertUntouchedSaveStoresNothing('performance__', self::ONE_PER_TAB);
  }

  /**
   * A stored real choice survives an untouched save.
   *
   * The control for the drop above: a value that differs from its default is
   * a choice and must stay stored.
   */
  public function testAStoredChoiceSurvivesAnUntouchedSave(): void {
    $this->config('apex_theme.settings')
      ->set('performance__content_visibility_on', TRUE)
      ->save();
    $this->drupalLogin($this->drupalCreateUser(['administer themes']));
    $this->drupalGet(self::SETTINGS_PATH);
    $this->submitForm([], 'Save configuration');
    $this->assertSession()
      ->pageTextContains('The configuration options have been saved.');

    $this->assertSame(
      ['performance__content_visibility_on'],
      $this->storedKeysWithPrefix('performance__'),
    );
  }

}
