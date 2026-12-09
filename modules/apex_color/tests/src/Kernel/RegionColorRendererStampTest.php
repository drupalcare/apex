<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_color\Kernel;

use Drupal\apex\Service\Css\RegionVariableCssRendererInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_color\Service\Color\ColorOptimizerInterface;
use Drupal\apex_color\Service\Color\RegionColorCssService;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Region-colors.css from an older renderer is rewritten, not served.
 *
 * QA, 2026-10-08: generated scheme files written before the region `color`
 * change kept being served. region-colors.css has a stable name and attach()
 * used to regenerate it only when missing, so it had the same defect
 * whenever the cache-rebuild regeneration did not run for the theme in use.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_color')]
#[RunTestsInSeparateProcesses]
final class RegionColorRendererStampTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'block',
    'apex',
    'apex_theme_settings',
    'apex_color',
  ];

  /**
   * The real renderer, kept across version swaps.
   */
  private ?RegionVariableCssRendererInterface $realRenderer = NULL;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['apex']);

    // apex_theme cannot be installed in a Kernel test (it requires most of
    // the suite), and only its settings carry the color schema. What is under
    // test is the stamp, so the theme and the stored colors are stood in for.
    $detection = $this->createMock(ThemeDetectionServiceInterface::class);
    $detection->method('isApexTheme')->willReturn(TRUE);
    $detection->method('isApexBasedTheme')->willReturn(TRUE);
    $detection->method('getActiveThemeName')->willReturn('apex_theme');
    $this->container->set('apex.theme_detection', $detection);

    $optimizer = $this->createMock(ColorOptimizerInterface::class);
    $optimizer->method('collectColors')->willReturn([
      'header' => ['text' => '#123456'],
    ]);
    $this->container->set('apex_color.optimizer', $optimizer);
  }

  /**
   * A renderer change rewrites the existing file on the next page.
   */
  public function testAFileFromAnOlderRendererIsRewrittenOnAttach(): void {
    $this->generatorAt('v1')->regenerate(TRUE, 'apex_theme');
    self::assertStringContainsString('renderer v1', $this->read());

    // Control: the same renderer leaves the file alone on attach.
    $attachments = [];
    $this->generatorAt('v1')->attach($attachments);
    self::assertStringContainsString('renderer v1', $this->read());
    self::assertContains('apex_color/region-colors', $attachments['#attached']['library'] ?? []);

    $attachments = [];
    $this->generatorAt('v2')->attach($attachments);
    $css = $this->read();
    self::assertStringContainsString('renderer v2', $css, 'A file from the older renderer was served.');
    self::assertStringNotContainsString('renderer v1', $css);
  }

  /**
   * The CSS service, with the renderer at a pretend version.
   *
   * @param string $version
   *   The pretend renderer version.
   *
   * @return \Drupal\apex_color\Service\Color\RegionColorCssService
   *   A fresh service.
   */
  private function generatorAt(string $version): RegionColorCssService {
    $this->realRenderer ??= $this->container->get('apex.css.region_variable_renderer');
    $inner = $this->realRenderer;

    $this->container->set(
      'apex.css.region_variable_renderer',
      new class($inner, $version) implements RegionVariableCssRendererInterface {

        public function __construct(
          private readonly RegionVariableCssRendererInterface $inner,
          private readonly string $version,
        ) {}

        /**
         * {@inheritdoc}
         */
        public function render(array $regionVars, ?string $layer = NULL): string {
          $css = $this->inner->render($regionVars, $layer);

          return $css === '' ? '' : $css . '/* renderer ' . $this->version . " */\n";
        }

        /**
         * {@inheritdoc}
         */
        public function outputFingerprint(): string {
          return hash('xxh64', $this->inner->outputFingerprint() . $this->version);
        }

      },
    );
    $this->container->set('apex_color.css_generator', NULL);

    $service = $this->container->get('apex_color.css_generator');
    self::assertInstanceOf(RegionColorCssService::class, $service);

    return $service;
  }

  /**
   * Reads region-colors.css.
   *
   * @return string
   *   Its contents.
   */
  private function read(): string {
    $uri = 'public://apex/region-colors.css';
    self::assertFileExists($uri);

    return (string) file_get_contents($uri);
  }

}
