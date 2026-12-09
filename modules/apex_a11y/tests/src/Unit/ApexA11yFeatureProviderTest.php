<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_a11y\Unit;

use Drupal\apex_a11y\Feature\ApexA11yFeatureProvider;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the feature declaration against what the module actually ships.
 *
 * `ApexFeatureProviderInterface::getLibraries()` has no runtime consumer: the
 * module's libraries are attached by name elsewhere (`aaa` from
 * `ApexA11yHooks::pageAttachments()`, skip-links and broken-images from
 * Twig), so a wrong name here fails nowhere.
 *
 * Both directions are asserted, because each fails differently: declaring a
 * library that does not exist, and shipping one nothing declares.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexA11yFeatureProvider::class)]
#[Group('apex_a11y')]
#[Group('apex')]
final class ApexA11yFeatureProviderTest extends UnitTestCase {

  /**
   * Every declared library name resolves to a real library.
   *
   * One comparison rather than a loop, so the empty case still asserts.
   */
  public function testEveryDeclaredLibraryExists(): void {
    $defined = $this->definedLibraries();
    $declared = (new ApexA11yFeatureProvider())->getLibraries();

    $resolvable = array_values(array_filter(
      $declared,
      static function (string $name) use ($defined): bool {
        $parts = explode('/', $name, 2);

        return ($parts[0] ?? '') === 'apex_a11y'
          && array_key_exists($parts[1] ?? '', $defined);
      },
    ));

    self::assertSame($declared, $resolvable, sprintf(
      'getLibraries() names a library apex_a11y.libraries.yml does not '
      . 'define. Nothing reads this at runtime, so it is wrong silently. '
      . 'Defined: %s.',
      implode(', ', array_keys($defined)),
    ));
  }

  /**
   * Every library the module ships is declared to the registry.
   *
   * A library added to the YAML and never declared here would be invisible to
   * the Feature Registry.
   */
  public function testEveryShippedLibraryIsDeclared(): void {
    $shipped = array_map(
      static fn (string $name): string => 'apex_a11y/' . $name,
      array_keys($this->definedLibraries()),
    );
    $declared = (new ApexA11yFeatureProvider())->getLibraries();

    sort($shipped);
    sort($declared);

    // Control: comparing two empty lists proves nothing.
    self::assertNotEmpty($shipped, 'apex_a11y.libraries.yml defines nothing.');
    self::assertSame($shipped, $declared, sprintf(
      'The shipped libraries and the declared ones disagree. Shipped only: '
      . '%s. Declared only: %s.',
      implode(', ', array_diff($shipped, $declared)) ?: 'none',
      implode(', ', array_diff($declared, $shipped)) ?: 'none',
    ));
  }

  /**
   * The libraries file's own definitions, keyed by library name.
   *
   * @return array<string, mixed>
   *   Library name => its definition.
   */
  private function definedLibraries(): array {
    $file = dirname(__DIR__, 3) . '/apex_a11y.libraries.yml';
    self::assertFileExists($file);

    return (array) Yaml::decode((string) file_get_contents($file));
  }

}
