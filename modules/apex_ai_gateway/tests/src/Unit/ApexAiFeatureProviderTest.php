<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_gateway\Unit;

use Drupal\apex_ai_gateway\Feature\ApexAiFeatureProvider;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the feature declaration against what the module actually ships.
 *
 * No runtime consumer reads getLibraries(), so a false declaration would go
 * unnoticed. Both directions are asserted: declaring a library that does not
 * exist, and shipping an asset nothing declares.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexAiFeatureProvider::class)]
#[Group('apex_ai_gateway')]
#[Group('apex')]
final class ApexAiFeatureProviderTest extends UnitTestCase {

  /**
   * The module directory.
   *
   * @return string
   *   Absolute path to modules/apex/modules/apex_ai_gateway.
   */
  private function moduleDir(): string {
    return dirname(__DIR__, 3);
  }

  /**
   * Every declared library name resolves to a real library.
   *
   * One comparison rather than a loop, so the empty case still asserts.
   */
  public function testEveryDeclaredLibraryExists(): void {
    $file = $this->moduleDir() . '/apex_ai_gateway.libraries.yml';
    $libraries = is_file($file)
      ? (array) Yaml::decode((string) file_get_contents($file))
      : [];

    $declared = (new ApexAiFeatureProvider())->getLibraries();
    $resolvable = array_values(array_filter(
      $declared,
      static function (string $name) use ($libraries): bool {
        $parts = explode('/', $name, 2);

        return ($parts[0] ?? '') === 'apex_ai_gateway'
          && array_key_exists($parts[1] ?? '', $libraries);
      },
    ));

    self::assertSame(
      $declared,
      $resolvable,
      'getLibraries() names a library apex_ai_gateway.libraries.yml does not define. '
      . 'Nothing reads this at runtime today, so it is wrong silently.',
    );
  }

  /**
   * The module ships no asset file, and therefore declares nothing.
   *
   * Fails if a library is declared with no libraries file, and on the day one
   * is added, prompting whether the feature registry should know.
   */
  public function testTheModuleShipsNoAssetsAndDeclaresNone(): void {
    self::assertFileDoesNotExist($this->moduleDir() . '/apex_ai_gateway.libraries.yml');
    self::assertSame(
      [],
      (new ApexAiFeatureProvider())->getLibraries(),
      'apex_ai_gateway ships no CSS or JS, so it must declare no library.',
    );
  }

  /**
   * The description does not name a feature the module gave away.
   *
   * The string is shown in the theme-settings feature list, so naming a
   * removed feature sends a site builder to the wrong page.
   */
  public function testTheDescriptionDoesNotClaimSchemeFeatures(): void {
    $description = (new ApexAiFeatureProvider())->getDescription();

    self::assertStringNotContainsStringIgnoringCase(
      'color scheme',
      $description,
      'apex_ai_gateway holds a key and a transport; apex_schemes owns color schemes.',
    );
    self::assertNotSame('', $description);
  }

}
