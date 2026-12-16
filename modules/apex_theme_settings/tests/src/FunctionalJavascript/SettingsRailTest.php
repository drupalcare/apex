<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_theme_settings\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Switching sections keeps unsaved edits, and a save returns to the section.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_theme_settings')]
#[RunTestsInSeparateProcesses]
final class SettingsRailTest extends ApexThemeWebDriverTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_theme_settings', 'block', 'file'];

  /**
   * One visit: edit, switch, check the edit, save, check the section.
   */
  public function testSwitchKeepsEditsAndSaveReturns(): void {
    $this->container->get('theme_installer')->install(['claro']);
    $this->config('system.theme')->set('admin', 'claro')->save();
    $this->drupalLogin($this->drupalCreateUser(['administer themes']));
    $this->drupalGet('admin/appearance/settings/apex_theme', ['query' => ['section' => 'logo']]);
    $page = $this->getSession()->getPage();
    $assert = $this->assertSession();

    $assert->waitForElement('css', '.apex-nav__search:not([disabled])');
    // A value only this page holds: a reload would lose it.
    $this->getSession()->executeScript('window.apexSamePage = true;');
    $page->uncheckField('default_logo');
    $page->find('css', 'a.apex-nav__link[data-apex-target="favicon"]')->click();

    $assert->elementExists('css', '[data-apex-section="favicon"][data-apex-current]');
    $assert->elementsCount('css', '[data-apex-current]', 1);
    $this->assertTrue($this->getSession()->evaluateScript('window.apexSamePage === true'));
    $assert->checkboxNotChecked('default_logo');
    $this->assertStringContainsString('section=favicon', $this->getSession()->getCurrentUrl());

    $this->submitForm([], 'Save configuration');
    $assert->pageTextContains('The configuration options have been saved.');
    $assert->elementExists('css', '[data-apex-section="favicon"][data-apex-current]');
    $this->assertFalse($this->config('apex_theme.settings')->get('logo.use_default'));
  }

}
