<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_theme_settings\Unit\Service\Config;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;
use Drupal\apex\Service\Feature\ApexFeatureRegistryInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_theme_settings\Service\Config\SchemaDefaultsResolverInterface;
use Drupal\apex_theme_settings\Service\Config\ThemeSettingsResetService;
use Drupal\Core\Config\Config;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\LoggerInterface;

/**
 * Reset of a disabled feature: schema defaults, cleared strays, toggle kept.
 *
 * Backlog TS-4. Only a strict FALSE master toggle (`{prefix}__on`) triggers a
 * reset; NULL, 0, missing and TRUE do not. Under reset, a key with a schema
 * default gets that default, a key without one is cleared, the toggle itself
 * is preserved, and keys of other prefixes are untouched.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ThemeSettingsResetService::class)]
#[Group('apex_theme_settings')]
final class ThemeSettingsResetServiceTest extends UnitTestCase {

  /**
   * Defaults are restored, strays cleared, toggle and other prefixes kept.
   */
  public function testDisabledFeatureResetsToSchemaDefaults(): void {
    $ops = $this->runService([
      'preloader__on' => FALSE,
      'preloader__style' => 'spinner',
      'preloader__delay' => 999,
      'preloader__stray' => 'x',
      'animation__on' => TRUE,
      'animation__speed' => 5,
      'logo' => 1,
    ], ['preloader__style' => 'bar', 'preloader__delay' => 100], ['apex_preloader', 'apex_animation']);

    $this->assertSame([
      ['set', 'preloader__style', 'bar'],
      ['set', 'preloader__delay', 100],
      ['clear', 'preloader__stray'],
      ['save'],
    ], $ops);
  }

  /**
   * Anything but a strict FALSE toggle leaves the feature's keys alone.
   */
  #[DataProvider('notDisabledProvider')]
  public function testOnlyStrictFalseTriggersReset(mixed $toggle): void {
    $ops = $this->runService(
      ['preloader__on' => $toggle, 'preloader__style' => 'spinner'],
      ['preloader__style' => 'bar'],
      ['apex_preloader'],
    );

    $this->assertSame([], $ops);
  }

  /**
   * Values that are not an explicit disable.
   *
   * @return array<string, array{mixed}>
   *   Toggle values.
   */
  public static function notDisabledProvider(): array {
    return ['true' => [TRUE], 'null' => [NULL], 'zero' => [0], 'empty string' => ['']];
  }

  /**
   * A module without a master toggle key is always active and never reset.
   */
  public function testModuleWithoutToggleIsNeverReset(): void {
    $ops = $this->runService(
      ['preloader__style' => 'spinner'],
      ['preloader__style' => 'bar'],
      ['apex_preloader'],
    );

    $this->assertSame([], $ops);
  }

  /**
   * A non-APEX theme is skipped before any config is read.
   */
  public function testNonApexThemeIsSkipped(): void {
    $factory = $this->createMock(ConfigFactoryInterface::class);
    $factory->expects($this->never())->method('getEditable');
    $detection = $this->createMock(ThemeDetectionServiceInterface::class);
    $detection->method('isApexBasedTheme')->willReturn(FALSE);

    $service = new ThemeSettingsResetService(
      $this->createMock(ApexFeatureRegistryInterface::class),
      $this->createMock(SchemaDefaultsResolverInterface::class),
      $factory,
      $detection,
      $this->createMock(LoggerChannelFactoryInterface::class),
    );
    $service->resetDisabledFeatureSettings('stark');
  }

  /**
   * Runs the service and returns the recorded config operations.
   *
   * @param array<string, mixed> $data
   *   Raw settings.
   * @param array<string, mixed> $defaults
   *   Schema defaults for every prefix.
   * @param list<string> $modules
   *   Provider module names.
   *
   * @return list<list<mixed>>
   *   Operations in call order.
   */
  private function runService(array $data, array $defaults, array $modules): array {
    $ops = [];
    $config = $this->createMock(Config::class);
    $config->method('getRawData')->willReturn($data);
    $config->method('set')->willReturnCallback(
      function (string $key, mixed $value) use (&$ops, $config) {
        $ops[] = ['set', $key, $value];
        return $config;
      }
    );
    $config->method('clear')->willReturnCallback(
      function (string $key) use (&$ops, $config) {
        $ops[] = ['clear', $key];
        return $config;
      }
    );
    $config->method('save')->willReturnCallback(
      function () use (&$ops, $config) {
        $ops[] = ['save'];
        return $config;
      }
    );

    $providers = [];
    foreach ($modules as $module) {
      $provider = $this->createMock(ApexFeatureProviderInterface::class);
      $provider->method('getModuleName')->willReturn($module);
      $providers[$module] = $provider;
    }
    $registry = $this->createMock(ApexFeatureRegistryInterface::class);
    $registry->method('getAll')->willReturn($providers);

    $resolver = $this->createMock(SchemaDefaultsResolverInterface::class);
    $resolver->method('getDefaultsForPrefix')->willReturnCallback(
      fn (string $prefix): array => array_filter(
        $defaults,
        fn (string $key): bool => str_starts_with($key, $prefix),
        ARRAY_FILTER_USE_KEY,
      )
    );

    $factory = $this->createMock(ConfigFactoryInterface::class);
    $factory->method('getEditable')->willReturn($config);
    $detection = $this->createMock(ThemeDetectionServiceInterface::class);
    $detection->method('isApexBasedTheme')->willReturn(TRUE);
    $logger = $this->createMock(LoggerChannelFactoryInterface::class);
    $logger->method('get')->willReturn($this->createMock(LoggerInterface::class));

    (new ThemeSettingsResetService($registry, $resolver, $factory, $detection, $logger))
      ->resetDisabledFeatureSettings('apex_theme');

    return $ops;
  }

}
