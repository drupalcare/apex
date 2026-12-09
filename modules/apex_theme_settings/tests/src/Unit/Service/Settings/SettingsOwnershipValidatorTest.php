<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_theme_settings\Unit\Service\Settings;

use Drupal\apex\Service\Feature\ApexFeatureRegistryInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_theme_settings\Service\Settings\SettingsOwnershipValidator;
use Drupal\Core\Config\Config;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\LoggerInterface;

/**
 * Ownership rules: exact keys, module prefixes, core keys, cleanup.
 *
 * Backlog TS-3. Every key in `apex_theme.settings` that contains `__` must be
 * owned by an exact registration or by the prefix of an enabled module
 * (`apex_foo` owns `foo__*`); a key with no `__` is core's and is never
 * touched. The old "bg__ special case" no longer exists: the prefix
 * derivation has no exceptions (SettingsKeyPrefix), so `bg__` is just an
 * ordinary prefix owned by `apex_bg` if that module were enabled.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(SettingsOwnershipValidator::class)]
#[Group('apex_theme_settings')]
final class SettingsOwnershipValidatorTest extends UnitTestCase {

  /**
   * Orphans are keys with `__` that no exact key or enabled prefix owns.
   */
  public function testOnlyUnownedDoubleUnderscoreKeysAreOrphans(): void {
    $validator = $this->validator([
      'logo' => ['use_default' => TRUE],
      'theme_settings' => [],
      'preloader__style' => 'x',
      'color__region_header_bg' => '#fff',
      'bg__image' => 'x',
      'gone__setting' => 1,
      'ghost__other' => 2,
    ], ['preloader__style' => 'apex_preloader'], ['apex_preloader', 'apex_color']);

    $this->assertSame(
      ['bg__image', 'gone__setting', 'ghost__other'],
      $validator->getOrphanedKeys('apex_theme'),
    );
  }

  /**
   * A prefix owned by an enabled module protects keys no schema lists.
   */
  public function testEnabledModulePrefixProtectsDynamicKeys(): void {
    $validator = $this->validator(
      ['bg__image' => 'x'],
      [],
      ['apex_bg'],
    );

    $this->assertSame([], $validator->getOrphanedKeys('apex_theme'));
  }

  /**
   * A module name outside the apex_ namespace owns no prefix.
   */
  public function testNonApexModuleOwnsNoPrefix(): void {
    $validator = $this->validator(['views__x' => 1], [], ['views']);

    $this->assertSame(['views__x'], $validator->getOrphanedKeys('apex_theme'));
  }

  /**
   * Cleanup clears exactly the orphans, saves once, and reports the count.
   */
  public function testCleanOrphanedKeysClearsOnlyOrphans(): void {
    $cleared = [];
    $editable = $this->createMock(Config::class);
    $editable->method('clear')->willReturnCallback(
      function (string $key) use (&$cleared, $editable) {
        $cleared[] = $key;
        return $editable;
      }
    );
    $editable->expects($this->once())->method('save');

    $validator = $this->validator(
      ['logo' => 1, 'preloader__style' => 'x', 'gone__a' => 1, 'gone__b' => 2],
      ['preloader__style' => 'apex_preloader'],
      ['apex_preloader'],
      $editable,
    );

    $this->assertSame(2, $validator->cleanOrphanedKeys('apex_theme'));
    $this->assertSame(['gone__a', 'gone__b'], $cleared);
  }

  /**
   * With nothing orphaned, no editable config is requested and 0 is returned.
   */
  public function testCleanOrphanedKeysIsNoOpWhenClean(): void {
    $validator = $this->validator(
      ['logo' => 1],
      [],
      [],
      NULL,
      FALSE,
    );

    $this->assertSame(0, $validator->cleanOrphanedKeys('apex_theme'));
  }

  /**
   * Uninstalling a module removes every key under its prefix, nothing else.
   */
  public function testRemoveSettingsForModulesRemovesOnlyThePrefix(): void {
    $cleared = [];
    $editable = $this->createMock(Config::class);
    $editable->method('getRawData')->willReturn([
      'preloader__style' => 'x',
      'preloader__delay' => 1,
      'preloader_other' => 2,
      'logo' => 3,
    ]);
    $editable->method('clear')->willReturnCallback(
      function (string $key) use (&$cleared, $editable) {
        $cleared[] = $key;
        return $editable;
      }
    );
    $editable->expects($this->once())->method('save');

    $validator = $this->validator([], [], [], $editable);
    // Non-APEX module and non-string entries are skipped without error.
    $validator->removeSettingsForModules(['apex_preloader', 'views', 'node']);

    $this->assertSame(['preloader__style', 'preloader__delay'], $cleared);
  }

  /**
   * Non-APEX themes are never touched by uninstall cleanup.
   */
  public function testRemoveSettingsSkipsNonApexThemes(): void {
    $factory = $this->createMock(ConfigFactoryInterface::class);
    $factory->expects($this->never())->method('getEditable');
    $themeHandler = $this->createMock(ThemeHandlerInterface::class);
    $themeHandler->method('listInfo')->willReturn(['stark' => new \stdClass()]);
    $detection = $this->createMock(ThemeDetectionServiceInterface::class);
    $detection->method('isApexBasedTheme')->willReturn(FALSE);

    $validator = new SettingsOwnershipValidator(
      $this->createMock(ApexFeatureRegistryInterface::class),
      $factory,
      $themeHandler,
      $detection,
      $this->createMock(LoggerChannelFactoryInterface::class),
    );
    $validator->removeSettingsForModules(['apex_preloader']);
  }

  /**
   * Builds a validator over fixture config, ownership and enabled modules.
   *
   * @param array<string, mixed> $data
   *   Raw theme settings.
   * @param array<string, string> $ownership
   *   Exact key => module map from the registry.
   * @param list<string> $enabled
   *   Enabled provider module names.
   * @param \Drupal\Core\Config\Config|null $editable
   *   The editable config to hand out.
   * @param bool $expectEditable
   *   Whether getEditable() may be called.
   */
  private function validator(array $data, array $ownership, array $enabled, ?Config $editable = NULL, bool $expectEditable = TRUE): SettingsOwnershipValidator {
    $registry = $this->createMock(ApexFeatureRegistryInterface::class);
    $registry->method('getSettingsOwnership')->willReturn($ownership);
    $registry->method('getEnabledFeatures')->willReturn(array_fill_keys($enabled, TRUE));

    $immutable = $this->createMock(Config::class);
    $immutable->method('getRawData')->willReturn($data);

    $factory = $this->createMock(ConfigFactoryInterface::class);
    $factory->method('get')->willReturn($immutable);
    if ($expectEditable) {
      $factory->method('getEditable')->willReturn($editable ?? $immutable);
    }
    else {
      $factory->expects($this->never())->method('getEditable');
    }

    $themeHandler = $this->createMock(ThemeHandlerInterface::class);
    $themeHandler->method('listInfo')->willReturn(['apex_theme' => new \stdClass()]);
    $detection = $this->createMock(ThemeDetectionServiceInterface::class);
    $detection->method('isApexBasedTheme')->willReturn(TRUE);
    $logger = $this->createMock(LoggerChannelFactoryInterface::class);
    $logger->method('get')->willReturn($this->createMock(LoggerInterface::class));

    return new SettingsOwnershipValidator($registry, $factory, $themeHandler, $detection, $logger);
  }

}
