<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Functional;

use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\SchemeMode;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Only the stylesheets in use are generated, and a settings save keeps them.
 *
 * Scheme rules step (d). Before it, every registry build wrote all 50
 * predefined schemes in all three modes (150 files) at the site's ground
 * set, and every theme-settings save deleted all of them (the plan's P2)
 * while pages still linked them. Now a stylesheet is generated when a
 * selection in use asks for it, and nothing in use is deleted.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
#[RunTestsInSeparateProcesses]
final class SchemeOnDemandGenerationTest extends ApexThemeBrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_schemes', 'block'];

  /**
   * The name fragment of the site's stylesheet: `-<id>--<mode>--<ground>--`.
   */
  private string $siteFile;

  /**
   * {@inheritdoc}
   *
   * The site keeps the scheme apex_theme installs with, unchanged: switching
   * it here would leave the first scheme's file behind, correctly, until
   * garbage collection's grace period ends.
   */
  protected function setUp(): void {
    parent::setUp();

    $settings = $this->config('apex_theme.settings');
    $active = $settings->get('schemes__active');
    self::assertIsString($active);
    self::assertSame(
      'predefined',
      $this->container->get('apex_schemes.registry')->getScheme($active)['type'] ?? NULL,
      'apex_theme no longer installs with a predefined scheme; pick one here.',
    );
    $this->siteFile = '-' . $active
      . '--' . SchemeMode::coerce($settings->get('schemes__mode'), SchemeMode::Light)->value
      . '--' . GroundSet::coerce($settings->get('schemes__ground_set'))->value
      . '--';
  }

  /**
   * With no rules, exactly the site's one stylesheet exists, not 150.
   */
  public function testOnlyTheSitesStylesheetIsGenerated(): void {
    $this->drupalGet('user/login');

    $files = $this->generatedFiles();
    self::assertCount(1, $files, 'Generated: ' . implode(', ', $files));
    self::assertStringContainsString($this->siteFile, $files[0]);
  }

  /**
   * Saving theme settings does not empty the stylesheet directory.
   */
  public function testASettingsSaveKeepsTheStylesheetsInUse(): void {
    $this->drupalGet('user/login');
    $before = $this->generatedFiles();
    self::assertCount(1, $before);

    // Backdated, so a file deleted and written again by the settings page's
    // own render cannot pass for the one that was never deleted.
    $real = $this->container->get('file_system')->realpath('public://apex/schemes') . '/' . $before[0];
    $backdated = time() - 3600;
    self::assertTrue(touch($real, $backdated));

    $this->drupalLogin($this->drupalCreateUser(['administer themes']));
    $this->drupalGet('admin/appearance/settings/apex_theme');
    $this->submitForm([], 'Save configuration');
    $this->assertSession()->pageTextContains('The configuration options have been saved.');

    self::assertSame($before, $this->generatedFiles(), 'The settings save deleted stylesheets in use.');
    clearstatcache(TRUE, $real);
    self::assertSame(
      $backdated,
      filemtime($real),
      'The stylesheet in use was deleted by the save and written again.',
    );
  }

  /**
   * The generated predefined stylesheets on disk.
   *
   * @return list<string>
   *   File names, sorted.
   */
  private function generatedFiles(): array {
    $real = $this->container->get('file_system')->realpath('public://apex/schemes');
    if (!is_string($real) || !is_dir($real)) {
      return [];
    }
    $files = array_map('basename', glob($real . '/*.css') ?: []);
    sort($files);

    return $files;
  }

}
