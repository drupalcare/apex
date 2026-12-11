<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_subtheme_helper\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\apex\Traits\ApexThemeInstallTrait;
use Drupal\apex_subtheme_helper\Hook\SubthemePreprocessHooks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The helper's page preprocess runs after every other preprocess function.
 *
 * Core registers a module's OOP preprocess as the string <module>_<hook> in
 * the module position, before the theme's own preprocess
 * (Registry::collectModulePreprocess()). SubthemePreprocessHooks'
 * theme_registry_alter moves that string to the end, which keeps the run
 * position the old procedural callables had: after apex_theme's preprocess.
 * Checked on the base entry `page` and on the `page__front` suggestion entry
 * that the test theme's page--front.html.twig adds.
 *
 * The test theme is a fixture under tests/themes: it extends apex_theme and
 * ships page--front.html.twig, so the check does not depend on any shipped
 * sub-theme carrying a front page template.
 *
 * The themes are registered through core.extension, not installed, so the
 * container is not rebuilt with apex_theme's module dependencies; the
 * registry alter needs none of them.
 */
#[CoversClass(SubthemePreprocessHooks::class)]
#[Group('apex_subtheme_helper')]
#[RunTestsInSeparateProcesses]
final class PreprocessOrderTest extends KernelTestBase {

  use ApexThemeInstallTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'apex',
    'apex_theme_settings',
    'apex_subtheme_helper',
  ];

  /**
   * The sub-theme whose registry is built.
   */
  private const THEME = 'apex_subtheme_helper_test_theme';

  /**
   * The string core registers for the helper's OOP preprocess_page.
   */
  private const HELPER_PREPROCESS = 'apex_subtheme_helper_preprocess_page';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->skipUnlessApexThemeAvailable();
    if (!$this->container->get('extension.list.theme')->exists(self::THEME)) {
      $this->markTestSkipped('The apex_subtheme_helper_test_theme fixture theme is not discovered in this installation.');
    }
    $this->installConfig(['system']);
    $this->config('core.extension')
      ->set('theme.apex_theme', 0)
      ->set('theme.' . self::THEME, 0)
      ->save();
    $this->container->get('theme_handler')->reset();
    $this->config('system.theme')->set('default', self::THEME)->save();
    $this->container->get('theme.manager')->setActiveTheme(
      $this->container->get('theme.initialization')->initTheme(self::THEME)
    );
    $this->container->get('theme.registry')->reset();
  }

  /**
   * The helper string is last in page and in page__front, and only once.
   */
  public function testHelperPreprocessIsLast(): void {
    $this->assertSame(self::THEME, $this->container->get('theme.manager')->getActiveTheme()->getName());
    $registry = $this->container->get('theme.registry')->get();

    // Control: the suggestion entry exists, so the check below can fail on it.
    $this->assertArrayHasKey('page__front', $registry, 'The test theme ships page--front.html.twig.');

    foreach (['page', 'page__front'] as $hook) {
      $functions = $registry[$hook]['preprocess functions'] ?? [];
      $this->assertNotEmpty($functions, $hook);
      $this->assertSame(self::HELPER_PREPROCESS, end($functions), sprintf('%s: the helper preprocess must run last.', $hook));
      $this->assertCount(1, array_keys($functions, self::HELPER_PREPROCESS, TRUE), sprintf('%s: listed once.', $hook));
    }
  }

  /**
   * Entries the helper has no preprocess for are left without it.
   */
  public function testOtherEntriesUntouched(): void {
    $registry = $this->container->get('theme.registry')->get();

    $this->assertArrayHasKey('html', $registry);
    $this->assertNotContains(self::HELPER_PREPROCESS, $registry['html']['preprocess functions'] ?? []);
  }

}
