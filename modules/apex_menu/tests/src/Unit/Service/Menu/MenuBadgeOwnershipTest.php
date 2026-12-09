<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\Unit\Service\Menu;

use Drupal\apex_menu\Service\Menu\MenuBadgeProviderInterface;
use Drupal\apex_menu\Service\Menu\MenuItemProcessor;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the one-writer rule for `$item['badge']`.
 *
 * `apex_menu_badge` owns badge policy. A parallel badge payload derived here
 * from `link.options['apex_badge']` would skip the owner's `enabled_menus`
 * opt-in, and reading its `enable_auto_badges` / `auto_badge_priority` or
 * calling its auto-badge service is the same duplication through config keys.
 * There is exactly one place any guard can be forgotten: the owner.
 *
 * A behavioral test cannot state that ("no badge rendered" is true of correct
 * delegation and of a second reader that agrees). The invariant is structural,
 * that this module has no badge policy, so it is asserted against the source.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(MenuItemProcessor::class)]
#[Group('apex_menu')]
final class MenuBadgeOwnershipTest extends UnitTestCase {

  /**
   * The processor never names the owning module's storage key.
   *
   * `apex_badge` is `apex_menu_badge`'s key inside `link.options`. Reading it
   * here is the duplication itself, whatever guards accompany it.
   */
  public function testTheProcessorDoesNotReadTheBadgeStorageKey(): void {
    self::assertStringNotContainsString(
      'apex_badge',
      $this->processorSource(),
      'MenuItemProcessor read the badge owner\'s storage key. The payload '
      . 'must come from MenuBadgeProviderInterface::buildBadge() instead.',
    );
  }

  /**
   * The processor never reads the owning module's config either.
   *
   * The auto-badge toggle and manual-versus-automatic priority are the
   * owner's rules about `apex_menu_badge.settings`; a copy here is how the two
   * sides drift.
   */
  public function testTheProcessorDoesNotReadTheBadgeOwnersConfig(): void {
    $source = $this->processorSource();

    foreach ([
      'apex_menu_badge',
      'enable_auto_badges',
      'auto_badge_priority',
      'enabled_menus',
    ] as $key) {
      self::assertStringNotContainsString(
        $key,
        $source,
        sprintf(
          'MenuItemProcessor names "%s". Badge policy belongs to the module '
          . 'that owns badges.',
          $key,
        ),
      );
    }
  }

  /**
   * The processor obtains badges only through the provider contract.
   *
   * The complement of the assertions above: a processor that simply dropped
   * badge support would pass those and fail this one.
   */
  public function testTheProcessorAsksTheProvider(): void {
    self::assertStringContainsString(
      'buildBadge',
      $this->processorSource(),
      'MenuItemProcessor no longer calls the badge provider at all.',
    );
  }

  /**
   * The provider is optional, so an install without the owner still renders.
   *
   * `apex_menu_badge` is a sub-module, not a dependency. The constructor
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
        && $type->getName() === MenuBadgeProviderInterface::class
      ) {
        $provider = $parameter;
      }
    }

    self::assertNotNull(
      $provider,
      'MenuItemProcessor does not accept a MenuBadgeProviderInterface.',
    );
    self::assertTrue($provider->allowsNull());
    self::assertTrue($provider->isDefaultValueAvailable());
    self::assertNull($provider->getDefaultValue());
  }

  /**
   * The contract carries cacheability, and the parent is what merges it.
   *
   * The opt-in decides what renders, so every menu render varies by the
   * owner's settings, including renders that produce no badge. Extending
   * CacheableDependencyInterface makes omitting that impossible: a provider
   * cannot be written without answering it.
   */
  public function testTheContractIsACacheableDependency(): void {
    self::assertTrue(
      (new \ReflectionClass(MenuBadgeProviderInterface::class))
        ->implementsInterface('Drupal\Core\Cache\CacheableDependencyInterface'),
    );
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
