<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Kernel;

use Drupal\apex\Service\Css\RegionVariableCssRendererInterface;
use Drupal\apex_schemes\Entity\ColorScheme;
use Drupal\apex_schemes\Entity\ColorSchemeRule;
use Drupal\apex_schemes\Service\SchemeEngine\SchemeColorGeneratorInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\apex_schemes\Kernel\Stub\VersionedRegionVariableCssRenderer;
use Drupal\Tests\apex_schemes\Kernel\Stub\VersionedSchemeColorGenerator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A stylesheet written by an older generator is never served again.
 *
 * QA, 2026-10-08: after RegionVariableCssRenderer began emitting
 * `color: var(--r-text)`, files written before it kept being served, because
 * an existing file is reused by name and the predefined name hashed only the
 * template and engine data, and a custom scheme's file was reused whenever it
 * existed. Here the renderer's version changes between two requests for the
 * same selection; the second must serve the new output, and the old file must
 * be left to the garbage collector.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
#[RunTestsInSeparateProcesses]
final class SchemeGeneratorFingerprintTest extends KernelTestBase {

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
   * The real renderer, kept across version swaps.
   *
   * @var \Drupal\apex\Service\Css\RegionVariableCssRendererInterface|null
   */
  private ?RegionVariableCssRendererInterface $realRenderer = NULL;

  /**
   * The real scheme engine, kept across version swaps.
   *
   * @var \Drupal\apex_schemes\Service\SchemeEngine\SchemeColorGeneratorInterface|null
   */
  private ?SchemeColorGeneratorInterface $realGenerator = NULL;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['apex']);
    $this->container->get('theme_installer')->install(['apex_ground_test_theme']);
    $this->config('system.theme')->set('default', 'apex_ground_test_theme')->save();
    $this->container = \Drupal::getContainer();
  }

  /**
   * A predefined selection is regenerated under a new name, the old one GC'd.
   */
  public function testAPredefinedFileFromAnOlderGeneratorIsNotServed(): void {
    $this->rule('dark_everywhere', $this->predefinedSchemeId(), 'dark', 'saturated');

    $old = $this->usedUriAt('v1');
    self::assertStringContainsString('generator v1', $this->read($old));

    $new = $this->usedUriAt('v2');
    $css = $this->read($new);
    self::assertStringContainsString('generator v2', $css, 'A file from the older generator was served.');
    self::assertStringNotContainsString('generator v1', $css);
    self::assertNotSame($old, $new, 'The name does not follow the generator.');

    // Control: the same version reuses the same name, so the rename above is
    // about the version, not a name that changes on every request.
    self::assertSame($new, $this->usedUriAt('v2'));

    // The old file is kept for cached pages, then collected like any unused
    // stylesheet.
    self::assertFileExists($old);
    $gc = $this->container->get('apex_schemes.file_garbage_collector');
    $now = 1_000_000_000;
    $gc->collect($now);
    $gc->collect($now + self::THRESHOLD + 1);
    self::assertFileDoesNotExist($old);
    self::assertFileExists($new);
  }

  /**
   * A change to engine code, not the renderer, also renames the file.
   *
   * The engine stub changes the output while the template, the data files
   * and the renderer stay the same, as an edit to SchemeColorGenerator
   * would.
   */
  public function testAPredefinedFileFromOlderEngineCodeIsNotServed(): void {
    $this->rule('dark_everywhere', $this->predefinedSchemeId(), 'dark', 'saturated');

    $old = $this->usedUriAtEngine('e1');
    self::assertStringContainsString('--engine-version: e1', $this->read($old));

    $new = $this->usedUriAtEngine('e2');
    $css = $this->read($new);
    self::assertStringContainsString('--engine-version: e2', $css, 'A file from older engine code was served.');
    self::assertNotSame($old, $new);

    // Control: the same engine reuses the same name.
    self::assertSame($new, $this->usedUriAtEngine('e2'));
  }

  /**
   * A custom scheme's file is rewritten when the generator's output changes.
   */
  public function testACustomFileFromAnOlderGeneratorIsNotServed(): void {
    ColorScheme::create([
      'id' => 'harbor',
      'label' => 'Harbor',
      'status' => TRUE,
      'scheme_mode' => 'light',
      'regions' => [
        'apex_page' => ['background' => '#ffffff', 'text' => '#111111'],
      ],
    ])->save();
    $this->container->get('apex_schemes.registry')->clearCache();
    $this->rule('harbor_everywhere', 'custom:harbor');

    $old = $this->usedUriAt('v1');
    self::assertStringContainsString('generator v1', $this->read($old));

    $new = $this->usedUriAt('v2');
    $css = $this->read($new);
    self::assertStringContainsString('generator v2', $css, 'A file from the older generator was served.');
    self::assertStringNotContainsString('generator v1', $css);
  }

  /**
   * The one stylesheet in use, with the renderer at a given version.
   *
   * Every service holding the renderer is rebuilt, as a deploy and cache
   * rebuild would, but the files on disk are kept.
   *
   * @param string $version
   *   The pretend generator version.
   *
   * @return string
   *   The stylesheet URI.
   */
  private function usedUriAt(string $version): string {
    $this->realRenderer ??= $this->container->get('apex.css.region_variable_renderer');

    $this->container->set(
      'apex.css.region_variable_renderer',
      new VersionedRegionVariableCssRenderer($this->realRenderer, $version),
    );
    foreach ([
      'apex_schemes.yaml_provider',
      'apex_schemes.custom_scheme_css_generator',
      'apex_schemes.stylesheets',
    ] as $id) {
      $this->container->set($id, NULL);
    }

    $used = $this->container->get('apex_schemes.stylesheets')->usedUris();
    self::assertCount(1, $used);

    return (string) reset($used);
  }

  /**
   * The one stylesheet in use, with the scheme engine at a given version.
   *
   * @param string $version
   *   The pretend engine version.
   *
   * @return string
   *   The stylesheet URI.
   */
  private function usedUriAtEngine(string $version): string {
    $this->realGenerator ??= $this->container->get('apex_schemes.scheme_generator');

    $this->container->set(
      'apex_schemes.scheme_generator',
      new VersionedSchemeColorGenerator($this->realGenerator, $version),
    );
    $this->container->set('apex_schemes.yaml_provider', NULL);
    $this->container->set('apex_schemes.stylesheets', NULL);

    $used = $this->container->get('apex_schemes.stylesheets')->usedUris();
    self::assertCount(1, $used);

    return (string) reset($used);
  }

  /**
   * Reads a generated stylesheet.
   *
   * @param string $uri
   *   Its stream URI.
   *
   * @return string
   *   Its contents.
   */
  private function read(string $uri): string {
    self::assertFileExists($uri);

    return (string) file_get_contents($uri);
  }

  /**
   * The first predefined scheme's id.
   *
   * @return string
   *   A predefined scheme id.
   */
  private function predefinedSchemeId(): string {
    foreach ($this->container->get('apex_schemes.registry')->getAllSchemesByCategory() as $schemes) {
      foreach ($schemes as $id => $row) {
        if (($row['type'] ?? NULL) === 'predefined') {
          return (string) $id;
        }
      }
    }
    self::fail('No predefined scheme.');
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

}
