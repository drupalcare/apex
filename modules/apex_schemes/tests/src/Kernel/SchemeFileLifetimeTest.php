<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Kernel;

use Drupal\apex_schemes\ColorSchemeInterface;
use Drupal\apex_schemes\Entity\ColorScheme;
use Drupal\apex_schemes\Entity\ColorSchemeRule;
use Drupal\apex_schemes\Service\ColorScheme\CustomSchemeCssGeneratorInterface;
use Drupal\apex_schemes\Service\ColorScheme\SchemeSelection;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Pins when a scheme stylesheet is written and when it may go.
 *
 * Owner rulings for step (d): a stylesheet is generated only for a selection
 * in use, and an unused one is deleted by cron only, after core's
 * `aggregate_gc_threshold` (Q1). So a custom scheme saved while nothing
 * uses it gets no file; one whose mode changes keeps its old file until the
 * garbage collector has waited out the threshold; a rule's file, through the
 * real services, is never even recorded as unused; and one custom scheme
 * that cannot be generated does not take the library build down with it.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
#[RunTestsInSeparateProcesses]
final class SchemeFileLifetimeTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'file',
    'user',
    'apex',
    'apex_color',
    'apex_schemes',
  ];

  /**
   * Core's default grace for aggregates.
   */
  private const THRESHOLD = 86400 * 45;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['apex']);
    // A default theme that can render scheme CSS, as
    // ExportedSchemeCssMatrixTest uses; the theme install rebuilds the
    // container.
    $this->container->get('theme_installer')->install(['apex_ground_test_theme']);
    $this->config('system.theme')->set('default', 'apex_ground_test_theme')->save();
    $this->container = \Drupal::getContainer();
  }

  /**
   * Saving a custom scheme nothing uses writes no stylesheet.
   */
  public function testAnUnusedCustomSchemeGetsNoFileOnSave(): void {
    $this->customScheme('harbor', 'light');

    self::assertSame([], $this->customFiles());

    // Control: the listing sees a file once the scheme is used, so the empty
    // answer above is about the save, not a listing that sees nothing.
    $this->rule('harbor_everywhere', 'custom:harbor');
    $this->container->get('apex_schemes.stylesheets')->usedUris();
    self::assertCount(1, $this->customFiles());
  }

  /**
   * A used custom scheme's old file outlives a mode change until GC is due.
   */
  public function testAModeChangeKeepsTheOldFileUntilTheThreshold(): void {
    $scheme = $this->customScheme('harbor', 'light');
    $this->rule('harbor_everywhere', 'custom:harbor');
    $this->container->get('apex_schemes.stylesheets')->usedUris();
    $light = $this->customFiles();
    self::assertCount(1, $light, 'The used scheme was not generated.');

    $scheme->setSchemeMode('dark')->save();
    $this->container->get('apex_schemes.stylesheets')->usedUris();
    $files = $this->customFiles();
    self::assertContains($light[0], $files, 'The old file was deleted at once.');
    self::assertCount(2, $files);

    $gc = $this->container->get('apex_schemes.file_garbage_collector');
    $now = 1_000_000_000;
    $gc->collect($now);
    $gc->collect($now + self::THRESHOLD);
    self::assertContains($light[0], $this->customFiles(), 'Deleted inside the grace period.');

    $gc->collect($now + self::THRESHOLD + 1);
    self::assertNotContains($light[0], $this->customFiles());
    self::assertCount(1, $this->customFiles(), 'The file in use went too.');
  }

  /**
   * A rule's stylesheet, through the real services, is never recorded unused.
   *
   * Proves the URI the stylesheet service reports and the key the directory
   * scan produces are the same string; otherwise every file in use would be
   * tombstoned and, 45 days later, deleted.
   */
  public function testARulesFileIsNeverRecordedUnused(): void {
    $predefined = NULL;
    foreach ($this->container->get('apex_schemes.registry')->getAllSchemesByCategory() as $schemes) {
      foreach ($schemes as $id => $row) {
        if ($predefined === NULL && ($row['type'] ?? NULL) === 'predefined') {
          $predefined = (string) $id;
        }
      }
    }
    self::assertIsString($predefined);
    $this->rule('dark_everywhere', $predefined, 'dark', 'saturated');

    $used = $this->container->get('apex_schemes.stylesheets')->usedUris();
    self::assertCount(1, $used);
    $uri = (string) reset($used);
    self::assertFileExists($uri);

    $result = $this->container->get('apex_schemes.file_garbage_collector')
      ->collect(1_000_000_000);
    self::assertNotContains($uri, $result['tombstoned']);
    self::assertNotContains($uri, $result['deleted']);
  }

  /**
   * A custom scheme that throws while generating yields no stylesheet.
   *
   * Library discovery asks for every used selection at once, so one failure
   * must not become every page's failure.
   */
  public function testAThrowingCustomSchemeYieldsNoStylesheet(): void {
    $this->customScheme('broken', 'light');
    $this->container->set(
      'apex_schemes.custom_scheme_css_generator',
      new class implements CustomSchemeCssGeneratorInterface {

        /**
         * {@inheritdoc}
         */
        public function generate(ColorSchemeInterface $scheme): bool {
          throw new \RuntimeException('disk full');
        }

        /**
         * {@inheritdoc}
         */
        public function generateCss(ColorSchemeInterface $scheme): string {
          return '';
        }

        /**
         * {@inheritdoc}
         */
        public function getCssAssetUri(ColorSchemeInterface $scheme): ?string {
          return NULL;
        }

        /**
         * {@inheritdoc}
         */
        public function cssFileExists(ColorSchemeInterface $scheme): bool {
          return FALSE;
        }

        /**
         * {@inheritdoc}
         */
        public function getActiveScheme(): ?ColorSchemeInterface {
          return NULL;
        }

      },
    );
    $this->container->set('apex_schemes.stylesheets', NULL);

    self::assertNull(
      $this->container->get('apex_schemes.stylesheets')
        ->uriFor(new SchemeSelection('custom:broken', NULL, NULL)),
    );
  }

  /**
   * Saves a custom scheme with colors.
   *
   * @param string $id
   *   The id.
   * @param string $mode
   *   The page mode.
   *
   * @return \Drupal\apex_schemes\ColorSchemeInterface
   *   The saved scheme.
   */
  private function customScheme(string $id, string $mode): ColorSchemeInterface {
    $scheme = ColorScheme::create([
      'id' => $id,
      'label' => ucfirst($id),
      'status' => TRUE,
      'scheme_mode' => $mode,
      'regions' => [
        'apex_page' => ['background' => '#ffffff', 'text' => '#111111'],
      ],
    ]);
    $scheme->save();
    $this->container->get('apex_schemes.registry')->clearCache();

    return $scheme;
  }

  /**
   * Saves an unconditional rule.
   *
   * @param string $id
   *   The rule id.
   * @param string $schemeId
   *   The scheme it applies.
   * @param string|null $mode
   *   Its page mode.
   * @param string|null $groundSet
   *   Its region backgrounds.
   */
  private function rule(string $id, string $schemeId, ?string $mode = NULL, ?string $groundSet = NULL): void {
    ColorSchemeRule::create([
      'id' => $id,
      'label' => $id,
      'status' => TRUE,
      'weight' => 0,
      'scheme_id' => $schemeId,
      'scheme_mode' => $mode,
      'ground_set' => $groundSet,
      'conjunction' => 'and',
      'conditions' => [],
    ])->save();
  }

  /**
   * The custom scheme stylesheets on disk.
   *
   * @return list<string>
   *   Stream URIs, sorted.
   */
  private function customFiles(): array {
    // Through the stream wrapper: Kernel tests keep public:// in a virtual
    // file system, where realpath() answers FALSE and a glob finds nothing.
    if (!is_dir('public://apex')) {
      return [];
    }
    $files = array_keys($this->container->get('file_system')->scanDirectory(
      'public://apex',
      '/^custom-.+\.css$/',
      ['recurse' => FALSE],
    ));
    sort($files);

    return $files;
  }

}
