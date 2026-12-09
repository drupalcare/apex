<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service\Form\Dimension;

use Drupal\apex\Service\Form\Dimension\DimensionFieldBuilder;
use Drupal\apex\Service\Form\Dimension\DimensionFieldRange;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Keeps the px/rem dimension mechanism at exactly one implementation.
 *
 * The behavior (toggle the unit, rewrite min/max, convert, clamp) must not
 * live in several modules' admin JS and PHP builders, each drifting a little.
 * The numbers are legitimately per-field and stay with each module; the
 * mechanism is shared and must have one owner.
 *
 * This is a structural test: it reads the tree rather than a rendered form,
 * because the failure mode is a NEW file re-implementing what already exists,
 * which no behavioral test of the existing files can see.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(DimensionFieldBuilder::class)]
#[Group('apex')]
final class DimensionMechanismOwnershipTest extends TestCase {

  /**
   * The one JS behavior allowed to implement the unit mechanism.
   */
  private const SHARED_JS = 'js/admin/apex-admin-dimension.js';

  /**
   * Tokens that mark a second implementation of the JS mechanism.
   *
   * @var list<array{0: string, 1: string}>
   */
  private const JS_FORBIDDEN = [
    ['UNIT_CONSTRAINTS', 'declares its own min/max table'],
    ['apexDimMin', 'reads the shared range attributes itself'],
    ['apexDimMax', 'reads the shared range attributes itself'],
    ['ROOT_FONT_SIZE', 'declares its own px-per-rem constant'],
  ];

  /**
   * No admin JS outside the shared behavior re-implements the mechanism.
   *
   * A module that wants different bounds declares them in PHP and lets the
   * shared behavior read them off the field; it never ships JS of its own.
   */
  public function testOnlyTheSharedBehaviorImplementsTheUnitMechanism(): void {
    $shared = $this->apexRoot() . '/' . self::SHARED_JS;
    $this->assertFileExists($shared, 'The shared dimension behavior is gone.');

    foreach ($this->filesWithExtension('js') as $path) {
      if ($path === $shared) {
        continue;
      }
      $code = (string) file_get_contents($path);

      foreach (self::JS_FORBIDDEN as $rule) {
        $this->assertStringNotContainsString(
          $rule[0],
          $code,
          sprintf(
            '%s %s. The mechanism belongs to %s; this file should only supply data-* ranges from PHP.',
            $this->relative($path),
            $rule[1],
            self::SHARED_JS,
          ),
        );
      }
    }
  }

  /**
   * Only the shared builder emits a field's range attributes.
   *
   * A hand-built container carrying its own data-apex-dim-* range is a second
   * producer of the contract the shared JS consumes, so the two can disagree
   * about what the attributes mean. Reusing the .apex-admin-dim layout classes
   * for a non-dimension control (the border-style select) is fine and is not
   * what this looks for — that markup carries no bounds and cannot drift.
   */
  public function testOnlyTheSharedBuilderEmitsRangeAttributes(): void {
    $owner = $this->apexRoot()
      . '/src/Service/Form/Dimension/DimensionFieldBuilder.php';
    $this->assertFileExists($owner);

    foreach ($this->filesWithExtension('php') as $path) {
      if ($path === $owner || str_contains($path, '/tests/')) {
        continue;
      }

      $this->assertStringNotContainsString(
        'data-apex-dim-min',
        (string) file_get_contents($path),
        sprintf(
          '%s emits dimension range attributes by hand. Build the field through apex.form.dimension_field_builder instead.',
          $this->relative($path),
        ),
      );
    }
  }

  /**
   * Every module derives its rem bounds instead of typing a second pair.
   *
   * DimensionFieldRange::fromPx() is what makes a unit flip lossless. The
   * constructor accepts an independent rem pair, which is how the radius,
   * padding and overlay caps silently disagreed with their px twins; nothing
   * in the suite has needed that freedom, so its use is the finding.
   */
  public function testModulesBuildRangesThroughFromPx(): void {
    $namespaceDir = $this->apexRoot() . '/src/Service/Form/Dimension/';

    foreach ($this->filesWithExtension('php') as $path) {
      if (str_starts_with($path, $namespaceDir) || str_contains($path, '/tests/')) {
        continue;
      }

      $this->assertStringNotContainsString(
        'new DimensionFieldRange(',
        (string) file_get_contents($path),
        sprintf(
          '%s hand-types its rem bounds. Use DimensionFieldRange::fromPx() so the two units cannot drift apart.',
          $this->relative($path),
        ),
      );
    }
  }

  /**
   * The value object still offers the deriving entry point this test assumes.
   */
  public function testFromPxDerivesBothTheRemPairAndTheStep(): void {
    $range = DimensionFieldRange::fromPx(0, 2560);

    $this->assertSame(160.0, $range->maxRem);
    $this->assertNotNull($range->stepRem);
  }

  /**
   * Lists every file of one extension under the APEX module tree.
   *
   * @param string $extension
   *   The extension to match, without the dot.
   *
   * @return list<string>
   *   Absolute paths, sorted for a stable failure order.
   */
  private function filesWithExtension(string $extension): array {
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator(
        $this->apexRoot(),
        \FilesystemIterator::SKIP_DOTS,
      ),
    );

    $paths = [];
    foreach ($iterator as $file) {
      if ($file instanceof \SplFileInfo && $file->getExtension() === $extension) {
        $paths[] = $file->getPathname();
      }
    }
    sort($paths);

    return $paths;
  }

  /**
   * The APEX module tree root.
   *
   * @return string
   *   An absolute path with no trailing slash.
   */
  private function apexRoot(): string {
    return dirname(__DIR__, 6);
  }

  /**
   * Shortens a path for a readable failure message.
   *
   * @param string $path
   *   An absolute path inside the APEX tree.
   *
   * @return string
   *   The path relative to the APEX module root.
   */
  private function relative(string $path): string {
    return str_replace($this->apexRoot() . '/', '', $path);
  }

}
