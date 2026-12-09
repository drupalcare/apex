<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\Unit\Service\Menu;

use Drupal\apex_menu\Service\Menu\MenuIconProviderInterface;
use Drupal\apex_menu\Service\Menu\MenuItemProcessor;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the one-writer rule for `$item['icon']`.
 *
 * `apex_menu_icon` owns the per-menu opt-in and the SVG sanitizer. A parallel
 * icon payload derived here from `link.options['apex_icon']` would skip both,
 * so this module must not have a second reader at all.
 *
 * A behavioral test cannot state that ("no icon rendered" is true of correct
 * delegation and of a second reader that agrees). The invariant is structural,
 * that this module does not read the icon key, so it is asserted against the
 * source.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(MenuItemProcessor::class)]
#[Group('apex_menu')]
final class MenuIconOwnershipTest extends UnitTestCase {

  /**
   * The processor never names the owning module's storage key.
   *
   * `apex_icon` is `apex_menu_icon`'s key inside `link.options`. Reading it
   * here is the duplication itself, whatever guards accompany it.
   */
  public function testTheProcessorDoesNotReadTheIconStorageKey(): void {
    $source = $this->processorSource();

    self::assertStringNotContainsString(
      'apex_icon',
      $source,
      'MenuItemProcessor read the icon owner\'s storage key. The payload '
      . 'must come from MenuIconProviderInterface::buildIcon() instead.',
    );
  }

  /**
   * The processor obtains icons only through the provider contract.
   *
   * The complement of the assertion above: a processor that simply dropped
   * icon support would pass the first test and fail this one.
   */
  public function testTheProcessorAsksTheProvider(): void {
    self::assertStringContainsString(
      'buildIcon',
      $this->processorSource(),
      'MenuItemProcessor no longer calls the icon provider at all.',
    );
  }

  /**
   * The provider is optional, so an install without the owner still renders.
   *
   * `apex_menu_icon` is a sub-module, not a dependency. The constructor
   * argument is `@?`-wired and every call site is null-safe; a non-nullable
   * parameter here would take the whole menu system down on a stock install.
   */
  public function testTheProviderArgumentIsOptional(): void {
    $parameters = (new \ReflectionMethod(MenuItemProcessor::class, '__construct'))
      ->getParameters();

    $provider = NULL;
    foreach ($parameters as $parameter) {
      $type = $parameter->getType();
      if ($type instanceof \ReflectionNamedType
        && $type->getName() === MenuIconProviderInterface::class
      ) {
        $provider = $parameter;
      }
    }

    self::assertNotNull(
      $provider,
      'MenuItemProcessor does not accept a MenuIconProviderInterface.',
    );
    self::assertTrue($provider->allowsNull());
    self::assertTrue($provider->isDefaultValueAvailable());
    self::assertNull($provider->getDefaultValue());
  }

  /**
   * Reads MenuItemProcessor's source.
   *
   * @return string
   *   The file contents.
   */
  private function processorSource(): string {
    $file = (new \ReflectionClass(MenuItemProcessor::class))->getFileName();
    self::assertIsString($file);
    $source = file_get_contents($file);
    self::assertIsString($source);

    return $source;
  }

}
