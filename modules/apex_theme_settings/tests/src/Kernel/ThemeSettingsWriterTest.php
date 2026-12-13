<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_theme_settings\Kernel;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex_theme_settings\Service\Config\ThemeSettingsWriterInterface;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The settings writer writes what it should and refuses what it should not.
 *
 * WHAT THIS SUITE IS ACTUALLY GUARDING
 * ------------------------------------
 * A writer that accepted anything would be worse than no writer at all: keys
 * no module owns become orphans that `SettingsOwnershipValidator` later
 * deletes, and values of the wrong type produce config a site cannot export.
 * Both failure modes are silent on the day they happen, so each is asserted
 * here by reading the stored config back rather than by trusting the return.
 *
 * Every assertion uses a real key from a real module's schema. Fixtures with
 * invented keys would prove the writer accepts fixtures.
 *
 * @group apex_theme_settings
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[RunTestsInSeparateProcesses]
#[Group('apex_theme_settings')]
final class ThemeSettingsWriterTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * `apex_preloader` is here to supply real settings with real schema: a
   * boolean, a string with a Choice constraint, and an integer.
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'apex',
    'apex_theme_settings',
    'apex_preloader',
  ];

  /**
   * The theme whose settings are written.
   */
  private const THEME = 'apex_theme';

  /**
   * The service under test.
   */
  private ThemeSettingsWriterInterface $writer;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->writer = $this->container->get(ThemeSettingsWriterInterface::class);
  }

  /**
   * Control: the module's keys are visible to the registry at all.
   *
   * Without this, every "rejected because unowned" assertion below would pass
   * on a site where nothing is owned — which is the same result for the wrong
   * reason.
   */
  public function testTheRegistryKnowsTheModulesSettings(): void {
    $ownership = $this->container->get('apex.feature_registry')->getSettingsOwnership();

    self::assertArrayHasKey('preloader__style', $ownership);
    self::assertSame('apex_preloader', $ownership['preloader__style']);
  }

  /**
   * A valid value is written and reported as applied.
   */
  public function testAValidValueIsWrittenAndReported(): void {
    $description = $this->writer->describe('preloader__style');
    self::assertNotNull($description, 'Precondition: the key is described.');
    self::assertNotSame([], $description['choices'], 'Precondition: it is constrained.');

    $wanted = $description['choices'][0];
    $result = $this->writer->write(['preloader__style' => $wanted], self::THEME);

    self::assertSame([$wanted], array_values($result['applied']));
    self::assertSame([], $result['rejected']);
    self::assertSame(
      $wanted,
      $this->config(self::THEME . '.settings')->get('preloader__style'),
      'The value is in config, not merely in the return value.',
    );
  }

  /**
   * A value outside a Choice constraint is refused, and nothing is written.
   */
  public function testAValueOutsideTheAllowedSetIsRefused(): void {
    $result = $this->writer->write(
      ['preloader__style' => 'definitely_not_a_style'],
      self::THEME,
    );

    self::assertSame([], $result['applied']);
    self::assertArrayHasKey('preloader__style', $result['rejected']);
    self::assertStringContainsString('accepts one of', $result['rejected']['preloader__style']);
    self::assertNull(
      $this->config(self::THEME . '.settings')->get('preloader__style'),
      'Nothing was written.',
    );
  }

  /**
   * A key no installed module owns is refused.
   *
   * This is the orphan case: writing it would put a key in config that the
   * ownership validator would later delete, so the write would appear to
   * work and then quietly undo itself.
   */
  public function testAnUnownedKeyIsRefused(): void {
    $result = $this->writer->write(['nobody__owns_this' => 'x'], self::THEME);

    self::assertSame([], $result['applied']);
    self::assertStringContainsString(
      'No installed module owns',
      $result['rejected']['nobody__owns_this'],
    );
    self::assertNull($this->config(self::THEME . '.settings')->get('nobody__owns_this'));
  }

  /**
   * Booleans arrive as strings from JSON and forms, and are accepted as such.
   */
  public function testBooleansAreCoercedFromTheStringsCallersActuallySend(): void {
    $key = $this->aBooleanKey();

    foreach (['true' => TRUE, 'false' => FALSE, '1' => TRUE, '0' => FALSE] as $sent => $expected) {
      $result = $this->writer->write([$key => $sent], self::THEME);

      self::assertArrayHasKey($key, $result['applied'], sprintf('"%s" was accepted.', $sent));
      self::assertSame(
        $expected,
        $this->config(self::THEME . '.settings')->get($key),
        sprintf('"%s" stored as a real boolean.', $sent),
      );
    }
  }

  /**
   * A word that expresses no boolean is refused rather than guessed at.
   */
  public function testAnAmbiguousBooleanIsRefused(): void {
    $key = $this->aBooleanKey();
    $result = $this->writer->write([$key => 'maybe'], self::THEME);

    self::assertSame([], $result['applied']);
    self::assertArrayHasKey($key, $result['rejected']);
  }

  /**
   * A mixed batch applies the good half and reports the bad half.
   *
   * The behavior a caller depends on: partial success has to be visible, or
   * the caller reports a change it did not make.
   */
  public function testAMixedBatchReportsBothHalves(): void {
    $description = $this->writer->describe('preloader__style');
    self::assertNotNull($description);
    $valid = $description['choices'][0];

    $result = $this->writer->write([
      'preloader__style' => $valid,
      'nobody__owns_this' => 'x',
    ], self::THEME);

    self::assertArrayHasKey('preloader__style', $result['applied']);
    self::assertArrayHasKey('nobody__owns_this', $result['rejected']);
    self::assertSame(
      $valid,
      $this->config(self::THEME . '.settings')->get('preloader__style'),
      'The valid half still landed.',
    );
  }

  /**
   * An array value is refused: only scalars are written here.
   */
  public function testANestedValueIsRefused(): void {
    $result = $this->writer->write(['preloader__style' => ['a', 'b']], self::THEME);

    self::assertSame([], $result['applied']);
    self::assertArrayHasKey('preloader__style', $result['rejected']);
  }

  /**
   * Describe() reports the owning module and the schema's own vocabulary.
   */
  public function testDescribeReportsOwnerTypeAndChoices(): void {
    $description = $this->writer->describe('preloader__style');

    self::assertNotNull($description);
    self::assertSame('apex_preloader', $description['module']);
    self::assertSame('preloader__style', $description['key']);
    self::assertNotSame('unknown', $description['type']);
    self::assertNotSame([], $description['choices']);
  }

  /**
   * Describe() answers NULL for a key nothing owns.
   */
  public function testDescribeReturnsNullForAnUnownedKey(): void {
    self::assertNull($this->writer->describe('nobody__owns_this'));
  }

  /**
   * A boolean setting this site actually declares.
   *
   * Discovered rather than hardcoded: a hardcoded key turns "the module
   * renamed a setting" into a failure of the writer, which is not what this
   * suite is measuring.
   *
   * @return string
   *   A settings key whose schema type is boolean.
   */
  private function aBooleanKey(): string {
    $ownership = $this->container->get('apex.feature_registry')->getSettingsOwnership();

    foreach (array_keys($ownership) as $key) {
      $description = $this->writer->describe($key);

      if ($description !== NULL && $description['type'] === 'boolean') {
        return $key;
      }
    }

    self::fail('No boolean setting is declared by any installed module.');
  }

}
