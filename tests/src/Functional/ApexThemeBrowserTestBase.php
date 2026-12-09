<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Functional;

use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\apex\Traits\ApexThemeInstallTrait;

/**
 * Base class for Functional tests that render an APEX page.
 *
 * The non-JS counterpart of ApexThemeWebDriverTestBase: same fixture, from the
 * same trait, under BrowserTestBase instead of WebDriverTestBase. The two
 * cannot share a base class — that is why the fixture is a trait.
 *
 * Prefer this over the WebDriver base for anything that does not need a real
 * browser. These tests need no chromedriver, so they run everywhere and are an
 * order of magnitude faster; reserve FunctionalJavascript for behavior that
 * only exists once JavaScript has run.
 *
 * Subclasses that need extra modules declare them in their own `$modules`; the
 * test base merges the property up the class hierarchy.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
abstract class ApexThemeBrowserTestBase extends BrowserTestBase {

  use ApexThemeInstallTrait;

  /**
   * {@inheritdoc}
   *
   * Install under a core theme; apex_theme is switched in by ::setUp() once
   * its module dependencies are present. BrowserTestBase installs the default
   * theme before the modules, so apex_theme can never be the default here.
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   *
   * Strict, as in core. The earlier FALSE blamed a harness artifact for
   * `block.settings.*` not resolving; the cause was apex_block's own schema
   * replacing that fallback, fixed in apex_block.schema.yml
   * (BlockSettingsSchemaNotReplacedTest pins it).
   */
  protected $strictConfigSchema = TRUE;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installApexTheme();
  }

}
