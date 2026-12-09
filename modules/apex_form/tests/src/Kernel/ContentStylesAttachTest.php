<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Kernel;

use Drupal\apex_form\Editor\ApexContentStyles;
use Drupal\Core\Extension\Dependency;
use Drupal\filter\Entity\FilterFormat;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\apex\Traits\ApexThemeInstallTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Formatted text attaches the content styles only on APEX pages, when used.
 *
 * ApexFormContentHooks adds a #pre_render to `processed_text` after core's
 * ProcessedText::preRenderText(). It attaches apex_form/content-styles when
 * the filtered markup carries an `apex-form-` class AND the active theme is
 * APEX (rule 12b). A real `processed_text` element is rendered through the
 * real renderer under a real active theme: apex_theme, then Stark as the
 * negative control. Each method runs in its own process, so the theme
 * detection service's per-request memo never carries from one theme to the
 * other.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_form')]
#[RunTestsInSeparateProcesses]
final class ContentStylesAttachTest extends KernelTestBase {

  use ApexThemeInstallTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'filter',
    'apex',
    'apex_theme_settings',
    'apex_form',
  ];

  /**
   * Markup using one APEX content style.
   */
  private const STYLED = '<p class="apex-form-callout apex-form-callout--info">Note</p>';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->skipUnlessApexThemeAvailable();
    $this->installConfig(['system', 'filter']);
    // A format with no filters: the markup reaches the #pre_render as given.
    FilterFormat::create([
      'format' => 'apex_test',
      'name' => 'APEX test',
      'filters' => [],
    ])->save();
  }

  /**
   * Under apex_theme, styled markup gets the library; plain markup does not.
   */
  public function testAttachedUnderApexThemeOnlyWhenUsed(): void {
    $this->activateTheme('apex_theme');
    $this->assertTrue($this->container->get('apex.theme_detection')->isApexTheme(), 'Control: apex_theme is the active theme.');

    $styled = $this->renderText(self::STYLED);
    $this->assertContains(ApexContentStyles::LIBRARY, $styled['#attached']['library'] ?? []);
    $this->assertContains('theme', $styled['#cache']['contexts'] ?? []);

    $plain = $this->renderText('<p class="other">Note</p>');
    $this->assertNotContains(ApexContentStyles::LIBRARY, $plain['#attached']['library'] ?? []);
  }

  /**
   * Under a non-APEX theme, styled markup does not get the library.
   */
  public function testAbsentUnderNonApexTheme(): void {
    $this->activateTheme('stark');
    $this->assertFalse($this->container->get('apex.theme_detection')->isApexTheme(), 'Control: Stark is the active theme.');

    $styled = $this->renderText(self::STYLED);
    $this->assertNotContains(ApexContentStyles::LIBRARY, $styled['#attached']['library'] ?? []);
  }

  /**
   * Installs a theme, with apex_theme's module dependencies, as default.
   */
  private function activateTheme(string $theme): void {
    if ($theme === 'apex_theme') {
      $all = $this->container->get('extension.list.theme')->getAllAvailableInfo();
      $modules = [];
      foreach ($all['apex_theme']['dependencies'] ?? [] as $dependency) {
        $modules[] = Dependency::createFromString($dependency)->getName();
      }
      $this->container->get('module_installer')->install($modules);
    }
    $this->container->get('theme_installer')->install([$theme]);
    $this->config('system.theme')->set('default', $theme)->save();
    $this->container->get('theme.manager')->resetActiveTheme();
    $this->assertSame($theme, $this->container->get('theme.manager')->getActiveTheme()->getName());
  }

  /**
   * Renders text through the test format and returns the rendered element.
   *
   * @return array<string, mixed>
   *   The element after rendering, carrying its bubbled metadata.
   */
  private function renderText(string $text): array {
    $build = [
      '#type' => 'processed_text',
      '#text' => $text,
      '#format' => 'apex_test',
    ];
    $output = (string) $this->container->get('renderer')->renderInIsolation($build);
    $this->assertStringContainsString($text, $output, 'Control: the markup rendered unfiltered.');
    return $build;
  }

}
