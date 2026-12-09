<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\FunctionalJavascript;

use Drupal\FunctionalJavascriptTests\WebDriverTestBase;
use Drupal\Tests\apex\Traits\ApexThemeInstallTrait;

/**
 * Base class for FunctionalJavascript tests that render an APEX page.
 *
 * Provides the one fixture every such test needs — apex_theme installed with
 * its module dependencies and set as the default front-end theme — so no test
 * hand-copies it. The fixture itself lives in ApexThemeInstallTrait, which
 * Functional (non-JS) tests share.
 *
 * Subclasses that need extra modules declare them in their own `$modules`; the
 * test base merges the property up the class hierarchy.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
abstract class ApexThemeWebDriverTestBase extends WebDriverTestBase {

  use ApexThemeInstallTrait;

  /**
   * {@inheritdoc}
   *
   * Install under a core theme; apex_theme is switched in by ::setUp() once
   * its module dependencies are present. BrowserTestBase installs the default
   * theme before the modules, so apex_theme can never be the default here.
   */
  protected $defaultTheme = 'stark';

  // phpcs:disable DrupalPractice.Objects.StrictSchemaDisabled
  /**
   * {@inheritdoc}
   *
   * Still FALSE only because this base has not been run strict: the cause the
   * old comment gave (a harness artifact) was wrong, it was apex_block's schema
   * replacing core's `block.settings.*` fallback, fixed in
   * apex_block.schema.yml. Flip to TRUE once one FunctionalJavascript test has
   * passed strict (not run in A1b: headless Chrome cannot start in the agent
   * sandbox, "cannot create temp dir").
   */
  protected $strictConfigSchema = FALSE;
  // phpcs:enable DrupalPractice.Objects.StrictSchemaDisabled

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installApexTheme();
  }

}
