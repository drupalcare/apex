<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_tabs\Unit;

use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Template\Attribute;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_tabs\ApexTabsDefaults;
use Drupal\apex_tabs\Hook\ApexTabsHooks;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The tabs hook hands the template Attribute objects, not class arrays.
 *
 * `ApexTabsHooks::preprocessMenuLocalTasks()` writes `primary_attributes` /
 * `secondary_attributes`: a module that owns markup classes hands the template
 * an `\Drupal\Core\Template\Attribute`, as core's own templates use
 * `attributes.addClass('foo')`, not a raw array or string.
 *
 * `ApexTabsWiringDriftTest` pins the template side: it reads the `.twig`
 * source and asserts the two contracts stay matched (the attribute names
 * referenced, the retired `apex_tabs_classes` names gone).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexTabsHooks::class)]
#[Group('apex_tabs')]
final class ApexTabsAttributeContractTest extends UnitTestCase {

  /**
   * {@inheritdoc}
   *
   * `CacheableMetadata::applyTo()` reaches
   * `\Drupal::service('cache_contexts_manager')`.
   */
  protected function setUp(): void {
    parent::setUp();

    $contexts = $this->createMock(CacheContextsManager::class);
    $contexts->method('assertValidTokens')->willReturn(TRUE);

    $container = new ContainerBuilder();
    $container->set('cache_contexts_manager', $contexts);
    \Drupal::setContainer($container);
  }

  /**
   * Builds the hook over given style/secondary-style/align settings.
   *
   * @param string $style
   *   The `tabs__style_value` setting.
   * @param string $secondaryStyle
   *   The `tabs__secondary_style_value` setting.
   * @param string $align
   *   The `tabs__align_value` setting.
   *
   * @return \Drupal\apex_tabs\Hook\ApexTabsHooks
   *   The hook class under test.
   */
  private function hooks(
    string $style,
    string $secondaryStyle,
    string $align,
  ): ApexTabsHooks {
    $detection = $this->createMock(ThemeDetectionServiceInterface::class);
    $detection->method('isApexTheme')->willReturn(TRUE);
    $detection->method('getActiveThemeName')->willReturn('apex_theme');

    $provider = $this->createMock(ThemeSettingsProvider::class);
    $provider->method('getSetting')->willReturnMap([
      ['tabs__style_value', 'apex_theme', $style],
      ['tabs__secondary_style_value', 'apex_theme', $secondaryStyle],
      ['tabs__align_value', 'apex_theme', $align],
    ]);

    return new ApexTabsHooks($detection, $provider);
  }

  /**
   * The hook writes Attribute objects carrying exactly the expected classes.
   *
   * Asserts the type (an Attribute, not an array) and the class set,
   * including the alignment modifier, which appears only when the setting
   * differs from the CSS default.
   */
  public function testHookWritesAttributeObjectsCarryingTheExpectedClasses(): void {
    $variables = ['primary' => [], 'secondary' => []];

    $this->hooks('pills', 'neon', 'end')
      ->preprocessMenuLocalTasks($variables);

    self::assertArrayHasKey('primary_attributes', $variables);
    self::assertArrayHasKey('secondary_attributes', $variables);
    self::assertInstanceOf(Attribute::class, $variables['primary_attributes']);
    self::assertInstanceOf(Attribute::class, $variables['secondary_attributes']);

    self::assertSame(
      ' class="apex-tabs--pills apex-tabs--align-end"',
      (string) $variables['primary_attributes'],
    );
    self::assertSame(
      ' class="apex-tabs--neon apex-tabs--align-end"',
      (string) $variables['secondary_attributes'],
    );
  }

  /**
   * The default alignment ('start') adds no modifier class to either side.
   *
   * `ApexTabsDefaults::ALIGN` is the CSS default, so nothing is emitted for
   * it. This is the negative half of the assertion above.
   */
  public function testDefaultAlignmentAddsNoModifierClass(): void {
    $variables = ['primary' => [], 'secondary' => []];

    $this->hooks(
      ApexTabsDefaults::STYLE,
      ApexTabsDefaults::STYLE,
      ApexTabsDefaults::ALIGN,
    )->preprocessMenuLocalTasks($variables);

    self::assertSame(
      ' class="apex-tabs--default"',
      (string) $variables['primary_attributes'],
    );
    self::assertSame(
      ' class="apex-tabs--default"',
      (string) $variables['secondary_attributes'],
    );
  }

  /**
   * The retired class-array keys are gone; only the Attribute keys remain.
   *
   * A hook writing both the old arrays and the new Attribute objects would
   * pass every assertion above while keeping the duplication.
   */
  public function testTheRetiredArrayKeysAreGone(): void {
    $variables = ['primary' => [], 'secondary' => []];

    $this->hooks('boxed', 'boxed', 'justify')
      ->preprocessMenuLocalTasks($variables);

    self::assertArrayNotHasKey('apex_tabs_classes', $variables);
    self::assertArrayNotHasKey('apex_tabs_secondary_classes', $variables);
  }

}
